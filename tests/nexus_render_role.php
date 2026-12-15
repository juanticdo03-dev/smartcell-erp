<?php
declare(strict_types=1);

// Debe responder antes de configurar o iniciar sesiones cuando se solicita por HTTP.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function nexusRenderExpect(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function nexusRenderCleanup(string $directory): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        nexusRenderExpect(session_destroy(), 'No se pudo destruir la sesión temporal.');
    }
    if ($directory !== '' && is_dir($directory)) {
        nexusRenderExpect(rmdir($directory), 'No se pudo retirar la carpeta de sesión temporal.');
    }
}

function nexusRenderJson(array $result, bool $failure = false): void
{
    fwrite($failure ? STDERR : STDOUT, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
}

$role = $argv[2] ?? 'admin';
$anonymous = $role === 'anon';
$sessionDirectory = '';
$completed = false;
$initialBufferLevel = ob_get_level();
ini_set('display_errors', '0');
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// index.php termina con exit al redirigir al visitante anónimo.
register_shutdown_function(static function () use (&$completed, &$sessionDirectory, $anonymous, $role, $initialBufferLevel): void {
    if ($completed) return;
    $completed = true;
    $html = '';
    while (ob_get_level() > $initialBufferLevel) $html = ob_get_clean() . $html;
    try {
        nexusRenderExpect($anonymous, 'La plantilla terminó antes de completar el render autenticado.');
        nexusRenderExpect(trim($html) === '', 'El visitante anónimo recibió HTML.');
        nexusRenderCleanup($sessionDirectory);
        nexusRenderJson(['role' => $role, 'html_bytes' => 0, 'php_warnings' => 0, 'expected_redirect' => 'login.php', 'http_redirect_verified' => false, 'note' => 'CLI verifica salida vacía y exit; el estado HTTP/Location debe comprobarse por HTTP.']);
    } catch (Throwable $error) {
        if ($sessionDirectory !== '' && is_dir($sessionDirectory)) nexusRenderCleanup($sessionDirectory);
        nexusRenderJson(['role' => $role, 'error' => $error->getMessage()], true);
        exit(1);
    }
});

try {
    $root = realpath($argv[1] ?? dirname(__DIR__));
    nexusRenderExpect($root !== false && is_file($root . '/index.php'), 'La ruta del repositorio no contiene index.php.');
    nexusRenderExpect(in_array($role, ['admin', 'tecnico_vendedor', 'worker', 'anon'], true), 'Rol permitido: admin, tecnico_vendedor, worker o anon.');
    $output = $argv[3] ?? '';
    $temporaryRoot = getenv('NEXUS_TEST_TMPDIR') ?: (is_dir('/dev/shm') && is_writable('/dev/shm') ? '/dev/shm' : sys_get_temp_dir());
    nexusRenderExpect(is_dir($temporaryRoot) && is_writable($temporaryRoot), 'NEXUS_TEST_TMPDIR debe ser un directorio temporal escribible.');
    $sessionDirectory = rtrim($temporaryRoot, DIRECTORY_SEPARATOR) . '/smartcell-nexus-session-' . bin2hex(random_bytes(8));
    nexusRenderExpect(mkdir($sessionDirectory, 0700), 'No se pudo crear la carpeta temporal de sesión.');
    ini_set('session.save_path', $sessionDirectory);
    ini_set('session.use_cookies', '0');
    ini_set('session.use_strict_mode', '1');
    session_start();
    $userName = getenv('NEXUS_TEST_USER_NAME') ?: 'Prueba de interfaz';
    $_SESSION = $anonymous ? [] : ['user_id' => 1, 'user_name' => $userName, 'user_email' => '', 'user_role' => $role];
    $_SERVER['REQUEST_URI'] = '/index.php';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    chdir($root);
    ob_start();
    require $root . '/index.php';
    $html = ob_get_clean();
    nexusRenderExpect(!$anonymous, 'La plantilla anónima no terminó al redirigir.');
    nexusRenderExpect(str_contains(strtolower($html), '<html'), 'La plantilla no produjo HTML completo.');
    nexusRenderExpect(str_contains($html, htmlspecialchars($userName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')), 'El nombre de la sesión sintética no se renderizó escapado.');

    preg_match_all('/\bid=["\']([^"\']+)["\']/', $html, $ids);
    preg_match_all('/\bhref=["\'](pages\/[^"\'#?]+\.php)["\']/', $html, $links);
    preg_match_all('/<script\b[^>]*\bsrc=["\']([^"\']+)["\']/i', $html, $scripts);
    $navigation = array_values(array_unique($links[1]));
    $admin = $role === 'admin';
    $canRepair = in_array($role, ['admin', 'tecnico_vendedor'], true);
    $financialIds = ['finIngresosReparaciones', 'finGananciaReparaciones', 'finIngresosVentas', 'finGananciaVentas', 'cifraDestacadaValor', 'kpiVentasMonto', 'kpiVentasHoy'];
    foreach ($financialIds as $id) nexusRenderExpect(in_array($id, $ids[1], true) === $admin, 'Visibilidad PHP financiera incorrecta: ' . $id);
    $financeScript = count(array_filter($scripts[1], static fn(string $src): bool => str_starts_with($src, 'assets/js/dashboard-finance.js'))) > 0;
    $chartScript = count(array_filter($scripts[1], static fn(string $src): bool => str_contains($src, 'cdn.jsdelivr.net/npm/chart.js'))) > 0;
    nexusRenderExpect($financeScript === $admin, 'dashboard-finance.js debe servirse solo al administrador.');
    nexusRenderExpect($chartScript === $admin, 'Chart.js debe servirse solo al administrador.');
    foreach (['pages/garantias.php', 'pages/catalogo_equipos.php'] as $route) nexusRenderExpect(in_array($route, $navigation, true), 'Falta acceso común: ' . $route);
    foreach (['pages/reparaciones.php', 'pages/repuestos.php'] as $route) nexusRenderExpect(in_array($route, $navigation, true) === $canRepair, 'Acceso técnico incorrecto: ' . $route);
    foreach (['pages/tecnicos.php', 'pages/kardex.php', 'pages/compras.php', 'pages/ubicaciones.php', 'pages/reportes.php', 'pages/usuarios.php'] as $route) nexusRenderExpect(in_array($route, $navigation, true) === $admin, 'Acceso administrativo incorrecto: ' . $route);
    $expectedLabel = ['admin' => 'Administrador', 'tecnico_vendedor' => 'Técnico / vendedor', 'worker' => 'Trabajador'][$role];
    foreach (['sidebarUserRole', 'nexusUserRole'] as $id) {
        nexusRenderExpect(preg_match('/<[^>]*\bid=["\']' . preg_quote($id, '/') . '["\'][^>]*>(.*?)<\/[^>]+>/s', $html, $label) === 1, 'Falta etiqueta de rol: ' . $id);
        nexusRenderExpect(str_contains(html_entity_decode(strip_tags($label[1]), ENT_QUOTES, 'UTF-8'), $expectedLabel), 'Etiqueta de rol incorrecta: ' . $id);
    }
    if ($output !== '') nexusRenderExpect(file_put_contents($output, $html) !== false, 'No se pudo guardar el HTML temporal solicitado.');
    nexusRenderCleanup($sessionDirectory);
    $completed = true;
    nexusRenderJson(['role' => $role, 'role_label' => $expectedLabel, 'html_bytes' => strlen($html), 'output' => $output === '' ? null : $output, 'finance_ids' => array_values(array_intersect($financialIds, $ids[1])), 'finance_script' => $financeScript, 'chart_script' => $chartScript, 'navigation' => $navigation, 'php_warnings' => 0, 'session_destroyed' => true, 'assertions' => 'PASS']);
} catch (Throwable $error) {
    $completed = true;
    while (ob_get_level() > $initialBufferLevel) ob_end_clean();
    nexusRenderCleanup($sessionDirectory);
    nexusRenderJson(['role' => $role, 'error' => $error->getMessage(), 'file' => $error->getFile(), 'line' => $error->getLine()], true);
    exit(1);
}
