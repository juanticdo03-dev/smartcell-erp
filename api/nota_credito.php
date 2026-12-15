<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAuth();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/../helpers/sunat_api.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$saleId       = (int)($input['sale_id'] ?? 0);
$codigoMotivo = trim($input['codigo_motivo'] ?? '01'); // Catálogo 09 SUNAT: 01=Anulación, 06=Devolución total, 07=Devolución por ítem
$sustento     = trim($input['sustento'] ?? 'Anulación de la operación');

// Catálogo N° 09 de SUNAT (Motivos válidos)
$motivosPermitidos = ['01', '02', '03', '04', '05', '06', '07'];
if (!in_array($codigoMotivo, $motivosPermitidos, true)) {
    echo json_encode(['ok' => false, 'error' => 'Código de motivo SUNAT inválido (Catálogo 09)']);
    exit;
}

if ($saleId <= 0) {
    echo json_encode(['ok' => false, 'error' => 'ID de venta de referencia inválido']);
    exit;
}

try {
    // 1. Verificar que el comprobante original exista y esté ACEPTADO por SUNAT
    $stmt = $pdo->prepare("SELECT * FROM sales WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$saleId]);
    $ventaOriginal = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$ventaOriginal) {
        echo json_encode(['ok' => false, 'error' => 'Comprobante original no encontrado']);
        exit;
    }

    if (!in_array($ventaOriginal['document_type'], ['boleta', 'factura'])) {
        echo json_encode(['ok' => false, 'error' => 'Solo se emiten Notas de Crédito para Boletas o Facturas electrónicas']);
        exit;
    }

    if ($ventaOriginal['sunat_status'] !== 'aceptado') {
        echo json_encode(['ok' => false, 'error' => 'El comprobante original aún no está aceptado por SUNAT']);
        exit;
    }

    // 2. Determinar serie de la Nota de Crédito según el documento afectado
    // Regla SUNAT: Si afecta Factura (F...) empieza con FC01 / FFF1; si afecta Boleta (B...) empieza con BC01 / BBB1
    $serieNc = ($ventaOriginal['document_type'] === 'factura') ? 'FFF1' : 'BBB1';

    // TODO (Coordinación con Saúl):
    // - Confirmar serie exacta asignada por el proveedor PSE/OSE para Notas de Crédito (ej. FFF1 / FC01).
    // - Definir si el reingreso de stock al Kardex se dispara aquí o desde el módulo de devoluciones.
    // - Descomentar la reserva de correlativo en `serie_counters` y la llamada a `emitirComprobante()`.

    echo json_encode([
        'ok'      => true,
        'estado'  => 'pendiente_definicion',
        'mensaje' => 'Endpoint base listo. Validaciones de comprobante original superadas.',
        'referencia_sunat' => [
            'documento_afectado' => "{$ventaOriginal['serie']}-{$ventaOriginal['numero']}",
            'tipo_doc_afectado'  => $ventaOriginal['document_type'],
            'serie_nc_sugerida'  => $serieNc,
            'codigo_motivo'      => $codigoMotivo,
            'sustento'           => $sustento,
            'monto_total'        => $ventaOriginal['total_amount']
        ]
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}