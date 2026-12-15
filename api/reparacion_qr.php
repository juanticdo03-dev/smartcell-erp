<?php
// api/reparacion_qr.php
// Devuelve (y crea si hace falta) el token público y la URL del QR de una reparación.
//   GET  ?id=123                      -> token actual (lo crea si no existe)   [sesión iniciada]
//   POST id=123&action=regenerar      -> invalida el token anterior y crea otro [solo admin + CSRF]
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/config/auth_guard.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/../helpers/reparacion_qr.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    requireAdmin();
    require_once __DIR__ . '/../helpers/security.php';
    validateCSRFToken();
} elseif ($method === 'GET') {
    // TODO: cambiar por requireRole([...]) cuando Deyvis publique la función en auth_guard.php
    requireAuth();
} else {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $id = intval($method === 'POST' ? ($_POST['id'] ?? 0) : ($_GET['id'] ?? 0));
    if ($id <= 0) {
        http_response_code(422);
        echo json_encode(['status' => 'error', 'message' => 'ID de reparación no válido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Primero la URL pública: si no está bien configurada se falla antes de tocar la base de datos.
    $urlBase = qrUrlBasePublica(is_array($secrets ?? null) ? $secrets : [], $_SERVER, !empty($isLocal));

    $datos = ($method === 'POST' && ($_POST['action'] ?? '') === 'regenerar')
        ? qrRegenerarToken($pdo, $id)
        : qrObtenerOCrearToken($pdo, $id);

    if ($datos === null) {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Reparación no encontrada.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'status' => 'ok',
        'data'   => $datos + ['url' => $urlBase . '/pages/seguimiento.php?t=' . $datos['token']],
    ], JSON_UNESCAPED_UNICODE);
} catch (QrConfigException $e) {
    error_log('reparacion_qr (configuración): ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('reparacion_qr: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'No se pudo generar el código QR.'], JSON_UNESCAPED_UNICODE);
}
