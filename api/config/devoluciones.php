<?php
require_once __DIR__ . '/ventas_netas.php';
require_once __DIR__ . '/vouchers.php';

function registrarDevolucion(PDO $pdo, int $ventaId, int $detalleId, int $cantidad, string $clave): void
{
    if ($ventaId < 1 || $detalleId < 1 || $cantidad < 1 || !preg_match('/^[a-f0-9]{32}$/D', $clave)) {
        throw new DomainException('Selecciona un producto y una cantidad válida.');
    }

    $pdo->beginTransaction();
    try {
        // Todas las devoluciones y anulaciones de esta venta toman este bloqueo primero.
        $stmt = $pdo->prepare('SELECT id FROM sales WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
        $stmt->execute([$ventaId]);
        if (!$stmt->fetch()) {
            throw new DomainException('La venta no está vigente.');
        }

        $stmt = $pdo->prepare('SELECT product_id FROM sale_details WHERE id = ? AND sale_id = ? AND deleted_at IS NULL FOR UPDATE');
        $stmt->execute([$detalleId, $ventaId]);
        $productoId = $stmt->fetchColumn();
        if ($productoId === false) {
            throw new DomainException('El producto seleccionado no pertenece a esta venta.');
        }

        // La primera lectura de snapshot ocurre después de ambos bloqueos.
        // Así ve la devolución previa cuando otra solicitud acaba de confirmarla.
        $stmt = $pdo->prepare('SELECT quantity FROM products WHERE id = ? FOR UPDATE');
        $stmt->execute([$productoId]);
        if ($stmt->fetchColumn() === false) {
            throw new DomainException('El producto ya no está disponible.');
        }

        $stmt = $pdo->prepare('SELECT sale_detail_id, quantity FROM sale_returns WHERE request_key = ?');
        $stmt->execute([$clave]);
        $previa = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($previa) {
            if ((int) $previa['sale_detail_id'] !== $detalleId || (int) $previa['quantity'] !== $cantidad) {
                throw new DomainException('La solicitud ya se usó con otros datos.');
            }
            $pdo->commit();
            return;
        }

        $sql = 'WITH ventas AS (SELECT id, total_amount FROM sales WHERE id = ?), '
            . sqlLineasNetas() . ' ' . sqlImporteAcumulado();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$ventaId, $cantidad, $detalleId]);
        $linea = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$linea || $cantidad > (int) $linea['cantidad']) {
            throw new DomainException('La cantidad supera las unidades pendientes de devolución.');
        }
        if ($linea['centavos_linea'] === null || $linea['centavos_linea'] < 0 || $linea['importe_devolver'] < 0) {
            throw new DomainException('Los importes de la venta requieren revisión.');
        }

        $stmt = $pdo->prepare('INSERT INTO sale_returns (request_key, sale_detail_id, quantity, amount) VALUES (?, ?, ?, CAST(? AS DECIMAL(65,0)) / 100)');
        $stmt->execute([$clave, $detalleId, $cantidad, $linea['importe_devolver']]);
        $stmt = $pdo->prepare("
            UPDATE products
            SET status = CASE WHEN quantity + ? <= 5 THEN 'STOCK_BAJO' ELSE 'CON_STOCK' END,
                quantity = quantity + ?, updated_at = NOW()
            WHERE id = ?");
        $stmt->execute([$cantidad, $cantidad, $productoId]);
        $stmt = $pdo->prepare("
            INSERT INTO inventory_movements
                (product_id, type, quantity, stock_resultante, reason, reference_id, created_at, updated_at)
            SELECT id, 'entrada', ?, quantity, 'devolución', ?, NOW(), NOW()
            FROM products WHERE id = ?");
        $stmt->execute([$cantidad, $ventaId, $productoId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function anularVenta(PDO $pdo, int $ventaId): void
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id, voucher_id FROM sales WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
        $stmt->execute([$ventaId]);
        $venta = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$venta) {
            throw new DomainException('La venta no existe o ya fue anulada.');
        }

        $stmt = $pdo->prepare('
            SELECT d.product_id, SUM(d.quantity - COALESCE(r.cantidad, 0)) AS cantidad
            FROM sale_details d
            LEFT JOIN (
                SELECT sale_detail_id, SUM(quantity) AS cantidad
                FROM sale_returns GROUP BY sale_detail_id
            ) r ON r.sale_detail_id = d.id
            WHERE d.sale_id = ? AND d.deleted_at IS NULL
            GROUP BY d.product_id
            HAVING SUM(d.quantity - COALESCE(r.cantidad, 0)) > 0 ORDER BY d.product_id');
        $stmt->execute([$ventaId]);
        $pendientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($pendientes as $linea) {
            $stmt = $pdo->prepare("
                UPDATE products
                SET status = CASE WHEN quantity + ? <= 5 THEN 'STOCK_BAJO' ELSE 'CON_STOCK' END,
                    quantity = quantity + ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$linea['cantidad'], $linea['cantidad'], $linea['product_id']]);
            $stmt = $pdo->prepare("
                INSERT INTO inventory_movements
                    (product_id, type, quantity, stock_resultante, reason, reference_id, created_at, updated_at)
                SELECT id, 'entrada', ?, quantity, 'anulación', ?, NOW(), NOW()
                FROM products WHERE id = ?");
            $stmt->execute([$linea['cantidad'], $ventaId, $linea['product_id']]);
        }

        $pdo->prepare('UPDATE sales SET deleted_at = NOW() WHERE id = ?')->execute([$ventaId]);

        if (!empty($venta['voucher_id']) && function_exists('devolverUsoVale')) {
            devolverUsoVale($pdo, (int) $venta['voucher_id']);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}