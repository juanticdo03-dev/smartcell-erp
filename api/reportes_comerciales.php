<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/config/auth_guard.php';
requireAdmin();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/ventas_netas.php';
require_once __DIR__ . '/config/fechas_reportes.php';

try {
    $rango = fechasReportes($_GET);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // Una sola consulta mantiene el resumen y el ranking en la misma lectura.
    $sql = sqlReporteNeto();
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$rango['desde'], $rango['hasta']]);
    $resumen = $stmt->fetch();
    $productos = $stmt->fetchAll();

    echo json_encode([
        'status' => 'ok',
        'desde' => $rango['desde'],
        'hasta' => $rango['hasta'],
        'ventas' => (int) $resumen['cantidad'],
        'total_comprobantes' => $resumen['importe'],
        'total_lineas' => $resumen['total_lineas'],
        'ajuste_devoluciones' => $resumen['ajuste_devoluciones'],
        'productos' => $productos,
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('Error en reportes comerciales: ' . $e->getMessage());
    http_response_code(500);
    $mensaje = $e->getCode() === '42S02'
        ? 'La base de datos requiere actualización por el responsable del sistema.'
        : 'Ocurrió un error al generar el reporte.';
    echo json_encode(['status' => 'error', 'message' => $mensaje]);
}
