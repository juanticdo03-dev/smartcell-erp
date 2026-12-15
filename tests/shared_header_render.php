<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function headerExpect(bool $value, string $message): void {
    if (!$value) throw new RuntimeException($message);
}
function headerJson(array $value, bool $error = false): void {
    fwrite($error ? STDERR : STDOUT, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
}
function headerClean(string $directory): void {
    if (session_status() === PHP_SESSION_ACTIVE) { $_SESSION = []; headerExpect(session_destroy(), 'No se pudo destruir la sesión temporal.'); }
    if ($directory !== '' && is_dir($directory)) headerExpect(rmdir($directory), 'No se pudo retirar la carpeta temporal.');
}
function headerNoDatabase(string $root, string $page): void {
    $files = ['api/config/auth_guard.php', 'includes/header.php', 'includes/footer.php'];
    if ($page !== 'header') $files[] = 'pages/' . $page . '.php';
    foreach ($files as $name) {
        $source = file_get_contents($root . '/' . $name);
        headerExpect($source !== false, 'No se pudo inspeccionar: ' . $name);
        preg_match_all('/<\?php\b(.*?)(?:\?>|\z)/s', $source, $blocks);
        foreach ($blocks[1] as $block) headerExpect(!preg_match('/\bnew\s+\\\\?PDO\b|\$pdo\b|\bmysqli_\w+|->\s*(?:query|prepare|exec)\s*\(|(?:require|include)(?:_once)?[^;\r\n]*[\'\"](?:[^\'\"]*\/)?db\.php[\'\"]/i', $block), 'Acceso PHP directo a BD detectado en: ' . $name);
    }
}
function headerCheckNavigation(string $html, string $role): array {
    headerExpect(preg_match('/<aside\b[^>]*>(.*?)<\/aside>/s', $html, $aside) === 1, 'No se renderizó el sidebar.');
    headerExpect(preg_match('/<nav\b[^>]*>(.*?)<\/nav>/s', $aside[1], $nav) === 1, 'No se renderizó la navegación.');
    preg_match_all('/\bhref=[\'\"]([^\'\"]+)[\'\"]/', $nav[1], $matches);
    $routes = array_map(static fn(string $href): string => basename((string) parse_url($href, PHP_URL_PATH)), $matches[1]);
    $counts = array_count_values($routes);
    foreach ($counts as $route => $count) headerExpect($count === 1, 'Enlace duplicado en navegación: ' . $route);
    foreach (['garantias.php', 'catalogo_equipos.php', 'ventas.php', 'clientes.php', 'inventario.php'] as $route) headerExpect(($counts[$route] ?? 0) === 1, 'Falta acceso común: ' . $route);
    foreach (['reparaciones.php', 'repuestos.php'] as $route) headerExpect(isset($counts[$route]) === ($role !== 'worker'), 'Guarda técnica incorrecta: ' . $route);
    foreach (['tecnicos.php', 'kardex.php', 'compras.php', 'ubicaciones.php', 'reportes.php', 'usuarios.php'] as $route) headerExpect(isset($counts[$route]) === ($role === 'admin'), 'Guarda administrativa incorrecta: ' . $route);
    return $routes;
}
function headerCheckNexusTheme(string $html, string $view): bool {
    $allowed = ['inventario', 'repuestos', 'etiquetas', 'kardex', 'compras', 'ubicaciones', 'productos_importar'];
    $expected = in_array($view, $allowed, true);
    headerExpect(preg_match('/<body\b([^>]*)>/i', $html, $body) === 1, 'No se renderizó body.');
    $classes = preg_match('/\bclass=[\'"]([^\'"]*)[\'"]/', $body[1], $match) ? preg_split('/\s+/', $match[1]) : [];
    headerExpect(in_array('nexus-module', $classes, true) === $expected, 'Tema E1 fuera de su whitelist: ' . $view);
    $module = preg_match('/\bdata-nx-module=[\'"]([^\'"]+)[\'"]/', $body[1], $match) ? $match[1] : null;
    headerExpect($module === ($expected ? $view : null), 'Marcador E1 incorrecto: ' . $view);
    preg_match_all('/<link\b[^>]*\bhref=[\'"][^\'"]*\/nexus-modules\.css(?:\?[^\'"]*)?[\'"]/i', $html, $css);
    preg_match_all('/<script\b[^>]*\bsrc=[\'"][^\'"]*\/nexus-modules\.js(?:\?[^\'"]*)?[\'"]/i', $html, $js);
    headerExpect(count($css[0]) === (int) $expected, 'Carga CSS E1 incorrecta o duplicada: ' . $view);
    headerExpect(count($js[0]) === (int) $expected, 'Carga JS E1 incorrecta o duplicada: ' . $view);
    $actualKeys = array_keys($GLOBALS['nexusModuleViews'] ?? []);
    $expectedKeys = array_map(static fn(string $page): string => $page . '.php', $allowed);
    sort($actualKeys); sort($expectedKeys);
    headerExpect($actualKeys === $expectedKeys, 'La whitelist del header debe contener exactamente las siete vistas E1.');
    return $expected;
}

$child = ($argv[1] ?? '') === '--child';
if (!$child) {
    try {
        $root = realpath($argv[1] ?? dirname(__DIR__));
        headerExpect($root !== false, 'Repositorio inexistente.');
        $output = $argv[2] ?? '/tmp/smartcell-shared-header-render';
        if (!is_dir($output)) headerExpect(mkdir($output, 0700, true), 'No se pudo crear la carpeta de evidencias.');
        $pages = ['header', 'catalogo_equipos', 'garantias', 'reparaciones', 'repuestos', 'ventas', 'clientes', 'inventario'];
        foreach ($pages as $page) headerNoDatabase($root, $page);
        $cases = array_map(static fn(string $page): array => ['page' => $page, 'view' => $page === 'header' ? 'garantias' : $page], $pages);
        foreach (['inventario', 'repuestos', 'etiquetas', 'kardex', 'compras', 'ubicaciones', 'productos_importar'] as $view) {
            $cases[] = ['page' => 'header', 'view' => $view];
        }
        $results = []; $failed = 0;
        foreach (['admin', 'tecnico_vendedor', 'worker'] as $role) foreach ($cases as $case) {
            ['page' => $page, 'view' => $view] = $case;
            $label = $page === 'header' ? 'header-' . $view : $page;
            $command = [PHP_BINARY, '-n', __FILE__, '--child', $root, $role, $page, $output . '/' . $label . '-' . $role . '.html', $view];
            $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
            headerExpect(is_resource($process), 'No se pudo crear un proceso de render.');
            fclose($pipes[0]); $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($process);
            $result = json_decode(trim($exit === 0 ? $stdout : $stderr), true);
            $results[] = is_array($result) ? $result + ['exit' => $exit] : ['role' => $role, 'page' => $page, 'exit' => $exit, 'error' => 'El hijo no produjo un reporte JSON válido.'];
            if ($exit !== 0) $failed++;
        }
        headerJson(['database_preflight' => 'PASS: sin acceso PHP directo a BD', 'renders' => count($results), 'failed' => $failed, 'results' => $results]);
        exit($failed === 0 ? 0 : 1);
    } catch (Throwable $error) { headerJson(['error' => $error->getMessage()], true); exit(1); }
}

$root = realpath($argv[2] ?? ''); $role = $argv[3] ?? ''; $page = $argv[4] ?? ''; $output = $argv[5] ?? '';
$view = $argv[6] ?? ($page === 'header' ? 'garantias' : $page);
$sessionDirectory = ''; $finished = false; $bufferLevel = ob_get_level();
ini_set('display_errors', '0'); error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$finish = static function (bool $exited) use (&$finished, &$sessionDirectory, $role, $page, $view, $output, $bufferLevel): void {
    if ($finished) return; $finished = true;
    $html = ''; while (ob_get_level() > $bufferLevel) $html = ob_get_clean() . $html;
    $forbidden = $role === 'worker' && in_array($page, ['reparaciones', 'repuestos'], true);
    try {
        $status = http_response_code() ?: 200;
        headerExpect($status === ($forbidden ? 403 : 200), 'Estado PHP inesperado: ' . $status);
        headerExpect($exited === $forbidden, 'Terminación anticipada inesperada.');
        $earlyDenial = $forbidden && $page === 'repuestos';
        if ($earlyDenial) {
            headerExpect(!preg_match('/<(?:html|head|body|aside|nav)\b/i', $html), 'Repuestos denegado no debe renderizar HTML ni sidebar.');
            $navigation = [];
            $theme = false;
        } else {
            $navigation = headerCheckNavigation($html, $role);
            $theme = headerCheckNexusTheme($html, $view);
        }
        if ($forbidden) headerExpect(str_contains($html, 'No tienes permisos'), 'Falta la denegación de acceso existente.');
        else headerExpect(str_contains(strtolower($html), '<html'), 'No se produjo HTML.');
        headerExpect(file_put_contents($output, $html) !== false, 'No se pudo guardar el HTML de evidencia.');
        headerClean($sessionDirectory);
        headerJson(['role' => $role, 'page' => $page, 'view' => $view, 'status' => $status, 'nexus_theme' => $theme, 'early_denial_without_html' => $earlyDenial, 'html_bytes' => strlen($html), 'output' => $output, 'navigation' => $navigation, 'php_warnings' => 0, 'session_destroyed' => true, 'assertions' => 'PASS']);
    } catch (Throwable $error) {
        headerClean($sessionDirectory);
        headerJson(['role' => $role, 'page' => $page, 'error' => $error->getMessage(), 'file' => $error->getFile(), 'line' => $error->getLine()], true); exit(1);
    }
};
register_shutdown_function(static function () use (&$finished, &$sessionDirectory, $finish): void { if (!$finished) $finish(true); });
try {
    headerExpect($root !== false && in_array($role, ['admin', 'tecnico_vendedor', 'worker'], true), 'Argumentos del hijo inválidos.');
    headerExpect(in_array($page, ['header', 'catalogo_equipos', 'garantias', 'reparaciones', 'repuestos', 'ventas', 'clientes', 'inventario'], true), 'Página no permitida.');
    headerExpect(in_array($view, ['catalogo_equipos', 'garantias', 'reparaciones', 'repuestos', 'ventas', 'clientes', 'inventario', 'etiquetas', 'kardex', 'compras', 'ubicaciones', 'productos_importar'], true), 'Vista no permitida.');
    headerNoDatabase($root, $page);
    $temporaryRoot = getenv('NEXUS_TEST_TMPDIR') ?: (is_dir('/dev/shm') && is_writable('/dev/shm') ? '/dev/shm' : sys_get_temp_dir());
    $sessionDirectory = rtrim($temporaryRoot, '/') . '/smartcell-header-session-' . bin2hex(random_bytes(8));
    headerExpect(mkdir($sessionDirectory, 0700), 'No se pudo crear la sesión temporal.');
    ini_set('session.save_path', $sessionDirectory); ini_set('session.use_cookies', '0'); session_start();
    $_SESSION = ['user_id' => 1, 'user_name' => getenv('NEXUS_TEST_USER_NAME') ?: 'Prueba de interfaz', 'user_email' => '', 'user_role' => $role];
    $_SERVER['REQUEST_URI'] = '/pages/' . $view . '.php';
    $_SERVER['REQUEST_METHOD'] = 'GET'; http_response_code(200); chdir($root . '/pages');
    ob_start(); require $root . ($page === 'header' ? '/includes/header.php' : '/pages/' . $page . '.php');
    $finish(false);
} catch (Throwable $error) {
    $finished = true; while (ob_get_level() > $bufferLevel) ob_end_clean(); headerClean($sessionDirectory);
    headerJson(['role' => $role, 'page' => $page, 'error' => $error->getMessage(), 'file' => $error->getFile(), 'line' => $error->getLine()], true); exit(1);
}
