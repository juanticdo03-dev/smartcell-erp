<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAuth();
requireAdminForMethods(['POST', 'PUT', 'DELETE']);
require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/config/db.php';

$method = $_SERVER['REQUEST_METHOD'];

// Validación CSRF para escrituras (POST, PUT, DELETE)
if (in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
    validateCSRFToken();
}

try {
    // 1. LISTAR TÉCNICOS (GET)
    if ($method === 'GET') {

        if (currentUserIsTechnicianSeller()) {
            $sql = "SELECT id, name, dni, specialty, phone, status
                    FROM technicians
                    WHERE deleted_at IS NULL
                      AND status = 'activo'
                    ORDER BY id DESC LIMIT 100";
        } else {
            $sql = "SELECT id, name, dni, specialty, phone, status
                    FROM technicians
                    WHERE deleted_at IS NULL
                    ORDER BY id DESC LIMIT 100";
        }

        $stmt = $pdo->query($sql);
        $tecnicos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            "status" => "ok",
            "data" => $tecnicos
        ]);
        exit;
    }

    // 2. REGISTRAR TÉCNICO (POST)
    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);

        $name      = trim($input['name'] ?? '');
        $dni       = trim($input['dni'] ?? '');
        $specialty = trim($input['specialty'] ?? '');
        $phone     = trim($input['phone'] ?? '');

        if (empty($name) || empty($specialty)) {
            http_response_code(422);
            echo json_encode(["status" => "error", "message" => "Nombre y Especialidad son obligatorios."]);
            exit;
        }

        $sql = "INSERT INTO technicians (name, dni, specialty, phone, status, created_at, updated_at) 
                VALUES (:name, :dni, :specialty, :phone, 'activo', NOW(), NOW())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':name'      => $name,
            ':dni'       => !empty($dni) ? $dni : null,
            ':specialty' => $specialty,
            ':phone'     => !empty($phone) ? $phone : null
        ]);

        echo json_encode(["status" => "ok", "message" => "Técnico registrado correctamente."]);
        exit;
    }

// 3. ACTUALIZAR ESTADO DEL TÉCNICO (PUT)
    if ($method === 'PUT') {
        $input = json_decode(file_get_contents('php://input'), true);

        $id = intval($input['id'] ?? 0);
        $status = trim($input['status'] ?? '');

        if ($id <= 0 || !in_array($status, ['activo', 'inactivo'], true)) {
            http_response_code(422);
            echo json_encode([
                "status" => "error",
                "message" => "ID o estado no válido."
            ]);
            exit;
        }

        $stmt = $pdo->prepare("
            UPDATE technicians
            SET status = :status, updated_at = NOW()
            WHERE id = :id
              AND deleted_at IS NULL
        ");

        $stmt->execute([
            ':status' => $status,
            ':id' => $id
        ]);

        if ($stmt->rowCount() === 0) {
            http_response_code(404);
            echo json_encode([
                "status" => "error",
                "message" => "Técnico no encontrado o sin cambios."
            ]);
            exit;
        }

        echo json_encode([
            "status" => "ok",
            "message" => "Estado del técnico actualizado correctamente."
        ]);
        exit;
    }

    // 4. ELIMINAR (SOFT DELETE) (DELETE)
    if ($method === 'DELETE') {
        $id = intval($_GET['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "ID no válido."]);
            exit;
        }

        $stmt = $pdo->prepare("UPDATE technicians SET deleted_at = NOW() WHERE id = :id");
        $stmt->execute([':id' => $id]);

        echo json_encode(["status" => "ok", "message" => "Técnico eliminado."]);
        exit;
    }

} catch (PDOException $e) {
    error_log("Error en tecnicos: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Ocurrió un error interno en el servidor."]);
}