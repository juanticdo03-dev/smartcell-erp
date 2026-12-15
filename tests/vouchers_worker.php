<?php
/**
 * Proceso hijo para la prueba de concurrencia. NO se ejecuta a mano.
 * Guardar en: tests/vouchers_worker.php
 * Simula UNA venta que intenta usar un vale: abre su propia conexión y transacción.
 */
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../api/config/vouchers.php';

$code     = $argv[1] ?? '';
$subtotal = (float) ($argv[2] ?? 200);
$pdo      = null;

try {
    $pdo = testPdo();
    $pdo->beginTransaction();
    consumirVale($pdo, $code, $subtotal);
    usleep(300000);          // 0,3 s con la transacción abierta: obliga a los demás a esperar
    $pdo->commit();
    echo "OK";
} catch (RuntimeException $e) {
    if ($pdo && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "ERR:" . $e->getMessage();
} catch (Throwable $e) {
    if ($pdo && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "FATAL:" . $e->getMessage();
}
