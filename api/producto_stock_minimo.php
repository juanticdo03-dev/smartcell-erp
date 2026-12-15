<?php
// api/producto_stock_minimo.php
// Stock mínimo por producto (feature/control-stock-minimo). Usa la columna products.min_stock,
// creada en database/migrations/2026_11_17_repuestos_stock.sql: no necesita migración nueva.
// Solo lectura: GET devuelve los mínimos de todos los productos { id: min_stock|null } (cualquier usuario con sesión).
// El mínimo se cambia desde "Editar producto" (PUT en api/productos.php, solo administrador y con CSRF).

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAuth();
require_once __DIR__ . '/config/db.php';

function responder(int $codigo, array $datos): void
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    responder(405, ['status' => 'error', 'message' => 'Método no permitido.']);
}

try {
    $stmt = $pdo->prepare("SELECT id, min_stock FROM products WHERE deleted_at IS NULL");
    $stmt->execute();
    $minimos = [];
    foreach ($stmt->fetchAll() as $fila) {
        $minimos[(int) $fila['id']] = $fila['min_stock'] === null ? null : (int) $fila['min_stock'];
    }
    responder(200, ['status' => 'ok', 'data' => $minimos]);
} catch (Throwable $e) {
    error_log('producto_stock_minimo: ' . $e->getMessage());
    responder(500, ['status' => 'error', 'message' => 'No se pudo cargar el stock mínimo.']);
}
