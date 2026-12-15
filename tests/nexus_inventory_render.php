<?php
declare(strict_types=1);

// CLI-only: render templates with temporary sessions and without loading a database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = realpath($argv[1] ?? dirname(__DIR__));
$page = $argv[2] ?? 'inventario';
$role = $argv[3] ?? 'admin';
$output = $argv[4] ?? '';
$pages = ['inventario', 'repuestos', 'etiquetas', 'kardex', 'compras', 'ubicaciones', 'productos_importar'];
if (!$root || !in_array($page, $pages, true) || !in_array($role, ['admin', 'tecnico_vendedor', 'worker'], true)) {
    fwrite(STDERR, "Invalid root, page or role.\n"); exit(1);
}
$directory = sys_get_temp_dir() . '/nexus-inventory-session-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
ini_set('session.save_path', $directory);
ini_set('session.use_cookies', '0');
ini_set('display_errors', '0');
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
session_start();
$_SESSION = ['user_id' => 1, 'user_name' => 'QA <inventario>', 'user_email' => '', 'user_role' => $role];
$_SERVER['REQUEST_URI'] = '/pages/' . $page . '.php';
$_SERVER['SCRIPT_NAME'] = $_SERVER['REQUEST_URI'];
$_SERVER['REQUEST_METHOD'] = 'GET';
$level = ob_get_level();
ob_start();
register_shutdown_function(static function () use ($directory, $output, $page, $role, $level): void {
    $html = '';
    while (ob_get_level() > $level) $html = ob_get_clean() . $html;
    $forbidden = ($role !== 'admin' && in_array($page, ['kardex', 'compras', 'productos_importar'], true)) || ($role === 'worker' && $page === 'repuestos');
    $report = ['page' => $page, 'role' => $role, 'forbidden' => $forbidden, 'html_bytes' => strlen($html), 'php_warnings' => 0];
    $failure = error_get_last();
    if ($failure && in_array($failure['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR], true)) $report['error'] = $failure['message'];
    if (!$forbidden) {
        preg_match_all('/\bid=["\']([^"\']+)["\']/', $html, $matches);
        $duplicates = array_keys(array_filter(array_count_values($matches[1]), static fn(int $count): bool => $count > 1));
        if ($duplicates) $report['error'] = 'Duplicate IDs: ' . implode(', ', $duplicates);
        if (!str_contains($html, '<html') || !str_contains($html, '<h1')) $report['error'] = 'Incomplete template';
        if (!str_contains($html, 'QA &lt;inventario&gt;')) $report['error'] = 'Session name not escaped';
    }
    if ($output !== '') file_put_contents($output, $html);
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
    foreach (glob($directory . '/*') ?: [] as $file) unlink($file);
    rmdir($directory);
    $report['status'] = isset($report['error']) ? 'FAIL' : 'PASS';
    fwrite(isset($report['error']) ? STDERR : STDOUT, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    if (isset($report['error'])) exit(1);
});
chdir($root . '/pages');
require $root . '/pages/' . $page . '.php';
