<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAdmin();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/../helpers/sunat_api.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$saleId = (int)($input['sale_id'] ?? $_POST['sale_id'] ?? 0);

if ($saleId <= 0) {
    echo json_encode(['ok' => false, 'error' => 'ID de venta inválido']);
    exit;
}

try {
    // 1. Obtener la venta y bloquear la fila para evitar doble clic
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("SELECT * FROM sales WHERE id = ? AND deleted_at IS NULL FOR UPDATE");
    $stmt->execute([$saleId]);
    $venta = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$venta) {
        $pdo->rollBack();
        echo json_encode(['ok' => false, 'error' => 'Venta no encontrada o anulada']);
        exit;
    }

    // 2. Candado: Nunca reenviar si ya fue aceptado o si es nota de venta interna
    if ($venta['sunat_status'] === 'aceptado') {
        $pdo->rollBack();
        echo json_encode(['ok' => false, 'error' => 'Este comprobante ya fue aceptado por SUNAT']);
        exit;
    }

    if (!in_array($venta['document_type'], ['boleta', 'factura'])) {
        $pdo->rollBack();
        echo json_encode(['ok' => false, 'error' => 'El documento no es un comprobante electrónico']);
        exit;
    }

    // 3. Obtener los detalles de los productos vendidos
    $stmtDet = $pdo->prepare("
        SELECT sd.*, p.name AS product_name 
        FROM sale_details sd 
        INNER JOIN products p ON sd.product_id = p.id 
        WHERE sd.sale_id = ?
    ");
    $stmtDet->execute([$saleId]);
    $items = $stmtDet->fetchAll(PDO::FETCH_ASSOC);

    $pdo->commit(); // Liberamos el bloqueo de BD antes de hacer la petición HTTP externa

    // 4. Armar payload exactamente igual que en ventas.php
    $itemsCpe = array_map(function (array $row): array {
        return [
            'codigo'        => $row['code'] ?? ($row['product_id'] ?? ''),
            'nombre'        => $row['product_name'] ?? ('Producto #' . ($row['product_id'] ?? '')),
            'cantidad'      => (int)   ($row['quantity']   ?? 1),
            'precio_con_igv'=> (float) ($row['unit_price'] ?? 0),
        ];
    }, $items);

    $payload = [
        'tipo'           => $venta['document_type'],
        'serie'          => $venta['serie'],
        'numero'         => (int)$venta['numero'],
        'cliente_doc'    => $venta['customer_doc'],
        'cliente_nombre' => $venta['customer_name'],
        'total'          => (float)$venta['total_amount'],
        'items'          => $itemsCpe
    ];

    // 5. Reenviar al proveedor PSE/OSE
    $respuesta = emitirComprobante($payload);

    // 6. Actualizar estado y descargar archivos si fue aceptado
    $nuevoEstado = $respuesta['estado'] ?? 'error';
    $pdfLocal    = $venta['pdf_sunat_url'];

    if ($respuesta['ok'] && $nuevoEstado === 'aceptado') {
        $rutas = guardarArchivosLocales($venta['serie'], (int)$venta['numero'], $respuesta);
        $pdfLocal = $rutas['pdf'] ?? ($respuesta['pdf_url'] ?? '');
    }

    $upd = $pdo->prepare("
        UPDATE sales 
        SET sunat_status = ?, hash_cpe = ?, pdf_sunat_url = ?, sunat_response = ?, updated_at = NOW() 
        WHERE id = ?
    ");
    $upd->execute([
        $nuevoEstado,
        $respuesta['hash'] ?? $venta['hash_cpe'],
        $pdfLocal,
        json_encode($respuesta['raw'] ?? $respuesta),
        $saleId
    ]);

    echo json_encode([
        'ok'      => $respuesta['ok'],
        'estado'  => $nuevoEstado,
        'pdf_url' => $pdfLocal,
        'mensaje' => $respuesta['ok'] ? 'Comprobante reenviado y procesado.' : ($respuesta['error'] ?? 'Error al reenviar')
    ]);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}