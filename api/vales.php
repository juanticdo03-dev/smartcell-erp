<?php
/**
 * api/vales.php — Consulta/validación de vales de descuento
 * Guardar en: api/vales.php
 *
 * GET api/vales.php?code=VALE10&subtotal=150.00
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAuth();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/vouchers.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        echo json_encode(["status" => "error", "message" => "Método no soportado."]);
        exit;
    }

    $code     = trim($_GET['code'] ?? '');
    $subtotal = filter_var($_GET['subtotal'] ?? null, FILTER_VALIDATE_FLOAT);

    if ($subtotal === false || $subtotal === null || $subtotal <= 0) {
        throw new RuntimeException("Agrega productos al carrito antes de aplicar un vale.");
    }

    $r = validarVale($pdo, $code, (float) $subtotal);

    echo json_encode([
        "status"   => "ok",
        "voucher"  => [
            "code"           => $r['voucher']['code'],
            "description"    => $r['voucher']['description'],
            "discount_type"  => $r['voucher']['discount_type'],
            "discount_value" => (float) $r['voucher']['discount_value']
        ],
        "discount" => $r['discount'],
        "total"    => round($subtotal - $r['discount'], 2)
    ]);
} catch (RuntimeException $e) {
    http_response_code(422);
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
} catch (Throwable $e) {
    error_log("Error en api/vales.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Error interno al validar el vale."]);
}
