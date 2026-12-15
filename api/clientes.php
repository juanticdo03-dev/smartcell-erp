<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAdminForMethods(['PUT', 'DELETE']);
require_once 'config/db.php';

$method = $_SERVER['REQUEST_METHOD'];

/**
 * Determina si un registro corresponde al cliente genérico del sistema ("Público en General").
 */
function esClienteGenerico(array $cliente): bool
{
    $dni = trim((string) ($cliente['dni'] ?? ''));
    $nombreCompleto = mb_strtolower(
        trim(
            trim((string) ($cliente['first_name'] ?? '')) . ' ' .
            trim((string) ($cliente['last_name'] ?? ''))
        ),
        'UTF-8'
    );

    return $dni === '00000000' || $nombreCompleto === 'público en general' || $nombreCompleto === 'publico en general';
}

try {
    // 1. CONSULTAS GET (Listado o Consulta DNI)
    if ($method === 'GET') {
        // Compatibilidad con versiones anteriores:
        // toda consulta RENIEC se procesa desde el endpoint seguro.
        if (isset($_GET['action']) && $_GET['action'] === 'reniec') {
            require __DIR__ . '/reniec.php';
            exit;
        }
        // Historial de reparaciones de un cliente
        if (isset($_GET['action']) && $_GET['action'] === 'historial') {
            $clientId = intval($_GET['client_id'] ?? 0);

            if ($clientId <= 0) {
                http_response_code(400);
                echo json_encode([
                    "status" => "error",
                    "message" => "ID de cliente no válido."
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $stmt = $pdo->prepare("SELECT r.id, r.repair_code, r.device_type, r.device_description, r.status, r.total_amount, r.advance_amount, r.created_at
                                   FROM device_repairs r
                                   WHERE r.client_id = :client_id AND r.deleted_at IS NULL
                                   ORDER BY r.id DESC
                                   LIMIT 50");
            $stmt->execute([':client_id' => $clientId]);
            $historial = $stmt->fetchAll();

            echo json_encode([
                "status" => "ok",
                "data" => $historial
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Listar clientes activos por defecto
        $sql = "SELECT id, 
                       dni,
                       first_name,
                       last_name, 
                       TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) AS full_name, 
                       phone 
                FROM clients 
                WHERE deleted_at IS NULL 
                ORDER BY (dni = '00000000') DESC, id DESC LIMIT 100";
        $stmt = $pdo->query($sql);
        $clientes = $stmt->fetchAll();

        echo json_encode([
            "status" => "ok",
            "data" => $clientes
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 2. REGISTRAR CLIENTE (POST)
    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "JSON inválido."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // ============================================================
        // B. Validación flexible DNI (8) / RUC (11)
        // ============================================================
        $dni = trim((string) ($input['dni'] ?? ''));
        $docLen = strlen($dni);

        if (!in_array($docLen, [8, 11], true) || !ctype_digit($dni)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'El documento debe tener 8 dígitos (DNI) u 11 dígitos (RUC).'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $firstName = trim((string) ($input['first_name'] ?? ''));
        // Si es RUC (11 dígitos), se permite apellido vacío o se normaliza con un guión
        $lastName = ($docLen === 11)
            ? trim((string) ($input['last_name'] ?? '-'))
            : trim((string) ($input['last_name'] ?? ''));

        if ($dni === '00000000') {
            http_response_code(403);
            echo json_encode([
                'status' => 'error',
                'message' => 'El DNI 00000000 está reservado para el cliente genérico del sistema'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($firstName === '' || ($docLen === 8 && $lastName === '')) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => $docLen === 11
                    ? 'La Razón Social es obligatoria.'
                    : 'Nombres y Apellidos son obligatorios.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $phone = trim((string) ($input['phone'] ?? ''));
        if ($phone !== '' && (!ctype_digit($phone) || strlen($phone) !== 9)) {
            http_response_code(422);
            echo json_encode(["status" => "error", "message" => "El teléfono debe tener 9 dígitos numéricos."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Verificar duplicado por documento
        $stmtCheck = $pdo->prepare("SELECT id FROM clients WHERE dni = :dni AND deleted_at IS NULL LIMIT 1");
        $stmtCheck->execute([':dni' => $dni]);
        if ($stmtCheck->fetch()) {
            http_response_code(409);
            echo json_encode(["status" => "error", "message" => "Ya existe un cliente activo con el documento {$dni}."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $sql = "INSERT INTO clients (dni, first_name, last_name, phone, created_at, updated_at) 
                VALUES (:dni, :first_name, :last_name, :phone, NOW(), NOW())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':dni' => $dni,
            ':first_name' => $firstName,
            ':last_name' => ($lastName !== '') ? $lastName : null,
            ':phone' => ($phone !== '') ? $phone : null
        ]);

        echo json_encode(["status" => "ok", "message" => "Cliente registrado correctamente."], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 3. EDITAR CLIENTE (PUT)
    if ($method === 'PUT') {
        $input = json_decode(file_get_contents('php://input'), true);

        if (!is_array($input)) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "JSON inválido."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $id = intval($input['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(422);
            echo json_encode(["status" => "error", "message" => "ID de cliente no válido."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // ============================================================
        // A. PROTECCIÓN: Cliente genérico "Público en General" (DNI 00000000)
        // No puede ser modificado ni eliminado
        // ============================================================
        $stmtCheck = $pdo->prepare("SELECT id, dni, first_name, last_name FROM clients WHERE id = :id LIMIT 1");
        $stmtCheck->execute([':id' => $id]);
        $cli = $stmtCheck->fetch(PDO::FETCH_ASSOC);

        if ($cli && esClienteGenerico($cli)) {
            http_response_code(403);
            echo json_encode([
                'status' => 'error',
                'message' => 'No se puede modificar el cliente genérico del sistema'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // ============================================================
        // B. Validación flexible DNI (8) / RUC (11)
        // ============================================================
        $dni = trim((string) ($input['dni'] ?? ''));
        $docLen = strlen($dni);

        if (!in_array($docLen, [8, 11], true) || !ctype_digit($dni)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'El documento debe tener 8 dígitos (DNI) u 11 dígitos (RUC).'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $firstName = trim((string) ($input['first_name'] ?? ''));
        // Si es RUC (11 dígitos), se permite apellido vacío o se normaliza con un guión
        $lastName = ($docLen === 11)
            ? trim((string) ($input['last_name'] ?? '-'))
            : trim((string) ($input['last_name'] ?? ''));

        if ($dni === '00000000') {
            http_response_code(403);
            echo json_encode([
                'status' => 'error',
                'message' => 'El DNI 00000000 está reservado para el cliente genérico del sistema'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($firstName === '' || ($docLen === 8 && $lastName === '')) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => $docLen === 11
                    ? 'La Razón Social es obligatoria.'
                    : 'Nombres y Apellidos son obligatorios.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $phone = trim((string) ($input['phone'] ?? ''));
        if ($phone !== '' && (!ctype_digit($phone) || strlen($phone) !== 9)) {
            http_response_code(422);
            echo json_encode(["status" => "error", "message" => "El teléfono debe tener 9 dígitos numéricos."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Verificar si el cliente existe
        $stmCheck = $pdo->prepare("
            SELECT id
            FROM clients 
            WHERE id = :id AND deleted_at IS NULL
            LIMIT 1");
        $stmCheck->execute([':id' => $id]);
        if (!$stmCheck->fetch()) {
            http_response_code(404);
            echo json_encode(["status" => "error", "message" => "Cliente no encontrado."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Verificar si el documento ya está en uso por otro cliente
        $stmDniCheck = $pdo->prepare("
            SELECT id
            FROM clients 
            WHERE dni = :dni AND id != :id AND deleted_at IS NULL
            LIMIT 1");
        $stmDniCheck->execute([':dni' => $dni, ':id' => $id]);
        if ($stmDniCheck->fetch()) {
            http_response_code(409);
            echo json_encode(["status" => "error", "message" => "El documento {$dni} ya está en uso por otro cliente."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Actualizar cliente
        $sqlUpdate = "UPDATE clients
            SET dni = :dni, 
                first_name = :first_name, 
                last_name = :last_name, 
                phone = :phone, 
                updated_at = NOW() 
            WHERE id = :id
            AND deleted_at IS NULL";

        $stmt = $pdo->prepare($sqlUpdate);
        $stmt->execute([
            ':dni' => $dni,
            ':first_name' => $firstName,
            ':last_name' => ($lastName !== '') ? $lastName : null,
            ':phone' => ($phone !== '') ? $phone : null,
            ':id' => $id
        ]);

        echo json_encode(["status" => "ok", "message" => "Cliente actualizado con éxito."], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 4. ELIMINAR CLIENTE (DELETE)
    if ($method === 'DELETE') {
        $id = intval($_GET['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "ID no válido."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // ============================================================
        // A. PROTECCIÓN: Cliente genérico "Público en General" (DNI 00000000)
        // No puede ser modificado ni eliminado
        // ============================================================
        $stmtCheck = $pdo->prepare("SELECT id, dni, first_name, last_name FROM clients WHERE id = :id LIMIT 1");
        $stmtCheck->execute([':id' => $id]);
        $cli = $stmtCheck->fetch(PDO::FETCH_ASSOC);

        if ($cli && esClienteGenerico($cli)) {
            http_response_code(403);
            echo json_encode([
                'status' => 'error',
                'message' => 'No se puede eliminar el cliente genérico del sistema'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = $pdo->prepare("UPDATE clients SET deleted_at = NOW() WHERE id = :id");
        $stmt->execute([':id' => $id]);

        echo json_encode(["status" => "ok", "message" => "Cliente eliminado con éxito."], JSON_UNESCAPED_UNICODE);
        exit;
    }

} catch (PDOException $e) {
    error_log("Error en clientes: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Ocurrió un error interno en el servidor."], JSON_UNESCAPED_UNICODE);
}