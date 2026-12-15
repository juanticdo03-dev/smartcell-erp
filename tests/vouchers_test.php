<?php
/**
 * Pruebas de backend: validación de vales, transacciones, límites de uso y concurrencia.
 * Guardar en: tests/vouchers_test.php
 *
 * Cómo correrlas (PowerShell, desde la carpeta del proyecto):
 *   C:\xampp\php\php.exe tests\vouchers_test.php
 *
 * Requisitos: MySQL de XAMPP encendido y la base bd_smartcell_test creada
 * (con bd_smartcell.sql y la migración de vales ya importadas).
 */
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../api/config/vouchers.php';

$pdo = testPdo();
limpiarValesDePrueba($pdo);

/** Lanza $n procesos PHP a la vez; cada uno intenta usar el vale. Devuelve sus salidas. */
function correrVentasSimultaneas(string $code, int $n): array
{
    $worker = __DIR__ . '/vouchers_worker.php';
    $procs  = [];

    for ($i = 0; $i < $n; $i++) {
        $p = proc_open(
            [PHP_BINARY, $worker, $code, '200'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $procs[] = [$p, $pipes];
    }

    $salidas = [];
    foreach ($procs as [$p, $pipes]) {
        $salidas[] = trim(stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($p);
    }
    return $salidas;
}

function contar(array $salidas, string $prefijo): int
{
    return count(array_filter($salidas, fn($s) => strpos($s, $prefijo) === 0));
}

// ============================================================
echo "== 1. Cálculo del descuento (sin base de datos)\n";
check('10 % de 200 = 20',
    iguales(calcularDescuentoVale(['discount_type' => 'porcentaje', 'discount_value' => 10], 200), 20));
check('15 % de 33.33 = 5.00 (redondeo a 2 decimales)',
    iguales(calcularDescuentoVale(['discount_type' => 'porcentaje', 'discount_value' => 15], 33.33), 5.00));
check('porcentaje mayor a 100 se limita a 100 % (no supera el subtotal)',
    iguales(calcularDescuentoVale(['discount_type' => 'porcentaje', 'discount_value' => 150], 80), 80));
check('monto fijo S/ 20 sobre S/ 100 = 20',
    iguales(calcularDescuentoVale(['discount_type' => 'monto', 'discount_value' => 20], 100), 20));
check('monto fijo mayor al subtotal se limita al subtotal',
    iguales(calcularDescuentoVale(['discount_type' => 'monto', 'discount_value' => 50], 30), 30));
check('valor negativo nunca da descuento negativo',
    iguales(calcularDescuentoVale(['discount_type' => 'monto', 'discount_value' => -10], 100), 0));

// ============================================================
echo "\n== 2. Reglas de validación del vale\n";
checkLanza('vale inexistente es rechazado',
    fn() => validarVale($pdo, 'TST_NO_EXISTE', 100), 'no existe');
checkLanza('código vacío es rechazado',
    fn() => validarVale($pdo, '   ', 100), 'código del vale');

$v = crearVale($pdo, ['is_active' => 0]);
checkLanza('vale inactivo es rechazado',
    fn() => validarVale($pdo, $v['code'], 100), 'no está activo');

$v = crearVale($pdo, ['valid_until' => '2000-01-01']);
checkLanza('vale vencido es rechazado',
    fn() => validarVale($pdo, $v['code'], 100), 'vencido');

$v = crearVale($pdo, ['valid_from' => '2999-01-01']);
checkLanza('vale que aún no empieza es rechazado',
    fn() => validarVale($pdo, $v['code'], 100), 'aún no está vigente');

$v = crearVale($pdo, ['max_uses' => 2, 'used_count' => 2]);
checkLanza('vale con usos agotados es rechazado',
    fn() => validarVale($pdo, $v['code'], 100), 'límite de usos');

$v = crearVale($pdo, ['min_purchase' => 100]);
checkLanza('compra menor al mínimo es rechazada',
    fn() => validarVale($pdo, $v['code'], 99.99), 'compra mínima');
$r = validarVale($pdo, $v['code'], 100);
check('compra exactamente igual al mínimo es aceptada', iguales($r['discount'], 10));

$v = crearVale($pdo);
$r = validarVale($pdo, '  ' . strtolower($v['code']) . '  ', 200);
check('el código se acepta en minúsculas y con espacios', iguales($r['discount'], 20));

// ============================================================
echo "\n== 3. Transacciones y límite de usos\n";
$v = crearVale($pdo, ['max_uses' => 5]);

$pdo->beginTransaction();
consumirVale($pdo, $v['code'], 200);
$pdo->commit();
check('consumir + commit suma 1 uso', usosDe($pdo, $v['id']) === 1);

$pdo->beginTransaction();
consumirVale($pdo, $v['code'], 200);
$pdo->rollBack();
check('consumir + rollback (la venta falló) NO gasta el vale', usosDe($pdo, $v['id']) === 1);

$v1 = crearVale($pdo, ['max_uses' => 1]);
$pdo->beginTransaction();
consumirVale($pdo, $v1['code'], 200);
$pdo->commit();
$pdo->beginTransaction();
checkLanza('el segundo uso de un vale de 1 solo uso es rechazado',
    fn() => consumirVale($pdo, $v1['code'], 200), 'límite de usos');
$pdo->rollBack();
check('tras el rechazo, el contador sigue en 1', usosDe($pdo, $v1['id']) === 1);

try {
    consumirVale($pdo, $v1['code'], 200);   // sin transacción abierta
    check('consumirVale sin transacción lanza LogicException', false, 'no lanzó nada');
} catch (LogicException $e) {
    check('consumirVale sin transacción lanza LogicException', true);
}

devolverUsoVale($pdo, $v1['id']);
check('devolverUsoVale baja el contador de 1 a 0', usosDe($pdo, $v1['id']) === 0);
devolverUsoVale($pdo, $v1['id']);
check('devolverUsoVale nunca baja de 0', usosDe($pdo, $v1['id']) === 0);

$pdo->beginTransaction();
consumirVale($pdo, $v1['code'], 200);
$pdo->commit();
check('tras anular (devolver el uso) el vale vuelve a poder usarse', usosDe($pdo, $v1['id']) === 1);

// ============================================================
echo "\n== 4. Vista previa = venta definitiva (UI y servidor alineados)\n";
$v = crearVale($pdo, ['discount_type' => 'monto', 'discount_value' => 20, 'min_purchase' => 100]);
foreach ([100.00, 149.99, 500.00] as $subtotal) {
    $previa = validarVale($pdo, $v['code'], $subtotal)['discount'];
    $pdo->beginTransaction();
    $final = consumirVale($pdo, $v['code'], $subtotal)['discount'];
    $pdo->rollBack();
    check("subtotal $subtotal: descuento de la vista previa ($previa) = descuento de la venta ($final)",
        iguales($previa, $final));
}

// ============================================================
echo "\n== 5. Concurrencia (varios procesos a la vez, cada uno con su conexión)\n";

$v = crearVale($pdo, ['max_uses' => 3]);
$s = correrVentasSimultaneas($v['code'], 8);
check('8 ventas simultáneas con un vale de 3 usos: exactamente 3 pasan', contar($s, 'OK') === 3,
    'pasaron ' . contar($s, 'OK'));
check('las otras 5 son rechazadas por límite de usos', contar($s, 'ERR:') === 5 && contar($s, 'FATAL') === 0,
    implode(' | ', $s));
check('el contador queda en 3 (nunca se sobrepasa el límite)', usosDe($pdo, $v['id']) === 3,
    'quedó en ' . usosDe($pdo, $v['id']));

$v = crearVale($pdo, ['max_uses' => 1]);
$s = correrVentasSimultaneas($v['code'], 4);
check('4 ventas simultáneas peleando por el ÚLTIMO uso: solo 1 gana', contar($s, 'OK') === 1,
    'pasaron ' . contar($s, 'OK'));
check('el contador queda en 1', usosDe($pdo, $v['id']) === 1);

$v = crearVale($pdo);   // sin límite
$s = correrVentasSimultaneas($v['code'], 5);
check('vale sin límite: las 5 ventas simultáneas pasan', contar($s, 'OK') === 5, implode(' | ', $s));
check('sin límite no se pierde ningún uso (contador = 5)', usosDe($pdo, $v['id']) === 5,
    'quedó en ' . usosDe($pdo, $v['id']));

limpiarValesDePrueba($pdo);
terminar();
