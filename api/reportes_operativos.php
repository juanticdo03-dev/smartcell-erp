<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/config/auth_guard.php';
requireAdmin();
require_once __DIR__ . '/config/fechas_reportes.php';
require_once __DIR__ . '/config/reportes_operativos.php';

try {
    $rango = fechasReportes($_GET);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/config/db.php';
try {
    $reporte = reporteOperativo($pdo, $rango);
    echo json_encode(['status' => 'ok'] + $reporte, JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('Error en reportes operativos: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'No se pudo generar el reporte operativo.'], JSON_UNESCAPED_UNICODE);
}
