<?php
// api/producto_precios.php
// Historial de cambios de costo y precio de venta de un producto (feature/productos-editar-precio).
// Solo lectura y solo el administrador. El historial se registra al guardar en "Editar producto"
// (PUT en api/productos.php, con CSRF), dentro de la misma transacción que el cambio.

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAdmin();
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

$productId = filter_var($_GET['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($productId === false) {
    responder(422, ['status' => 'error', 'message' => 'Producto no válido.']);
}

try {
    // Más reciente primero
    $stmt = $pdo->prepare("
        SELECT h.old_cost, h.new_cost, h.old_sale, h.new_sale, h.created_at, u.name AS user_name
        FROM product_price_history h
        LEFT JOIN users u ON u.id = h.user_id
        WHERE h.product_id = ?
        ORDER BY h.id DESC
        LIMIT 50
    ");
    $stmt->execute([$productId]);
    responder(200, ['status' => 'ok', 'data' => $stmt->fetchAll()]);
} catch (Throwable $e) {
    error_log('producto_precios: ' . $e->getMessage());
    $mensaje = 'Error del servidor al cargar el historial de precios.';
    if ($e instanceof PDOException && ($e->errorInfo[1] ?? null) == 1146) {
        $mensaje = 'Falta ejecutar la migración 2026_11_20_product_price_history.sql.';
    } elseif ($e instanceof PDOException && in_array($e->errorInfo[1] ?? null, [2006, 2013], true)) {
        $mensaje = 'Se perdió la conexión con la base de datos. Revisa que MySQL siga encendido e inténtalo de nuevo.';
    }
    responder(500, ['status' => 'error', 'message' => $mensaje]);
}
