<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/config/db.php';

requireAuth();
requireAdminForMethods(['POST', 'PUT', 'DELETE']);

$method = $_SERVER['REQUEST_METHOD'];

if (in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
    validateCSRFToken();
}

try {
    if ($method === 'GET') {
        $all = isset($_GET['all']) && $_GET['all'] == '1';
        $sql = $all
            ? "SELECT * FROM locations WHERE deleted_at IS NULL ORDER BY id DESC"
            : "SELECT * FROM locations WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id DESC";

        $stmt = $pdo->query($sql);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['status'] = ((int)$r['is_active'] === 1) ? 'activo' : 'inactivo';
        }

        echo json_encode(['status' => 'ok', 'data' => $rows]);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

    if ($method === 'POST') {
        $name         = trim($input['name'] ?? '');
        $address      = trim($input['address'] ?? '') ?: null;
        $reference    = trim($input['reference'] ?? '') ?: null;
        $contactName  = trim($input['contact_name'] ?? '') ?: null;
        $contactPhone = trim($input['contact_phone'] ?? '') ?: null;
        $contactEmail = trim($input['contact_email'] ?? '') ?: null;
        $isActive     = isset($input['is_active'])
            ? (int)$input['is_active']
            : (($input['status'] ?? 'activo') === 'inactivo' ? 0 : 1);

        if ($name === '') {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'El nombre es obligatorio.']);
            exit;
        }

        $sql = "INSERT INTO locations (name, address, reference, contact_name, contact_phone, contact_email, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$name, $address, $reference, $contactName, $contactPhone, $contactEmail, $isActive]);

        echo json_encode([
            'status' => 'ok',
            'message' => 'Ubicación creada correctamente.',
            'id' => $pdo->lastInsertId()
        ]);
        exit;
    }

    if ($method === 'PUT') {
        $id = intval($input['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'ID inválido.']);
            exit;
        }

        // Si solo se envía cambio de estado (activar/desactivar)
        if (count($input) <= 2 && (isset($input['is_active']) || isset($input['status']))) {
            $isActive = isset($input['is_active'])
                ? (int)$input['is_active']
                : (($input['status'] === 'activo' || $input['status'] === '1') ? 1 : 0);

            $stmt = $pdo->prepare("UPDATE locations SET is_active = ? WHERE id = ?");
            $stmt->execute([$isActive, $id]);

            echo json_encode(['status' => 'ok', 'message' => 'Estado actualizado.']);
            exit;
        }

        $name         = trim($input['name'] ?? '');
        $address      = trim($input['address'] ?? '') ?: null;
        $reference    = trim($input['reference'] ?? '') ?: null;
        $contactName  = trim($input['contact_name'] ?? '') ?: null;
        $contactPhone = trim($input['contact_phone'] ?? '') ?: null;
        $contactEmail = trim($input['contact_email'] ?? '') ?: null;
        $isActive     = isset($input['is_active'])
            ? (int)$input['is_active']
            : (($input['status'] ?? 'activo') === 'inactivo' ? 0 : 1);

        if ($name === '') {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'El nombre es obligatorio.']);
            exit;
        }

        $sql = "UPDATE locations 
                SET name = ?, address = ?, reference = ?, contact_name = ?, contact_phone = ?, contact_email = ?, is_active = ?
                WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$name, $address, $reference, $contactName, $contactPhone, $contactEmail, $isActive, $id]);

        echo json_encode(['status' => 'ok', 'message' => 'Ubicación actualizada.']);
        exit;
    }

    if ($method === 'DELETE') {
        $id = intval($_GET['id'] ?? $input['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'ID inválido.']);
            exit;
        }

        $stmt = $pdo->prepare("UPDATE locations SET deleted_at = NOW(), is_active = 0 WHERE id = ?");
        $stmt->execute([$id]);

        echo json_encode(['status' => 'ok', 'message' => 'Ubicación eliminada.']);
        exit;
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Error de base de datos: ' . $e->getMessage()]);
}