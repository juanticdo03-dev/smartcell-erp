<?php
/**
 * SmartCell ERP - Worker de Telegram.
 */

require_once __DIR__ . '/telegram.php';

function telegramEstadoTrasIntento(
    array $resultado,
    int $intentos,
    int $maxIntentos = 3
): array {
    if (($resultado['ok'] ?? false) === true) {
        return ['SUCCESS', 0];
    }

    $codigo = (int) ($resultado['http_code'] ?? 0);

    $reintentable =
        in_array($codigo, [0, 408, 429], true) ||
        $codigo >= 500;

    if ($intentos >= $maxIntentos || !$reintentable) {
        return ['FAILED', 0];
    }

    $espera = max(
        60 * (2 ** ($intentos - 1)),
        (int) ($resultado['retry_after'] ?? 0)
    );

    return ['RETRY', min(900, $espera)];
}

function telegramConLock(
    PDO $pdo,
    callable $operacion
) {
    $nombre = 'smartcell_telegram_worker';

    $lock = $pdo->prepare(
        'SELECT GET_LOCK(?, 0)'
    );

    $lock->execute([$nombre]);

    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException(
            'Otro worker Telegram esta funcionando.'
        );
    }

    try {
        return $operacion();
    } finally {
        try {
            $pdo->prepare(
                'SELECT RELEASE_LOCK(?)'
            )->execute([$nombre]);
        } catch (Throwable $e) {
            telegramRegistrarError(
                'WORKER_UNLOCK_FAILED',
                ['reason' => 'FALLO_LIBERAR_LOCK']
            );
        }
    }
}

function telegramProcesarLote(
    PDO $pdo,
    bool $soloPruebas = false,
    ?array $simulado = null
): array {
    if ($soloPruebas) {
        if (
            getenv('APP_ENV') !== 'local' ||
            $simulado === null
        ) {
            throw new RuntimeException(
                'Simulacion permitida solo en local.'
            );
        }
    } elseif ($simulado !== null) {
        throw new RuntimeException(
            'No se puede simular un envio del worker real.'
        );
    }

    $maxIntentos = 3;
    $limite = 20;
    $procesados = [];

    // Recuperar procesos interrumpidos.
    if (!$soloPruebas) {
        $vencidos = $pdo->query(
            "SELECT id, attempts, event_type
             FROM telegram_outbox
             WHERE status = 'PROCESSING'
               AND processing_started_at <
                   NOW() - INTERVAL 5 MINUTE
               AND event_key NOT LIKE 'TEST_TELEGRAM:%'"
        )->fetchAll(PDO::FETCH_ASSOC);

        foreach ($vencidos as $fila) {
            $id = (int) $fila['id'];

            $nuevo = (int) $fila['attempts'] >= $maxIntentos
                ? 'FAILED'
                : 'RETRY';

            $pdo->beginTransaction();

            try {
                $pdo->prepare(
                    "UPDATE telegram_outbox
                     SET status = ?,
                         processing_started_at = NULL,
                         next_attempt_at = NOW()
                     WHERE id = ?
                       AND status = 'PROCESSING'"
                )->execute([$nuevo, $id]);

                $pdo->prepare(
                    "INSERT INTO telegram_logs
                        (notification_id, status, http_code,
                         error_message)
                     VALUES (?, 'FAILED', 0, ?)"
                )->execute([
                    $id,
                    'WORKER_INTERRUMPIDO_RESULTADO_DESCONOCIDO'
                ]);

                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $e;
            }

            telegramRegistrarError('WORKER_RECOVERY', [
                'notification_id' => $id,
                'event_type' => $fila['event_type'],
                'reason' => 'RESULTADO_PREVIO_DESCONOCIDO',
                'state' => $nuevo,
            ]);
        }
    }

    $filtro = $soloPruebas
        ? "AND event_key LIKE 'TEST_TELEGRAM:%'"
        : "AND event_key NOT LIKE 'TEST_TELEGRAM:%'";

    $stmt = $pdo->prepare(
        "SELECT id, event_type, message, attempts
         FROM telegram_outbox
         WHERE status IN ('PENDING', 'RETRY')
           AND next_attempt_at <= NOW()
           AND attempts < ?
           {$filtro}
         ORDER BY id ASC
         LIMIT {$limite}"
    );

    $stmt->execute([$maxIntentos]);

    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($filas as $fila) {
        $id = (int) $fila['id'];
        $intentos = (int) $fila['attempts'] + 1;

        $marcar = $pdo->prepare(
            "UPDATE telegram_outbox
             SET status = 'PROCESSING',
                 attempts = ?,
                 processing_started_at = NOW()
             WHERE id = ?
               AND status IN ('PENDING', 'RETRY')"
        );

        $marcar->execute([$intentos, $id]);

        if ($marcar->rowCount() !== 1) {
            continue;
        }

        try {
            $respuesta = $soloPruebas
                ? $simulado
                : enviarMensajeTelegram(
                    (string) $fila['message']
                );
        } catch (Throwable $e) {
            telegramRegistrarError(
                'WORKER_SEND_EXCEPTION',
                [
                    'notification_id' => $id,
                    'reason' => telegramRazonExcepcion($e),
                    'error_class' => get_class($e),
                ]
            );

            $respuesta = [
                'ok' => false,
                'http_code' => 0,
                'error' => 'EXCEPCION_ENVIO',
            ];
        }

        [$estado, $espera] = telegramEstadoTrasIntento(
            $respuesta,
            $intentos,
            $maxIntentos
        );

        $http = (int) ($respuesta['http_code'] ?? 0);

        $error = $estado === 'SUCCESS'
            ? null
            : telegramValorSeguro(
                $respuesta['error'] ?? 'ERROR_DESCONOCIDO',
                120
            );

        $pdo->beginTransaction();

        try {
            $pdo->prepare(
                "INSERT INTO telegram_logs
                    (notification_id, status, http_code,
                     error_message)
                 VALUES (?, ?, ?, ?)"
            )->execute([
                $id,
                $estado === 'SUCCESS'
                    ? 'SUCCESS'
                    : 'FAILED',
                $http,
                $error,
            ]);

            $pdo->prepare(
                "UPDATE telegram_outbox
                 SET status = ?,
                     next_attempt_at =
                         DATE_ADD(NOW(), INTERVAL ? SECOND),
                     processing_started_at = NULL,
                     sent_at = CASE
                         WHEN ? = 'SUCCESS'
                         THEN NOW()
                         ELSE sent_at
                     END
                 WHERE id = ?"
            )->execute([
                $estado,
                $espera,
                $estado,
                $id,
            ]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            telegramRegistrarError('WORKER_DB_FAILED', [
                'notification_id' => $id,
                'reason' => telegramRazonExcepcion($e),
                'error_class' => get_class($e),
                'error_code' => (string) $e->getCode(),
            ]);

            throw $e;
        }

        if ($estado !== 'SUCCESS') {
            telegramRegistrarError('SEND_FAILED', [
                'notification_id' => $id,
                'event_type' => $fila['event_type'],
                'http_code' => $http,
                'reason' => $error,
                'state' => $estado,
                'attempt' => $intentos,
            ]);
        }

        $procesados[] = [
            'id' => $id,
            'status' => $estado,
            'attempts' => $intentos,
            'http' => $http,
        ];
    }

    return $procesados;
}