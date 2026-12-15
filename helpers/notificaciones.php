<?php
/**
 * SmartCell ERP - Gestión de Notificaciones de Reparaciones (3 Canales).
 */

require_once __DIR__ . '/telegram.php';
require_once __DIR__ . '/reparacion_qr.php';

/**
 * Normaliza los distintos nombres de estado usados en BD/UI hacia los 4 estados oficiales.
 */
function normalizarEstadoReparacion(string $estado): string
{
    $limpio = mb_strtolower(trim($estado), 'UTF-8');

    return match ($limpio) {
        'recibido' => 'recibido',
        'en_reparacion', 'en reparación' => 'en_reparacion',
        'en_observacion', 'en observación', 'observacion' => 'en_observacion',
        'listo', 'listo_para_entrega', 'listo para entrega', 'reparado' => 'listo',
        default => $limpio,
    };
}

/**
 * Etiqueta legible y plantilla de mensaje para el cliente según el estado.
 */
function construirMensajeEstado(array $datos, string $estadoNormalizado, ?string $urlSeguimiento = null): array
{
    $cliente = trim(($datos['first_name'] ?? '') . ' ' . ($datos['last_name'] ?? ''));
    if ($cliente === '') {
        $cliente = 'Cliente';
    }

    $codigo = $datos['repair_code'] ?? ('REP-' . $datos['id']);
    $equipo = trim((string) (($datos['device_type'] ?? '') . ' ' . ($datos['device_description'] ?? '')));
    if ($equipo === '') {
        $equipo = 'Equipo';
    }
    $falla = trim((string) ($datos['fault_description'] ?? ''));
    if ($falla === '') {
        $falla = '-';
    }

    $total    = number_format((float) ($datos['total_amount'] ?? 0), 2, '.', '');
    $adelanto = number_format((float) ($datos['advance_amount'] ?? 0), 2, '.', '');
    $saldo    = number_format(max(0, (float) ($datos['total_amount'] ?? 0) - (float) ($datos['advance_amount'] ?? 0)), 2, '.', '');

    $meta = match ($estadoNormalizado) {
        'recibido' => [
            'etiqueta' => 'Recibido',
            'titulo'   => "Equipo recibido ({$codigo})",
            'intro'    => "Hola {$cliente}, te saludamos de SmartCell. Hemos recibido tu equipo y te compartimos los detalles de tu servicio técnico:",
        ],
        'en_reparacion' => [
            'etiqueta' => 'En reparación',
            'titulo'   => "En reparación ({$codigo})",
            'intro'    => "Hola {$cliente}, te saludamos de SmartCell. Tu equipo ya se encuentra en reparación por nuestro equipo técnico:",
        ],
        'listo' => [
            'etiqueta' => 'Listo para entrega',
            'titulo'   => "¡Listo para entrega! ({$codigo})",
            'intro'    => "¡Buenas noticias {$cliente}! Te saludamos de SmartCell. Tu equipo ya está listo para entrega en nuestra tienda:",
        ],
        'entregado' => [
            'etiqueta' => 'Entregado',
            'titulo'   => "Equipo entregado ({$codigo})",
            'intro'    => "Hola {$cliente}, te saludamos de SmartCell. Confirmamos la entrega de tu equipo:",
        ],
        default => [
            'etiqueta' => ucfirst(str_replace('_', ' ', $estadoNormalizado)),
            'titulo'   => "Actualización de orden ({$codigo})",
            'intro'    => "Hola {$cliente}, te saludamos de SmartCell. Te compartimos la actualización de tu servicio técnico:",
        ],
    };

    $mensaje = $meta['intro'] . "\n\n"
        . "*Orden:* {$codigo}\n"
        . "*Dispositivo:* {$equipo}\n"
        . "*Motivo de reparación:* {$falla}\n"
        . "*Estado actual:* {$meta['etiqueta']}\n"
        . "*Total:* S/ {$total}\n"
        . "*Adelanto:* S/ {$adelanto}\n"
        . "*Saldo pendiente:* S/ {$saldo}";

    if ($urlSeguimiento !== null && $urlSeguimiento !== '') {
        $mensaje .= "\n\n📲 *Sigue el estado y evidencias de tu equipo aquí:*\n{$urlSeguimiento}";
    }

    $mensaje .= "\n\n¡Gracias por confiar en SmartCell!";

    return [
        'etiqueta' => $meta['etiqueta'],
        'titulo'   => $meta['titulo'],
        'mensaje'  => $mensaje,
    ];
}

/**
 * Genera enlace directo wa.me con prefijo de Perú (+51) si tiene 9 dígitos.
 */
function generarEnlaceWhatsApp(?string $telefono, string $mensaje): ?string
{
    if ($telefono === null || trim($telefono) === '') {
        return null;
    }

    $soloDigitos = preg_replace('/\D+/', '', $telefono);
    if ($soloDigitos === '') {
        return null;
    }

    // Si es número móvil peruano de 9 dígitos (ej. 999236683), anteponer 51
    if (strlen($soloDigitos) === 9 && str_starts_with($soloDigitos, '9')) {
        $soloDigitos = '51' . $soloDigitos;
    }

    return 'https://wa.me/' . $soloDigitos . '?text=' . rawurlencode($mensaje);
}

/**
 * Dispara los 3 canales de notificación ante un cambio de estado de reparación.
 */
function notificarCambioEstadoReparacion(
    PDO $pdo,
    int $repairId,
    string $nuevoEstado,
    ?string $estadoAnterior = null
): array {
    $stmt = $pdo->prepare("
        SELECT 
            dr.id,
            dr.repair_code,
            dr.client_id,
            dr.device_type,
            dr.device_description,
            dr.fault_description,
            dr.total_amount,
            dr.advance_amount,
            dr.status,
            c.first_name,
            c.last_name,
            c.phone
        FROM device_repairs dr
        LEFT JOIN clients c ON c.id = dr.client_id
        WHERE dr.id = ? AND dr.deleted_at IS NULL
        LIMIT 1
    ");
    $stmt->execute([$repairId]);
    $reparacion = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$reparacion) {
        return ['ok' => false, 'error' => 'Reparación no encontrada'];
    }

    // Obtener enlace público de seguimiento QR (sin romper notificación si falta config)
    $urlSeguimiento = null;
    try {
        global $secrets, $isLocal;
        $tokenData = qrObtenerOCrearToken($pdo, $repairId);
        if ($tokenData !== null && !empty($tokenData['token'])) {
            $urlBase = qrUrlBasePublica(is_array($secrets ?? null) ? $secrets : [], $_SERVER, !empty($isLocal));
            $urlSeguimiento = $urlBase . '/pages/seguimiento.php?t=' . $tokenData['token'];
        }
    } catch (Throwable $eQr) {
        error_log("SmartCell QR en notificación [repair $repairId]: " . $eQr->getMessage());
    }

    $estadoNorm = normalizarEstadoReparacion($nuevoEstado);
    $plantilla  = construirMensajeEstado($reparacion, $estadoNorm, $urlSeguimiento);
    $codigo     = $reparacion['repair_code'] ?? ('REP-' . $repairId);

    // CANAL 3: Enlace directo WhatsApp (wa.me)
    $whatsappUrl = generarEnlaceWhatsApp($reparacion['phone'] ?? null, $plantilla['mensaje']);

    // CANAL 1: Telegram (usa clave única por orden + estado para evitar duplicados)
    $operacionKey = $codigo . '_' . $estadoNorm;
    $telegramOk = registrarEventoTelegramSeguro(
        $pdo,
        'REPARACION_ESTADO',
        $operacionKey,
        [
            'codigo' => $codigo,
            'estado' => $plantilla['etiqueta'],
        ]
    );

    // CANAL 2: Notificación interna en el ERP
    $notificationId = null;
    try {
        $ins = $pdo->prepare("
            INSERT INTO notifications 
                (repair_id, client_id, status_from, status_to, title, message, whatsapp_url, telegram_queued)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute([
            (int) $reparacion['id'],
            (int) $reparacion['client_id'],
            $estadoAnterior,
            $estadoNorm,
            $plantilla['titulo'],
            $plantilla['mensaje'],
            $whatsappUrl,
            $telegramOk ? 1 : 0,
        ]);
        $notificationId = (int) $pdo->lastInsertId();
    } catch (Throwable $e) {
        error_log('SmartCell Notifications Error: ' . $e->getMessage());
    }

    return [
        'ok'              => true,
        'notification_id' => $notificationId,
        'estado'          => $estadoNorm,
        'estado_label'    => $plantilla['etiqueta'],
        'titulo'          => $plantilla['titulo'],
        'mensaje'         => $plantilla['mensaje'],
        'telefono'        => $reparacion['phone'] ?? null,
        'whatsapp_url'    => $whatsappUrl,
        'telegram_queued' => $telegramOk,
    ];
}