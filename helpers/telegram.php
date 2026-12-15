<?php
/**
 * SmartCell ERP - Encolado y envío de Telegram.
 */

require_once __DIR__ . '/../api/config/telegram.php';
require_once __DIR__ . '/telegram_logger.php';

const TELEGRAM_EVENTOS = [
    'VENTA' => 'Nueva venta registrada',
    'COMPRA' => 'Nueva compra registrada',
    'REPARACION' => 'Nueva reparación registrada',
    'REPARACION_ESTADO' => 'Cambio de estado de reparación',
    'INGRESO_PRODUCTO' => 'Ingreso de productos',
    'DEVOLUCION' => 'Devolución registrada',
    'ANULACION' => 'Operación anulada',
    'VALE_CREADO' => 'Vale creado',
    'VALE_UTILIZADO' => 'Vale utilizado',
    'TRASLADO' => 'Traslado de productos',
    'STOCK_BAJO' => 'Alerta de stock bajo',
];

const TELEGRAM_CAMPOS = [
    'codigo' => 'Código',
    'importe' => 'Importe',
    'cantidad' => 'Cantidad',
    'estado' => 'Estado',
    'stock' => 'Stock actual',
];

function registrarEventoTelegram(
    PDO $pdo,
    string $tipoEvento,
    int|string $operacionId,
    array $detalles = []
): bool {
    if (!isset(TELEGRAM_EVENTOS[$tipoEvento])) {
        throw new InvalidArgumentException(
            'Tipo de evento no admitido.'
        );
    }

    $id = trim((string) $operacionId);

    if (
        $id === '' ||
        strlen($id) > 100 ||
        !preg_match('/^[A-Za-z0-9_:.-]+$/D', $id)
    ) {
        throw new InvalidArgumentException(
            'Identificador de operación no válido.'
        );
    }

    $eventKey = $tipoEvento . ':' . $id;

    if (strlen($eventKey) > 150) {
        throw new InvalidArgumentException(
            'Clave de evento demasiado larga.'
        );
    }

    $esc = static fn(string $valor): string =>
        htmlspecialchars(
            $valor,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

    $mensaje = "🔔 <b>" .
        $esc(TELEGRAM_EVENTOS[$tipoEvento]) .
        "</b>\n\n";

    $mensaje .= '<b>Operación:</b> ' .
        $esc($id) . "\n";

    foreach (TELEGRAM_CAMPOS as $campo => $etiqueta) {
        if (
            isset($detalles[$campo]) &&
            is_scalar($detalles[$campo])
        ) {
            $mensaje .= '<b>' .
                $esc($etiqueta) .
                ':</b> ' .
                $esc((string) $detalles[$campo]) .
                "\n";
        }
    }

    if (strlen($mensaje) > 3800) {
        throw new InvalidArgumentException(
            'Mensaje demasiado largo.'
        );
    }

    $stmt = $pdo->prepare(
        "INSERT INTO telegram_outbox
            (event_key, event_type, message, status)
         VALUES (?, ?, ?, 'PENDING')
         ON DUPLICATE KEY UPDATE event_key = event_key"
    );

    if (!$stmt->execute([
        $eventKey,
        $tipoEvento,
        $mensaje
    ])) {
        throw new RuntimeException(
            'No se pudo insertar el evento en la cola.'
        );
    }

    return true;
}

/**
 * No interrumpir las operaciones principales del ERP.
 * Registrar el error de forma estructurada.
 */
function registrarEventoTelegramSeguro(
    PDO $pdo,
    string $tipoEvento,
    int|string $operacionId,
    array $detalles = []
): bool {
    try {
        return registrarEventoTelegram(
            $pdo,
            $tipoEvento,
            $operacionId,
            $detalles
        );
    } catch (Throwable $e) {
        telegramRegistrarError('ENQUEUE_FAILED', [
            'event_type' => $tipoEvento,
            'operation_id' => $operacionId,
            'reason' => telegramRazonExcepcion($e),
            'error_class' => get_class($e),
            'error_code' => (string) $e->getCode(),
        ]);

        return false;
    }
}

function enviarMensajeTelegram(string $mensaje): array
{
    if (!telegramConfiguracionValida()) {
        return [
            'ok' => false,
            'http_code' => 0,
            'error' => 'TELEGRAM_SIN_CONFIGURAR',
        ];
    }

    if (!function_exists('curl_init')) {
        return [
            'ok' => false,
            'http_code' => 0,
            'error' => 'CURL_NO_DISPONIBLE',
        ];
    }

    $ch = curl_init(
        'https://api.telegram.org/bot' .
        TELEGRAM_BOT_TOKEN .
        '/sendMessage'
    );

    if ($ch === false) {
        return [
            'ok' => false,
            'http_code' => 0,
            'error' => 'CURL_NO_INICIADO',
        ];
    }

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'chat_id' => TELEGRAM_CHAT_ID,
            'text' => $mensaje,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => 'true',
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    $respuesta = curl_exec($ch);
    $codigo = (int) curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    $falloCurl = curl_errno($ch) !== 0;

    unset($ch);

    $datos = is_string($respuesta)
        ? json_decode($respuesta, true)
        : null;

    if (
        $codigo === 200 &&
        is_array($datos) &&
        ($datos['ok'] ?? false) === true
    ) {
        return [
            'ok' => true,
            'http_code' => 200,
            'error' => null,
        ];
    }

    $razon = $falloCurl
        ? 'ERROR_TRANSPORTE'
        : match ($codigo) {
            400 => 'SOLICITUD_INVALIDA',
            401, 404 => 'TOKEN_INVALIDO',
            403 => 'SIN_PERMISOS_CHAT',
            408 => 'TIMEOUT_TELEGRAM',
            429 => 'LIMITE_SOLICITUDES',
            default => (
                $codigo >= 500
                    ? 'ERROR_SERVIDOR_TELEGRAM'
                    : 'RESPUESTA_NO_CONFIRMADA'
            ),
        };

    $retryAfter = is_array($datos)
        ? (int) ($datos['parameters']['retry_after'] ?? 0)
        : 0;

    return [
        'ok' => false,
        'http_code' => $codigo,
        'error' => $razon,
        'retry_after' => max(
            0,
            min(900, $retryAfter)
        ),
    ];
}