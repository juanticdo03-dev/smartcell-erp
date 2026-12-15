<?php
/**
 * SmartCell ERP - Lógica ÚNICA de vales de descuento
 * Guardar en: api/config/vouchers.php   (reemplaza la versión del día 3)
 *
 * Todo lo que sabe el sistema sobre vales vive en este archivo:
 *   calcularDescuentoVale()  cuenta pura, sin base de datos (fácil de probar)
 *   validarVale()            reglas del vale; la usan la vista previa y la venta
 *   consumirVale()           valida + cuenta el uso de forma atómica (en transacción)
 *   devolverUsoVale()        deshace un uso (anulación de venta)
 *
 * Quién la usa:
 *   api/vales.php   -> validarVale()   (vista previa mientras se arma el carrito)
 *   api/ventas.php  -> consumirVale() / devolverUsoVale()  (venta definitiva)
 */

/**
 * Descuento que da un vale sobre un subtotal. Sin base de datos.
 * Nunca es negativo ni mayor al subtotal; un porcentaje se limita a 100 %.
 *
 * @param array $voucher ['discount_type' => 'porcentaje'|'monto', 'discount_value' => número]
 */
function calcularDescuentoVale(array $voucher, float $subtotal): float
{
    $valor = (float) $voucher['discount_value'];

    if ($voucher['discount_type'] === 'porcentaje') {
        $valor    = min($valor, 100.0);
        $discount = round($subtotal * $valor / 100, 2);
    } else {
        $discount = round($valor, 2);
    }

    return max(0.0, min($discount, round($subtotal, 2)));
}

/**
 * Valida un vale contra un subtotal y calcula el descuento.
 *
 * @param bool $forUpdate true = bloquea la fila (usar dentro de una transacción).
 * @return array ['voucher' => fila del vale, 'discount' => float]
 * @throws RuntimeException con un mensaje claro si el vale no es válido.
 */
function validarVale(PDO $pdo, string $code, float $subtotal, bool $forUpdate = false): array
{
    $code = strtoupper(trim($code));
    if ($code === '') {
        throw new RuntimeException("Ingresa el código del vale.");
    }

    $sql = "SELECT v.*,
                   (v.valid_from  IS NOT NULL AND v.valid_from  > CURDATE()) AS not_started,
                   (v.valid_until IS NOT NULL AND v.valid_until < CURDATE()) AS expired
            FROM vouchers v
            WHERE v.code = ? AND v.deleted_at IS NULL
            LIMIT 1" . ($forUpdate ? " FOR UPDATE" : "");
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$code]);
    $v = $stmt->fetch();

    if (!$v) {
        throw new RuntimeException("El vale '$code' no existe.");
    }
    if ((int) $v['is_active'] !== 1) {
        throw new RuntimeException("El vale '$code' no está activo.");
    }
    if ((int) $v['not_started'] === 1) {
        throw new RuntimeException("El vale '$code' aún no está vigente.");
    }
    if ((int) $v['expired'] === 1) {
        throw new RuntimeException("El vale '$code' está vencido.");
    }
    if ($v['max_uses'] !== null && (int) $v['used_count'] >= (int) $v['max_uses']) {
        throw new RuntimeException("El vale '$code' ya alcanzó su límite de usos.");
    }
    if ($subtotal < (float) $v['min_purchase']) {
        throw new RuntimeException(
            "El vale '$code' requiere una compra mínima de S/ " . number_format((float) $v['min_purchase'], 2) . "."
        );
    }

    return ['voucher' => $v, 'discount' => calcularDescuentoVale($v, $subtotal)];
}

/**
 * Valida el vale Y cuenta su uso. Debe llamarse DENTRO de una transacción abierta.
 *
 * Doble protección contra el uso simultáneo del último cupo:
 *   1) validarVale(..., true) bloquea la fila del vale (FOR UPDATE);
 *   2) el UPDATE solo suma si todavía queda cupo; si no, no cambia nada.
 *
 * @return array ['voucher_id' => int, 'discount' => float]
 * @throws RuntimeException si el vale no es válido o se agotó
 * @throws LogicException   si no hay transacción abierta
 */
function consumirVale(PDO $pdo, string $code, float $subtotal): array
{
    if (!$pdo->inTransaction()) {
        throw new LogicException("consumirVale() debe ejecutarse dentro de una transacción.");
    }

    $r  = validarVale($pdo, $code, $subtotal, true);
    $id = (int) $r['voucher']['id'];

    $stmt = $pdo->prepare(
        "UPDATE vouchers
            SET used_count = used_count + 1, updated_at = NOW()
          WHERE id = ? AND (max_uses IS NULL OR used_count < max_uses)"
    );
    $stmt->execute([$id]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException("El vale '" . $r['voucher']['code'] . "' ya alcanzó su límite de usos.");
    }

    return ['voucher_id' => $id, 'discount' => $r['discount']];
}

/**
 * Devuelve un uso del vale (por ejemplo, al anular una venta). Nunca baja de 0.
 * Se filtra con "used_count > 0" porque la columna es UNSIGNED: restar 1 a un 0
 * produciría un error en lugar de quedarse en 0.
 */
function devolverUsoVale(PDO $pdo, int $voucherId): void
{
    $pdo->prepare(
        "UPDATE vouchers SET used_count = used_count - 1, updated_at = NOW()
          WHERE id = ? AND used_count > 0"
    )->execute([$voucherId]);
}
