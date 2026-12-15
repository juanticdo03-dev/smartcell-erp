<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../api/config/fechas_reportes.php';
require_once __DIR__ . '/../api/config/reportes_operativos.php';

function verificar(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException('FALLO: ' . $mensaje);
    }
}

$rango = fechasReportes(['periodo' => 'semana', 'fecha' => '2026-11-16']);
verificar($rango === ['desde' => '2026-11-16', 'hasta' => '2026-11-22', 'hasta_exclusiva' => '2026-11-23'], 'semana de lunes a domingo');
verificar(fechasReportes(['periodo' => 'semana', 'fecha' => '2027-01-03'])['desde'] === '2026-12-28', 'semana entre años');
foreach ([
    ['fecha' => '2026-02-30'], ['fecha' => '2026-13-01'], ['fecha' => ['2026-11-16']],
    ['periodo' => 'otro'], ['periodo' => ['dia']], ['fecha' => '2026-1-1'],
] as $invalido) {
    try {
        fechasReportes($invalido);
        throw new RuntimeException('Se aceptó un filtro inválido.');
    } catch (InvalidArgumentException $e) {
        // Respuesta esperada.
    }
}
date_default_timezone_set('Asia/Tokyo');
verificar(fechasReportes(['fecha' => '2026-11-16'])['desde'] === '2026-11-16', 'zona del servidor');
verificar(fechasReportes(['fecha' => '2024-02-29'])['hasta_exclusiva'] === '2024-03-01', 'día bisiesto');
echo "OK filtros, fechas y zona horaria\n";

$host = getenv('MYSQL_TEST_HOST') ?: '127.0.0.1';
$port = getenv('MYSQL_TEST_PORT') ?: '3306';
$db = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$nombre = 'smartcell_test_' . bin2hex(random_bytes(8));
$db->exec("CREATE DATABASE $nombre CHARACTER SET utf8mb4");
try {
    $db->exec("USE $nombre");
    $db->exec("SET time_zone = '-05:00'");
    $db->exec('CREATE TABLE technicians (id BIGINT PRIMARY KEY, name VARCHAR(100)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE device_repairs (
        id BIGINT PRIMARY KEY, repair_code VARCHAR(30), device_type VARCHAR(30),
        device_description VARCHAR(100), status VARCHAR(30), technician_id BIGINT NULL,
        created_at TIMESTAMP NULL, deleted_at TIMESTAMP NULL
    ) ENGINE=InnoDB');
    $db->exec("INSERT INTO technicians VALUES (1,'Técnico de prueba')");
    $stmt = $db->prepare('INSERT INTO device_repairs VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $fixtures = [
        [1,'REP-1','Laptop','Equipo 1','recibido',1,'2026-11-16 00:00:00',null],
        [2,'REP-2','Celular','Equipo 2','en_reparacion',null,'2026-11-16 23:59:59',null],
        [3,'REP-3','Laptop','Equipo 3','entregado',1,'2026-11-17 00:00:00',null],
        [4,'REP-4','Laptop','Equipo 4','recibido',1,'2026-11-16 12:00:00','2026-11-16 13:00:00'],
        [5,'REP-5','Tablet','Equipo 5','reparado',null,'2026-11-15 23:59:59',null],
    ];
    foreach ($fixtures as $fila) {
        $stmt->execute($fila);
    }

    $dia = fechasReportes(['fecha' => '2026-11-16']);
    $reporte = reporteOperativo($db, $dia);
    verificar($reporte['total_ordenes'] === 2, 'rango diario con límites inclusivo y exclusivo');
    verificar($reporte['ordenes'][0]['codigo'] === 'REP-2', 'orden de ingreso descendente');
    verificar($reporte['ordenes'][0]['tecnico'] === 'Sin técnico asignado', 'técnico opcional');
    verificar($reporte['ordenes'][1]['ingreso'] === '2026-11-16T00:00:00-05:00', 'hora de ingreso en Lima');
    verificar((array) $reporte['estados'] === ['en_reparacion' => 1, 'recibido' => 1], 'resumen por estado');

    $semanal = reporteOperativo($db, $rango);
    verificar($semanal['total_ordenes'] === 3, 'semana y exclusión de órdenes eliminadas');
    $vacio = reporteOperativo($db, fechasReportes(['fecha' => '2000-01-01']));
    verificar($vacio['total_ordenes'] === 0 && $vacio['ordenes'] === [], 'período vacío');
    verificar(json_encode($vacio['estados']) === '{}', 'estados vacíos como objeto');
    $db->exec("UPDATE device_repairs SET status='entregado' WHERE id=1");
    $actualizado = reporteOperativo($db, $dia);
    verificar(isset($actualizado['estados']->entregado), 'se muestra el estado actual de la cohorte');

    echo "OK reporte diario, semanal, estados actuales, técnico, bajas y período vacío\n";
    echo "TODAS LAS PRUEBAS PASARON\n";
} finally {
    $db->exec("DROP DATABASE $nombre");
}
