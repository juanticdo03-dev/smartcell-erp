<?php
/**
 * Procesar notificaciones pendientes.
 * Ejecutar únicamente desde PHP CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso no permitido');
}

date_default_timezone_set('America/Lima');

require_once __DIR__ .
    '/../../helpers/telegram_worker.php';

require_once __DIR__ . '/telegram_db.php';

try {
    telegramExigirConfiguracion();

    $pdo = telegramConectarBD();

    $procesados = telegramConLock(
        $pdo,
        static fn() => telegramProcesarLote($pdo)
    );

    foreach ($procesados as $p) {
        echo "Notificacion #{$p['id']}: " .
             "{$p['status']} " .
             "({$p['attempts']} intento/s; " .
             "HTTP {$p['http']})" .
             PHP_EOL;
    }

    echo 'Procesamiento terminado: ' .
         count($procesados) .
         ' evento(s).' .
         PHP_EOL;

} catch (Throwable $e) {
    telegramRegistrarError('WORKER_FATAL', [
        'reason' => telegramRazonExcepcion($e),
        'error_class' => get_class($e),
        'error_code' => (string) $e->getCode(),
    ]);

    fwrite(
        STDERR,
        'ERROR: El worker no pudo ejecutarse. ' .
        'Revisa configuracion y logs.' .
        PHP_EOL
    );

    exit(1);
}