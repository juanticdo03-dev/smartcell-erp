<?php
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config/db.php';

$action = $_GET['action'] ?? 'login';

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
    echo json_encode(["status" => "ok", "message" => "Sesión cerrada correctamente."]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);

    if (!is_array($input)) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Solicitud inválida o JSON malformado."]);
        exit;
    }

    $email    = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';

    if (empty($email) || empty($password)) {
        http_response_code(422);
        echo json_encode(["status" => "error", "message" => "Ingrese correo y contraseña."]);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            http_response_code(401);
            echo json_encode(["status" => "error", "message" => "Credenciales incorrectas."]);
            exit;
        }

        // Validación de usuario activo
        $estaActivo = true;
        if (isset($user['status'])) {
            $st = strtolower((string)$user['status']);
            $estaActivo = ($st === 'activo' || $st === 'active' || $st === '1');
        } elseif (isset($user['is_active'])) {
            $estaActivo = (intval($user['is_active']) === 1);
        }

        if (!$estaActivo) {
            http_response_code(403);
            echo json_encode(["status" => "error", "message" => "Usuario suspendido o inactivo."]);
            exit;
        }

            // Normalización canónica de roles
            $roleStr = strtolower(trim((string)($user['role'] ?? '')));
            $isAdminFlag = (int)($user['is_admin'] ?? 0) === 1;

            if ($isAdminFlag || in_array($roleStr, ['admin', 'administrador'], true)) {
            $rolFinal = 'admin';
            } elseif (in_array($roleStr, ['tecnico_vendedor', 'tecnico-vendedor'], true)) {
             $rolFinal = 'tecnico_vendedor';
            } else {
            $rolFinal = 'worker';
    }   

        session_regenerate_id(true);

        $_SESSION['user_id']    = $user['id'];
        $_SESSION['user_name']  = $user['name'] ?? 'Usuario';
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_role']  = $rolFinal;

        echo json_encode([
            "status"  => "ok",
            "message" => "Autenticación exitosa.",
            "user"    => [
                "id"    => $user['id'],
                "name"  => $_SESSION['user_name'],
                "email" => $user['email'],
                "role"  => $_SESSION['user_role']
            ]
        ]);
        exit;
    } catch (PDOException $e) {
        error_log("Error en auth: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Ocurrió un error interno en el servidor."]);
        exit;
    }
}

// Si la petición no coincide con ninguna acción válida o método soportado
http_response_code(405);
echo json_encode([
    "status"  => "error",
    "message" => "Método o acción no permitida."
], JSON_UNESCAPED_UNICODE);
exit;