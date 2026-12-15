<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAuth();
require_once __DIR__ . '/config/db.php';

$method = $_SERVER['REQUEST_METHOD'];

try {
    // GET: Listar últimas notificaciones internas y conteo de no leídas
    if ($method === 'GET') {
        $soloNoLeidas = ($_GET['unread'] ?? '') === '1';
        $where = $soloNoLeidas ? 'WHERE n.is_read = 0' : '';

        $stmt = $pdo->query("
            SELECT 
                n.id,
                n.repair_id,
                n.client_id,
                n.status_from,
                n.status_to,
                n.title,
                n.message,
                n.whatsapp_url,
                n.telegram_queued,
                n.is_read,
                n.created_at,
                dr.repair_code,
                dr.device_description,
                TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS client_name,
                c.phone AS client_phone
            FROM notifications n
            LEFT JOIN device_repairs dr ON dr.id = n.repair_id
            LEFT JOIN clients c ON c.id = n.client_id
            {$where}
            ORDER BY n.id DESC
            LIMIT 50
        ");
        $lista = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $unreadCount = (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE is_read = 0")->fetchColumn();

        echo json_encode([
            'status'       => 'ok',
            'unread_count' => $unreadCount,
            'data'         => $lista
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // PUT / POST: Marcar una o todas las notificaciones como leídas
    if ($method === 'PUT' || $method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;

        if (!empty($input['mark_all'])) {
            $pdo->exec("UPDATE notifications SET is_read = 1 WHERE is_read = 0");
            echo json_encode(['status' => 'ok', 'message' => 'Todas las notificaciones marcadas como leídas.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $id = intval($input['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(422);
            echo json_encode(['status' => 'error', 'message' => 'ID de notificación inválido.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ?");
        $stmt->execute([$id]);

        echo json_encode(['status' => 'ok', 'message' => 'Notificación marcada como leída.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    error_log('Error en api/notificaciones.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Error interno al gestionar notificaciones.'], JSON_UNESCAPED_UNICODE);
}