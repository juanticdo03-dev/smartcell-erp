<?php
/**
 * Prueba real de conexión del bot.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso no permitido');
}

require_once __DIR__ .
    '/../../helpers/telegram.php';

try {
    telegramExigirConfiguracion();

    echo 'Token cargado: SI' . PHP_EOL;
    echo 'Chat ID cargado: SI' . PHP_EOL;

    $mensaje = "✅ <b>SmartCell ERP</b>\n\n" .
               "Prueba de conexión del bot de Telegram.";

    $r = enviarMensajeTelegram($mensaje);

    if (($r['ok'] ?? false) !== true) {
        telegramRegistrarError(
            'CONNECTION_TEST_FAILED',
            [
                'reason' =>
                    $r['error'] ?? 'ERROR_DESCONOCIDO',

                'http_code' =>
                    $r['http_code'] ?? 0,
            ]
        );

        fwrite(
            STDERR,
            'Fallo de conexion: ' .
            ($r['error'] ?? 'ERROR') .
            ' (HTTP ' .
            ($r['http_code'] ?? 0) .
            ')' .
            PHP_EOL
        );

        exit(1);
    }

    echo 'Conexion confirmada por Telegram ' .
         '(HTTP 200).' .
         PHP_EOL;

} catch (Throwable $e) {
    telegramRegistrarError(
        'CONNECTION_TEST_EXCEPTION',
        [
            'reason' => telegramRazonExcepcion($e),
            'error_class' => get_class($e),
        ]
    );

    fwrite(
        STDERR,
        'ERROR: Configura las variables de entorno.' .
        PHP_EOL
    );

    exit(1);
}