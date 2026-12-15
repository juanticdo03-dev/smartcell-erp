<?php
// Limpiar cualquier buffer previo para asegurar JSON puro
if (ob_get_length()) ob_clean();

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAdmin();
require_once __DIR__ . '/../helpers/security.php';

// Ruta absoluta a db.php para evitar fallos de inclusión
$dbFile = __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'db.php';
if (!file_exists($dbFile)) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "No se encuentra el archivo de configuracion db.php"]);
    exit;
}
require_once $dbFile;

$method = $_SERVER['REQUEST_METHOD'];

if (in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
    validateCSRFToken();
}

try {
    // 1. LISTAR USUARIOS (GET)
    if ($method === 'GET') {
        $stmt = $pdo->query("SELECT * FROM users ORDER BY id DESC");
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $data = [];
        foreach ($users as $u) {
            $id    = $u['id'] ?? 0;
            $name  = $u['name'] ?? 'Usuario';
            $email = $u['email'] ?? '';

            // Rol adaptable
            $role = 'worker';
            if (!empty($u['is_admin'])) {
                $role = 'admin';
            } elseif (isset($u['role'])) {
                $r = strtolower(trim((string)$u['role']));

                if (in_array($r, ['admin', 'administrador'], true)) {
                    $role = 'admin';
                } elseif (in_array($r, ['tecnico_vendedor', 'tecnico-vendedor'], true)) {
                    $role = 'tecnico_vendedor';
                } else {
                    $role = 'worker';
                }
            }

            // Estado adaptable
            $status = 'activo';
            if (isset($u['status'])) {
                $st = strtolower((string)$u['status']);
                $status = in_array($st, ['activo', 'active', '1']) ? 'activo' : 'inactivo';
            } elseif (isset($u['is_active'])) {
                $status = intval($u['is_active']) === 1 ? 'activo' : 'inactivo';
            }

            $data[] = [
                'id'         => $id,
                'name'       => $name,
                'email'      => $email,
                'role'       => $role,
                'status'     => $status,
                'created_at' => $u['created_at'] ?? null
            ];
        }

        echo json_encode(["status" => "ok", "data" => $data]);
        exit;
    }

    // 2. POST -> enrutador de acciones (crear, cambiar_estado, cambiar_rol, cambiar_clave, eliminar)
    if ($method === 'POST') {
        $raw = file_get_contents('php://input');
        $input = json_decode($raw, true);

        if (!is_array($input)) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "Cuerpo de solicitud inválido."]);
            exit;
        }

        $action        = $input['action'] ?? '';
        $currentUserId = intval($_SESSION['user_id'] ?? 0);
        $cols          = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);

        // ============ ACCIÓN: CAMBIAR ESTADO ============
        if ($action === 'cambiar_estado') {
            $id = intval($input['id'] ?? 0);
            if ($id <= 0) {
                http_response_code(400);
                echo json_encode(["status" => "error", "message" => "ID inválido."]);
                exit;
            }

            if ($id === $currentUserId) {
                http_response_code(403);
                echo json_encode(["status" => "error", "message" => "No puedes desactivar tu propia cuenta de usuario."], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $nuevo = (($input['status'] ?? '') === 'activo') ? 'activo' : 'inactivo';
            if (in_array('status', $cols)) {
                $pdo->prepare("UPDATE users SET status = ? WHERE id = ?")->execute([$nuevo, $id]);
            } elseif (in_array('is_active', $cols)) {
                $pdo->prepare("UPDATE users SET is_active = ? WHERE id = ?")->execute([$nuevo === 'activo' ? 1 : 0, $id]);
            }
            echo json_encode(["status" => "ok", "message" => "Estado actualizado."]);
            exit;
        }

        // ============ ACCIÓN: CAMBIAR ROL ============
        if ($action === 'cambiar_rol') {
            $id = intval($input['id'] ?? 0);
            if ($id <= 0) {
                http_response_code(400);
                echo json_encode(["status" => "error", "message" => "ID inválido."]);
                exit;
            }

            $nuevoRol = strtolower(trim((string)($input['role'] ?? '')));
            if (!in_array($nuevoRol, ['admin', 'user', 'tecnico_vendedor'], true)) {
                http_response_code(422);
                echo json_encode([
                    "status" => "error",
                    "message" => "El rol seleccionado no es válido"
                ]);
                exit;
            }

            if ($id === $currentUserId) {
                http_response_code(403);
                echo json_encode([
                    "status" => "error",
                    "message" => "No puedes cambiar tu propio rol."
                ]);
                exit;
            }

            // Comprobar que el usuario exista
            $stmtUsuario = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
            $stmtUsuario->execute([$id]);
            $usuarioObjetivo = $stmtUsuario->fetch(PDO::FETCH_ASSOC);

            if (!$usuarioObjetivo) {
                http_response_code(404);
                echo json_encode([
                    "status" => "error",
                    "message" => "El usuario no existe."
                ]);
                exit;
            }

            // Proteger al último administrador activo
            $esAdminActual = (
                (!empty($usuarioObjetivo['is_admin'])) ||
                (isset($usuarioObjetivo['role']) && strtolower(trim((string)$usuarioObjetivo['role'])) === 'admin')
            );

            $estaActivo = false;
            if (isset($usuarioObjetivo['is_active'])) {
                $estaActivo = intval($usuarioObjetivo['is_active']) === 1;
            } elseif (isset($usuarioObjetivo['status'])) {
                $st = strtolower((string)$usuarioObjetivo['status']);
                $estaActivo = in_array($st, ['activo', 'active', '1'], true);
            }

            if ($esAdminActual && $estaActivo && $nuevoRol !== 'admin') {
                $sqlAdmins = in_array('is_active', $cols)
                    ? "SELECT COUNT(*) FROM users WHERE is_active = 1 AND (is_admin = 1 OR role = 'admin')"
                    : "SELECT COUNT(*) FROM users WHERE status IN ('activo','active','1') AND (is_admin = 1 OR role = 'admin')";

                if ((int)$pdo->query($sqlAdmins)->fetchColumn() <= 1) {
                    http_response_code(409);
                    echo json_encode([
                        "status" => "error",
                        "message" => "No puedes quitar el rol al último administrador activo."
                    ]);
                    exit;
                }
            }

            $fields = [];
            $params = [];
            if (in_array('role', $cols)) {
                $fields[] = 'role = ?';
                $params[] = $nuevoRol;
            }
            if (in_array('is_admin', $cols)) {
                $fields[] = 'is_admin = ?';
                $params[] = ($nuevoRol === 'admin') ? 1 : 0;
            }
            if (empty($fields)) {
                http_response_code(500);
                echo json_encode(["status" => "error", "message" => "La tabla de usuarios no tiene columnas de rol."]);
                exit;
            }
            $params[] = $id;
            $pdo->prepare("UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?")->execute($params);

            echo json_encode(["status" => "ok", "message" => "Rol actualizado."]);
            exit;
        }

        // ============ ACCIÓN: CAMBIAR CONTRASEÑA ============
        if ($action === 'cambiar_clave') {
            $id = intval($input['id'] ?? 0);
            if ($id <= 0) {
                http_response_code(400);
                echo json_encode(["status" => "error", "message" => "ID inválido."]);
                exit;
            }

            $password = $input['password'] ?? '';
            if (strlen($password) < 8) {
                http_response_code(422);
                echo json_encode(["status" => "error", "message" => "La contraseña debe tener al menos 8 caracteres."]);
                exit;
            }

            $hash = password_hash($password, PASSWORD_BCRYPT);
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hash, $id]);

            echo json_encode(["status" => "ok", "message" => "Contraseña actualizada correctamente."]);
            exit;
        }

        // ============ ACCIÓN: ELIMINAR ============
        if ($action === 'eliminar') {
            $id = intval($input['id'] ?? 0);
            if ($id <= 0) {
                http_response_code(400);
                echo json_encode(["status" => "error", "message" => "ID inválido."], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if ($id === $currentUserId) {
                http_response_code(403);
                echo json_encode(["status" => "error", "message" => "No puedes eliminar tu propia cuenta de usuario."], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (in_array('deleted_at', $cols)) {
                $pdo->prepare("UPDATE users SET deleted_at = NOW() WHERE id = ?")->execute([$id]);
            } else {
                $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
            }
            echo json_encode(["status" => "ok", "message" => "Usuario eliminado."]);
            exit;
        }

        // Si llega una acción desconocida, se rechaza
        if ($action !== '') {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "Acción no reconocida."]);
            exit;
        }

        // ============ SIN ACTION: CREAR USUARIO ============
        $name     = trim($input['name'] ?? '');
        $email    = trim($input['email'] ?? '');
        $password = $input['password'] ?? '';
        $role     = strtolower(trim((string)($input['role'] ?? 'user')));
        $isAdmin  = ($role === 'admin');
        $isActive = !empty($input['is_active']);

        if ($name === '' || $email === '') {
            http_response_code(422);
            echo json_encode([
                "status" => "error",
                "message" => "El nombre y el correo son obligatorios."
            ]);
            exit;
        }

        if (strlen($password) < 8) {
            http_response_code(422);
            echo json_encode([
                "status" => "error",
                "message" => "La contraseña debe tener al menos 8 caracteres."
            ]);
            exit;
        }

        if (!in_array($role, ['admin', 'user', 'tecnico_vendedor'], true)) {
            http_response_code(422);
            echo json_encode([
                "status" => "error",
                "message" => "Rol inválido. Debe ser 'admin', 'user' o 'tecnico_vendedor'."
            ]);
            exit;
        }

        // Validar correo duplicado
        $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
        $stmtCheck->execute([$email]);
        if ($stmtCheck->fetchColumn() > 0) {
            http_response_code(409);
            echo json_encode(["status" => "error", "message" => "El correo ya está registrado."]);
            exit;
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);

        $fields = ['name', 'email', 'password'];
        $vals   = [$name, $email, $hash];

        if (in_array('role', $cols)) {
            $fields[] = 'role';
            $vals[] = $role;
        }
        if (in_array('is_admin', $cols)) {
            $fields[] = 'is_admin';
            $vals[] = $isAdmin ? 1 : 0;
        }
        if (in_array('status', $cols)) {
            $fields[] = 'status';
            $vals[] = $isActive ? 'activo' : 'inactivo';
        }
        if (in_array('is_active', $cols)) {
            $fields[] = 'is_active';
            $vals[] = $isActive ? 1 : 0;
        }

        $sql = "INSERT INTO users (" . implode(', ', $fields) . ") VALUES (" . implode(', ', array_fill(0, count($fields), '?')) . ")";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($vals);

        echo json_encode(["status" => "ok", "message" => "Usuario creado exitosamente."]);
        exit;
    }

    // Métodos distintos de GET/POST no están soportados
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Método no permitido."]);
    exit;

} catch (PDOException $e) {
    error_log("Error en usuarios: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Ocurrió un error interno en el servidor."]);
    exit;
}