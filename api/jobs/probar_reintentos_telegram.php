<?php
/**
 * Prueba de reintentos con HTTP 503 simulado.
 * Solo se ejecuta en entorno local.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso no permitido');
}

if (getenv('APP_ENV') !== 'local') {
    fwrite(
        STDERR,
        "Solo APP_ENV=local.\n"
    );

    exit(1);
}

require_once __DIR__ .
    '/../../helpers/telegram_worker.php';

require_once __DIR__ . '/telegram_db.php';

try {
    $pdo = telegramConectarBD();

    $clave = 'TEST_TELEGRAM:' .
        bin2hex(random_bytes(8));

    $stmt = $pdo->prepare(
        "INSERT INTO telegram_outbox
            (event_key, event_type, message, status)
         VALUES (
             ?,
             'TEST_TELEGRAM',
             'SIMULACION_LOCAL_NO_ENVIAR',
             'PENDING'
         )"
    );

    $stmt->execute([$clave]);

    $id = (int) $pdo->lastInsertId();

    // Verificar prevención de duplicados.
    $pdo->prepare(
        "INSERT INTO telegram_outbox
            (event_key, event_type, message, status)
         VALUES (
             ?,
             'TEST_TELEGRAM',
             'SIMULACION_LOCAL_NO_ENVIAR',
             'PENDING'
         )
         ON DUPLICATE KEY UPDATE
             event_key = event_key"
    )->execute([$clave]);

    $contar = $pdo->prepare(
        "SELECT COUNT(*)
         FROM telegram_outbox
         WHERE event_key = ?"
    );

    $contar->execute([$clave]);

    if ((int) $contar->fetchColumn() !== 1) {
        throw new RuntimeException(
            'Falla la idempotencia.'
        );
    }

    echo 'Idempotencia: OK.' . PHP_EOL;

    for ($i = 1; $i <= 3; $i++) {
        $pdo->prepare(
            "UPDATE telegram_outbox
             SET next_attempt_at = NOW()
             WHERE id = ?"
        )->execute([$id]);

        telegramConLock(
            $pdo,
            static fn() => telegramProcesarLote(
                $pdo,
                true,
                [
                    'ok' => false,
                    'http_code' => 503,
                    'error' => 'SIMULACION_HTTP_503',
                ]
            )
        );

        $stmt = $pdo->prepare(
            "SELECT status, attempts
             FROM telegram_outbox
             WHERE id = ?"
        );

        $stmt->execute([$id]);

        $actual = $stmt->fetch(
            PDO::FETCH_ASSOC
        );

        $esperado = $i < 3
            ? 'RETRY'
            : 'FAILED';

        if (
            !$actual ||
            $actual['status'] !== $esperado ||
            (int) $actual['attempts'] !== $i
        ) {
            throw new RuntimeException(
                'Estado incorrecto en la prueba.'
            );
        }

        echo "Intento {$i}: " .
             "{$actual['status']} " .
             "(HTTP 503 simulado)." .
             PHP_EOL;
    }

    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM telegram_logs
         WHERE notification_id = ?
           AND status = 'FAILED'"
    );

    $stmt->execute([$id]);

    if ((int) $stmt->fetchColumn() !== 3) {
        throw new RuntimeException(
            'Faltan registros de auditoria.'
        );
    }

    echo "PRUEBA APROBADA.\n";
    echo "Evento #{$id}: 3 intentos.\n";
    echo "Estados: RETRY, RETRY, FAILED.\n";
    echo "Se registraron 3 logs.\n";
    echo "No se enviaron mensajes reales.\n";

} catch (Throwable $e) {
    telegramRegistrarError(
        'RETRY_TEST_FAILED',
        [
            'reason' => telegramRazonExcepcion($e),
            'error_class' => get_class($e),
        ]
    );

    fwrite(
        STDERR,
        "FALLO la prueba de reintentos.\n"
    );

    exit(1);
}