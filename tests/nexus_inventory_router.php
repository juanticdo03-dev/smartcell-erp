<?php
/** Router exclusivo del servidor PHP de pruebas; nunca instalar en producción. */
declare(strict_types=1);

function nexusSandboxResponse(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['status' => 'error', 'message' => $message]);
    exit;
}

if (
    PHP_SAPI !== 'cli-server'
    || getenv('SMARTCELL_NEXUS_TEST_FIXTURE') !== 'isolated'
    || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    || !preg_match('/^(?:127\.0\.0\.1|localhost)(?::[0-9]{1,5})?$/Di', $_SERVER['HTTP_HOST'] ?? '')
    || (isset($_SERVER['SERVER_ADDR']) && !in_array($_SERVER['SERVER_ADDR'], ['127.0.0.1', '::1'], true))
) {
    nexusSandboxResponse(404, 'No disponible.');
}

$root = realpath(__DIR__ . '/..');
$configPath = getenv('SMARTCELL_NEXUS_TEST_CONFIG');
$configFile = is_string($configPath) && str_starts_with($configPath, '/') ? realpath($configPath) : false;
if (
    !$root || !$configFile || !is_file($configFile)
    || str_starts_with($configFile, $root . DIRECTORY_SEPARATOR)
    || (fileperms($configFile) & 0077) !== 0
    || filesize($configFile) > 65536
) {
    nexusSandboxResponse(503, 'La configuración privada del sandbox no es válida.');
}

try {
    $config = json_decode((string) file_get_contents($configFile), true, 32, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    nexusSandboxResponse(503, 'La configuración privada del sandbox no es válida.');
}
$env = is_array($config['env'] ?? null) ? $config['env'] : [];
$name = (string) getenv('DB_LOCAL_NAME');
$port = (string) getenv('DB_LOCAL_PORT');
if (
    getenv('SMARTCELL_NEXUS_TEST_FIXTURE') !== 'isolated'
    || getenv('DB_LOCAL_HOST') !== '127.0.0.1'
    || !preg_match('/^smartcell_test_nexus_e1_[a-zA-Z0-9_]+$/D', $name)
    || getenv('SMARTCELL_TEST_DB') !== $name
    || !preg_match('/^[0-9]+$/D', $port) || (int) $port <= 1024 || (int) $port > 65535
) {
    nexusSandboxResponse(503, 'El sandbox requiere una base ficticia aislada en localhost.');
}
foreach (['DB_LOCAL_HOST', 'DB_LOCAL_NAME', 'DB_LOCAL_PORT', 'DB_LOCAL_USER', 'DB_LOCAL_PASS',
          'SMARTCELL_TEST_DB', 'SMARTCELL_NEXUS_TEST_FIXTURE'] as $key) {
    if (!array_key_exists($key, $env) || getenv($key) === false || (string) $env[$key] !== getenv($key)) {
        nexusSandboxResponse(503, 'La identidad del sandbox no coincide con su configuración.');
    }
}
$token = $config['auth_token'] ?? null;
if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
    nexusSandboxResponse(503, 'El sandbox requiere un token aleatorio de 64 caracteres hexadecimales.');
}

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if (
    !str_starts_with($path, '/') || str_contains($path, "\0") || str_contains($path, '\\')
    || preg_match('~(?:^|/)\.~', $path)
    || preg_match('~^/(?:database|tests)(?:/|$)|^/api/(?:config|jobs)(?:/|$)~i', $path)
    || (preg_match('~(?:^|/)__nexus_test~i', $path) && $path !== '/__nexus_test_session')
) {
    nexusSandboxResponse(404, 'No disponible.');
}

if ($path === '/__nexus_test_session') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        nexusSandboxResponse(405, 'Método no permitido.');
    }
    $provided = $_SERVER['HTTP_X_NEXUS_TEST_TOKEN'] ?? '';
    if (!is_string($provided) || !hash_equals($token, $provided)) {
        nexusSandboxResponse(403, 'Autenticación de pruebas inválida.');
    }
    $role = $_GET['role'] ?? '';
    if (!is_string($role) || !in_array($role, ['admin', 'worker', 'tecnico_vendedor'], true)) {
        nexusSandboxResponse(422, 'Rol de pruebas inválido.');
    }
    $userId = $config['fixtures']['user_ids'][$role] ?? null;
    if (!is_int($userId) || $userId <= 0) {
        nexusSandboxResponse(503, 'Ejecuta el fixture y guarda sus identificadores en la configuración.');
    }
    require $root . '/api/config/db.php';
    try {
        if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $name) {
            nexusSandboxResponse(503, 'La identidad de la base de pruebas no coincide.');
        }
        $query = $pdo->prepare('SELECT id, name, email, role, is_admin, is_active FROM users WHERE id = ?');
        $query->execute([$userId]);
        $user = $query->fetch();
        if (
            !$user || $user['email'] !== 'nexus.' . $role . '@example.invalid'
            || $user['role'] !== $role || (int) $user['is_active'] !== 1
            || (bool) $user['is_admin'] !== ($role === 'admin')
        ) {
            nexusSandboxResponse(503, 'El usuario no pertenece a los fixtures autorizados.');
        }
        session_start([
            'use_strict_mode' => 1, 'cookie_httponly' => true,
            'cookie_samesite' => 'Strict', 'cookie_path' => '/',
        ]);
        session_regenerate_id(true);
        $_SESSION = [
            'user_id' => (int) $user['id'], 'user_role' => $role,
            'user_name' => $user['name'], 'user_email' => $user['email'],
            'csrf_token' => bin2hex(random_bytes(32)),
        ];
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['status' => 'ok', 'csrf_token' => $_SESSION['csrf_token']]);
        exit;
    } catch (Throwable $error) {
        nexusSandboxResponse(503, 'No se pudo crear la sesión ficticia de pruebas.');
    }
}

$target = realpath($root . ($path === '/' ? '/index.php' : $path));
if (!$target || !str_starts_with($target, $root . DIRECTORY_SEPARATOR) || !is_file($target)) {
    nexusSandboxResponse(404, 'No disponible.');
}
if (strtolower(pathinfo($target, PATHINFO_EXTENSION)) === 'php') {
    chdir(dirname($target));
    require $target;
    return true;
}
// Servir solamente recursos públicos, nunca archivos de configuración o código.
if (!in_array(strtolower(pathinfo($target, PATHINFO_EXTENSION)), [
    'css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'ico',
    'woff', 'woff2', 'ttf', 'eot', 'map', 'xlsx',
], true)) {
    nexusSandboxResponse(404, 'No disponible.');
}
return false;
