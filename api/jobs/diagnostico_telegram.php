<?php
/**
 * Diagnóstico de Telegram.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso no permitido');
}

date_default_timezone_set('America/Lima');

require_once __DIR__ .
    '/../../helpers/telegram.php';

require_once __DIR__ . '/telegram_db.php';

try {
    $pdo = telegramConectarBD();

    echo '=== SmartCell Telegram ===' . PHP_EOL;
    echo 'Entorno: ' .
         getenv('APP_ENV') .
         PHP_EOL;

    echo 'Telegram configurado: ' .
         (
            telegramConfiguracionValida()
                ? 'SI'
                : 'NO'
         ) . PHP_EOL;

    $estados = $pdo->query(
        "SELECT status, COUNT(*) AS total
         FROM telegram_outbox
         GROUP BY status
         ORDER BY status"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($estados as $e) {
        echo "{$e['status']}: {$e['total']}" .
             PHP_EOL;
    }

    $pendientes = (int) $pdo->query(
        "SELECT COUNT(*)
         FROM telegram_outbox
         WHERE status IN ('PENDING', 'RETRY')
           AND next_attempt_at <
               NOW() - INTERVAL 10 MINUTE
           AND event_key NOT LIKE 'TEST_TELEGRAM:%'"
    )->fetchColumn();

    $colgados = (int) $pdo->query(
        "SELECT COUNT(*)
         FROM telegram_outbox
         WHERE status = 'PROCESSING'
           AND processing_started_at <
               NOW() - INTERVAL 5 MINUTE"
    )->fetchColumn();

    $fallidos = (int) $pdo->query(
        "SELECT COUNT(*)
         FROM telegram_outbox
         WHERE status = 'FAILED'
           AND event_key NOT LIKE 'TEST_TELEGRAM:%'"
    )->fetchColumn();

    echo 'Pendientes atrasados: ' .
         $pendientes .
         PHP_EOL;

    echo 'Procesamientos bloqueados: ' .
         $colgados .
         PHP_EOL;

    echo 'Fallos definitivos: ' .
         $fallidos .
         PHP_EOL;

    $ruta = telegramRutaLog();

    echo 'Registro JSON: ' .
         (
            is_file($ruta)
                ? 'existe'
                : 'sin incidencias o no creado'
         ) . PHP_EOL;

    $erroresEncolado = 0;

    if (
        is_file($ruta) &&
        is_readable($ruta)
    ) {
        $lector = new SplFileObject($ruta);

        while (!$lector->eof()) {
            $linea = $lector->fgets();

            if (
                strpos(
                    $linea,
                    'ENQUEUE_FAILED'
                ) === false
            ) {
                continue;
            }

            $obj = json_decode(
                $linea,
                true
            );

            if (
                is_array($obj) &&
                ($obj['etapa'] ?? '') === 'ENQUEUE_FAILED' &&
                isset($obj['fecha']) &&
                strtotime($obj['fecha']) >=
                    time() - 86400
            ) {
                $erroresEncolado++;
            }
        }
    }

    echo 'Fallos de encolado ultimas 24 h: ' .
         $erroresEncolado .
         PHP_EOL;

    if (
        $pendientes ||
        $colgados ||
        $fallidos ||
        $erroresEncolado
    ) {
        echo 'ALERTA: Hay incidencias.' .
             PHP_EOL;

        exit(2);
    }

    echo 'Sin incidencias en la cola.' .
         PHP_EOL;

} catch (Throwable $e) {
    telegramRegistrarError(
        'DIAGNOSTIC_FAILED',
        [
            'reason' => telegramRazonExcepcion($e),
        ]
    );

    fwrite(
        STDERR,
        'No se pudo consultar el diagnostico.' .
        PHP_EOL
    );

    exit(1);
}