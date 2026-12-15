<?php
/**
 * Ejecutar con PHP 8 + pdo_mysql. Usa exclusivamente una BD temporal nueva.
 * MYSQL_TEST_HOST, MYSQL_TEST_PORT, MYSQL_TEST_USER y MYSQL_TEST_PASS son opcionales.
 */
require_once __DIR__ . '/../api/config/devoluciones.php';

function conexionPrueba(?string $base = null): PDO
{
    $host = getenv('MYSQL_TEST_HOST') ?: '127.0.0.1';
    $puerto = getenv('MYSQL_TEST_PORT') ?: '3306';
    $dsn = "mysql:host=$host;port=$puerto;charset=utf8mb4";
    if ($base !== null) {
        if (!preg_match('/^smartcell_test_[a-f0-9]{16}$/D', $base)) {
            throw new RuntimeException('Nombre de base de pruebas inválido.');
        }
        $dsn .= ";dbname=$base";
    }
    $pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    return $pdo;
}

if (($argv[1] ?? '') === '--worker') {
    $db = conexionPrueba($argv[2]);
    echo "READY\n";
    flush();
    try {
        if ($argv[3] === 'anular') {
            anularVenta($db, (int) $argv[4]);
        } else {
            registrarDevolucion($db, (int) $argv[4], (int) $argv[5], (int) $argv[6], $argv[7]);
        }
        echo json_encode(['ok' => true]) . "\n";
    } catch (DomainException $e) {
        echo json_encode(['ok' => false, 'validacion' => true]) . "\n";
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage());
        exit(1);
    }
    exit;
}

function comprobar(bool $condicion, string $caso): void
{
    if (!$condicion) {
        throw new RuntimeException('FALLO: ' . $caso);
    }
}

function centavos($valor): int
{
    // Los DECIMAL de PDO se comparan como texto, sin convertir dinero a float.
    $partes = explode('.', (string) $valor);
    $negativo = str_starts_with($partes[0], '-');
    $importe = abs((int) $partes[0]) * 100 + (int) substr(str_pad($partes[1] ?? '', 2, '0'), 0, 2);
    return $negativo ? -$importe : $importe;
}

function preparar(PDO $db, string $total = '10.00', int $cantidad = 3): void
{
    foreach (['inventory_movements', 'sale_returns', 'sale_details', 'sales', 'products'] as $tabla) {
        $db->exec("DELETE FROM $tabla");
    }
    $db->exec("INSERT INTO products VALUES (1, 'Producto A', 0, 'SIN_STOCK', NOW()), (2, 'Producto B', 0, 'SIN_STOCK', NOW())");
    $stmt = $db->prepare("INSERT INTO sales (id, sale_date, total_amount, voucher_id, deleted_at) VALUES (1, '2026-04-28', ?, NULL, NULL)");
    $stmt->execute([$total]);
    $stmt = $db->prepare('INSERT INTO sale_details VALUES (1, 1, 1, ?, ?, NULL)');
    $stmt->execute([$cantidad, $total]);
}

function reporte(PDO $db, string $desde = '2026-04-28', string $hasta = '2026-04-28'): array
{
    $stmt = $db->prepare(sqlReporteNeto());
    $stmt->execute([$desde, $hasta]);
    return $stmt->fetchAll();
}

function verificarReporte(PDO $db, int $esperado, int $devuelto): void
{
    $filas = reporte($db);
    comprobar(centavos($filas[0]['importe']) === $esperado, 'total neto');
    comprobar(centavos($filas[0]['total_lineas']) === $esperado, 'total de productos = comprobantes');
    comprobar(centavos($filas[0]['ajuste_devoluciones']) === $devuelto, 'importe devuelto');
    $ranking = array_sum(array_map(static fn($fila) => centavos($fila['importe']), array_slice($filas, 1)));
    comprobar($ranking === $esperado, 'ranking = total neto');
}

function simultaneas(PDO $db, string $base, array $operaciones, string $bloqueo): array
{
    $procesos = [];
    $db->beginTransaction();
    $db->query($bloqueo)->fetchAll();
    try {
        foreach ($operaciones as $op) {
            $pipes = [];
            $proceso = proc_open(
                array_merge([PHP_BINARY, __FILE__, '--worker', $base], $op),
                [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
                $pipes
            );
            comprobar(is_resource($proceso), 'iniciar proceso independiente');
            fclose($pipes[0]);
            stream_set_timeout($pipes[1], 20);
            comprobar(trim((string) fgets($pipes[1])) === 'READY', 'conectar proceso a MySQL');
            $procesos[] = [$proceso, $pipes];
        }
    } finally {
        $db->commit();
    }

    $resultados = [];
    foreach ($procesos as [$proceso, $pipes]) {
        $salida = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        comprobar(proc_close($proceso) === 0, 'proceso sin error SQL: ' . $error);
        $resultados[] = json_decode(trim($salida), true, 512, JSON_THROW_ON_ERROR);
    }
    return $resultados;
}

$base = 'smartcell_test_' . bin2hex(random_bytes(8));
$servidor = conexionPrueba();
$creada = false;
try {
    $servidor->exec("CREATE DATABASE $base CHARACTER SET utf8mb4");
    $creada = true;
    $db = conexionPrueba($base);
    $db->exec("CREATE TABLE products (id BIGINT UNSIGNED PRIMARY KEY, name VARCHAR(80), quantity BIGINT UNSIGNED, status VARCHAR(20), updated_at DATETIME) ENGINE=InnoDB");
    $db->exec("CREATE TABLE sales (id BIGINT UNSIGNED PRIMARY KEY, sale_date DATE, total_amount DECIMAL(14,2), voucher_id BIGINT UNSIGNED NULL, deleted_at DATETIME NULL) ENGINE=InnoDB");
    $db->exec("CREATE TABLE sale_details (id BIGINT UNSIGNED PRIMARY KEY, sale_id BIGINT UNSIGNED, product_id BIGINT UNSIGNED, quantity INT UNSIGNED, line_total DECIMAL(14,2), deleted_at DATETIME NULL, FOREIGN KEY(sale_id) REFERENCES sales(id), FOREIGN KEY(product_id) REFERENCES products(id)) ENGINE=InnoDB");
    $db->exec("CREATE TABLE inventory_movements (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, product_id BIGINT UNSIGNED, type VARCHAR(10), quantity INT UNSIGNED, stock_resultante BIGINT, reason VARCHAR(30), reference_id BIGINT, created_at DATETIME, updated_at DATETIME) ENGINE=InnoDB");
    $db->exec("CREATE TABLE cash_registers (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, business_date DATE NOT NULL, opened_by BIGINT UNSIGNED NOT NULL, opened_at DATETIME NOT NULL, opening_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00, status ENUM('open', 'closed') NOT NULL DEFAULT 'open', active_slot TINYINT GENERATED ALWAYS AS (CASE WHEN status = 'open' THEN 1 ELSE NULL END) STORED, UNIQUE KEY uq_cash_register_active (active_slot)) ENGINE=InnoDB");
    $db->exec("INSERT INTO cash_registers (business_date, opened_by, opened_at, opening_amount, status) VALUES ('2026-04-28', 1, NOW(), 100.00, 'open')");
    $db->exec(file_get_contents(__DIR__ . '/../database/migrations/2026_11_09_sale_returns.sql'));

    preparar($db);
    foreach ([333, 334, 333] as $indice => $esperado) {
        registrarDevolucion($db, 1, 1, 1, str_pad(dechex($indice + 1), 32, '0', STR_PAD_LEFT));
        $importe = $db->query('SELECT amount FROM sale_returns ORDER BY request_key DESC LIMIT 1')->fetchColumn();
        comprobar(centavos($importe) === $esperado, 'redondeo acumulado 3.33 / 3.34 / 3.33');
    }
    verificarReporte($db, 0, 1000);
    echo "OK redondeo y devolución total\n";

    preparar($db, '15.00', 2);
    $db->exec("UPDATE sale_details SET line_total = 8 WHERE id = 1");
    $db->exec("INSERT INTO sale_details VALUES (2,1,2,3,12,NULL)");
    registrarDevolucion($db, 1, 1, 1, str_repeat('1', 32));
    registrarDevolucion($db, 1, 2, 1, str_repeat('2', 32));
    verificarReporte($db, 900, 600);
    comprobar(centavos(reporte($db, '2026-04-27', '2026-05-03')[0]['importe']) === 900, 'semana incluye la venta');
    comprobar((int) reporte($db, '2026-04-29', '2026-04-29')[0]['cantidad'] === 0, 'período vacío');
    echo "OK descuento, productos, día, semana y período vacío\n";

    // Compatibilidad: preservar lo devuelto antes de corregir la fórmula.
    preparar($db, '6.00', 2);
    $db->exec("UPDATE sale_details SET line_total = 8");
    $db->exec("INSERT INTO sale_returns VALUES ('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',1,1,4.00,NOW())");
    verificarReporte($db, 200, 400);
    registrarDevolucion($db, 1, 1, 1, str_repeat('b', 32));
    verificarReporte($db, 0, 600);
    comprobar(centavos($db->query("SELECT amount FROM sale_returns WHERE request_key = REPEAT('b',32)")->fetchColumn()) === 200, 'saldo pendiente de devolución antigua');
    echo "OK devoluciones anteriores conservadas\n";

    preparar($db, '0.05', 3);
    $db->exec('UPDATE sale_details SET line_total = 0');
    $db->exec('INSERT INTO sale_details VALUES (2,1,2,2,0,NULL)');
    verificarReporte($db, 5, 0);
    echo "OK distribución sin precio por línea\n";

    preparar($db, '999999999999.99', 4000000000);
    registrarDevolucion($db, 1, 1, 4000000000, str_repeat('c', 32));
    verificarReporte($db, 0, 99999999999999);
    echo "OK precisión con importe y cantidad grandes\n";

    preparar($db, '10.00', 1);
    try {
        registrarDevolucion($db, 1, 1, 2, str_repeat('d', 32));
        throw new RuntimeException('Aceptó devolución excesiva');
    } catch (DomainException $e) {
        comprobar((int) $db->query('SELECT COUNT(*) FROM sale_returns')->fetchColumn() === 0, 'rollback de devolución inválida');
    }
    echo "OK validación y rollback\n";

    preparar($db, '10.00', 1);
    $db->exec("CREATE TRIGGER fallo_kardex BEFORE INSERT ON inventory_movements FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Fallo simulado'");
    try {
        registrarDevolucion($db, 1, 1, 1, str_repeat('6', 32));
        throw new RuntimeException('La operación debía fallar en Kardex');
    } catch (PDOException $e) {
        comprobar((int) $db->query('SELECT COUNT(*) FROM sale_returns')->fetchColumn() === 0, 'rollback del registro');
        comprobar((int) $db->query('SELECT quantity FROM products WHERE id=1')->fetchColumn() === 0, 'rollback del inventario');
    } finally {
        $db->exec('DROP TRIGGER fallo_kardex');
    }
    echo "OK rollback ante fallo intermedio de Kardex\n";

    $ops = [
        ['devolver', '1', '1', '1', str_repeat('e', 32)],
        ['devolver', '1', '1', '1', str_repeat('f', 32)],
    ];
    $resultados = simultaneas($db, $base, $ops, 'SELECT id FROM sales WHERE id = 1 FOR UPDATE');
    comprobar(count(array_filter($resultados, static fn($r) => $r['ok'])) === 1, 'solo una devolución simultánea aceptada');
    comprobar((int) $db->query('SELECT quantity FROM products WHERE id=1')->fetchColumn() === 1, 'stock repuesto una vez');
    verificarReporte($db, 0, 1000);
    echo "OK dos devoluciones simultáneas por la última unidad\n";

    preparar($db, '10.00', 1);
    $op = ['devolver', '1', '1', '1', str_repeat('7', 32)];
    $resultados = simultaneas($db, $base, [$op, $op], 'SELECT id FROM sales WHERE id = 1 FOR UPDATE');
    comprobar(count(array_filter($resultados, static fn($r) => $r['ok'])) === 2, 'reintento simultáneo reconocido');
    comprobar((int) $db->query('SELECT COUNT(*) FROM sale_returns')->fetchColumn() === 1, 'registro idempotente');
    comprobar((int) $db->query('SELECT COUNT(*) FROM inventory_movements')->fetchColumn() === 1, 'kardex idempotente');
    echo "OK reintentos simultáneos\n";

    preparar($db, '10.00', 1);
    $resultados = simultaneas($db, $base, [
        ['devolver', '1', '1', '1', str_repeat('8', 32)],
        ['anular', '1', '0', '0', str_repeat('9', 32)],
    ], 'SELECT id FROM sales WHERE id = 1 FOR UPDATE');
    comprobar((int) $db->query('SELECT quantity FROM products WHERE id=1')->fetchColumn() === 1, 'anulación y devolución reponen una sola unidad');
    comprobar((int) reporte($db)[0]['cantidad'] === 0, 'venta anulada excluida');
    echo "OK anulación simultánea con devolución\n";

    preparar($db, '10.00', 1);
    $db->exec("INSERT INTO sales (id, sale_date, total_amount, voucher_id, deleted_at) VALUES (2,'2026-04-28',10,NULL,NULL)");
    $db->exec("INSERT INTO sale_details VALUES (2,2,1,1,10,NULL)");
    $resultados = simultaneas($db, $base, [
        ['devolver', '1', '1', '1', str_repeat('3', 32)],
        ['devolver', '2', '2', '1', str_repeat('4', 32)],
    ], 'SELECT id FROM products WHERE id = 1 FOR UPDATE');
    comprobar(count(array_filter($resultados, static fn($r) => $r['ok'])) === 2, 'dos ventas con inventario compartido');
    comprobar((int) $db->query('SELECT quantity FROM products WHERE id=1')->fetchColumn() === 2, 'sin pérdida de actualización de stock');
    verificarReporte($db, 0, 2000);
    echo "OK inventario compartido entre ventas\n";
    echo "TODAS LAS PRUEBAS PASARON\n";
} finally {
    $db = null;
    if ($creada) {
        $servidor->exec("DROP DATABASE $base");
    }
}
