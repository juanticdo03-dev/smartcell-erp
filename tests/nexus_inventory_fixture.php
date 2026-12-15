<?php
/** CLI fixtures for an explicitly isolated NEXUS inventory integration database. */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$name = (string) getenv('DB_LOCAL_NAME');
$host = (string) getenv('DB_LOCAL_HOST');
$port = (string) getenv('DB_LOCAL_PORT');
if (
    getenv('SMARTCELL_NEXUS_TEST_FIXTURE') !== 'isolated'
    || !preg_match('/^smartcell_test_nexus_e1_[a-zA-Z0-9_]+$/D', $name)
    || $name !== getenv('SMARTCELL_TEST_DB')
    || $host !== '127.0.0.1'
    || !preg_match('/^[0-9]+$/D', $port)
    || (int) $port <= 1024 || (int) $port > 65535
) {
    fwrite(STDERR, "Fixture requires an explicitly isolated localhost test database.\n");
    exit(2);
}

$action = $argv[1] ?? 'verify';
if (!in_array($action, ['verify', 'seed', 'inspect'], true)) {
    fwrite(STDERR, "Allowed fixture actions: verify, seed, inspect.\n");
    exit(2);
}

require __DIR__ . '/../api/config/db.php';

try {
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $name) {
        throw new RuntimeException('Database identity mismatch.');
    }
    if ($action === 'verify') {
        echo json_encode(['status' => 'ok', 'isolated' => true]);
        exit;
    }

    if ($action === 'inspect') {
        $input = json_decode(stream_get_contents(STDIN), true) ?: [];
        $productIds = array_values(array_unique(array_filter(array_map('intval', $input['product_ids'] ?? []), fn($id) => $id > 0)));
        $purchaseIds = array_values(array_unique(array_filter(array_map('intval', $input['purchase_ids'] ?? []), fn($id) => $id > 0)));
        if (count($productIds) > 100 || count($purchaseIds) > 100) {
            throw new RuntimeException('Inspection is limited to 100 fixture IDs.');
        }
        $read = static function (PDO $pdo, string $sql, array $ids): array {
            if (!$ids) {
                return [];
            }
            $stmt = $pdo->prepare(str_replace(':ids', implode(',', array_fill(0, count($ids), '?')), $sql));
            $stmt->execute($ids);
            return $stmt->fetchAll();
        };
        echo json_encode([
            'products' => $read($pdo, 'SELECT id, quantity, cost_price, status, deleted_at FROM products WHERE id IN (:ids) ORDER BY id', $productIds),
            'movements' => $read($pdo, 'SELECT id, product_id, type, quantity, stock_resultante, reference_id, reason FROM inventory_movements WHERE product_id IN (:ids) ORDER BY id', $productIds),
            'purchases' => $read($pdo, 'SELECT id, deleted_at FROM purchases WHERE id IN (:ids) ORDER BY id', $purchaseIds),
            'purchase_count' => (int) $pdo->query('SELECT COUNT(*) FROM purchases')->fetchColumn(),
        ]);
        exit;
    }

    $pdo->beginTransaction();
    $userIds = [];
    foreach (['admin', 'worker', 'tecnico_vendedor'] as $role) {
        $email = 'nexus.' . $role . '@example.invalid';
        $find = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $find->execute([$email]);
        $id = $find->fetchColumn();
        if (!$id) {
            $insert = $pdo->prepare('INSERT INTO users (name, email, password, is_admin, role, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())');
            $insert->execute(['NEXUS prueba ' . $role, $email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), (int) ($role === 'admin'), $role]);
            $id = $pdo->lastInsertId();
        }
        $userIds[$role] = (int) $id;
    }

    $find = $pdo->prepare("SELECT id FROM clients WHERE dni = 'NEXUS-TEST-CLIENT'");
    $find->execute();
    $clientId = $find->fetchColumn();
    if (!$clientId) {
        $pdo->exec("INSERT INTO clients (dni, first_name, last_name, phone, created_at, updated_at) VALUES ('NEXUS-TEST-CLIENT', 'Cliente ficticio', 'NEXUS', '000000000', NOW(), NOW())");
        $clientId = $pdo->lastInsertId();
    }
    $repairIds = [];
    foreach (['en_reparacion' => 'NEXUS-TEST-OPEN', 'entregado' => 'NEXUS-TEST-DONE'] as $status => $code) {
        $find = $pdo->prepare('SELECT id FROM device_repairs WHERE repair_code = ?');
        $find->execute([$code]);
        $id = $find->fetchColumn();
        if (!$id) {
            $insert = $pdo->prepare('INSERT INTO device_repairs (repair_code, client_id, device_type, device_description, fault_description, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())');
            $insert->execute([$code, $clientId, 'Celular', 'Equipo ficticio de pruebas', 'Falla ficticia de pruebas', $status]);
            $id = $pdo->lastInsertId();
        }
        $repairIds[$status] = (int) $id;
    }

    foreach ([
        ['NEXUS-DEMO-01', 'Pantalla OLED de prueba', 'Repuestos', 8, 3, 45, 79],
        ['NEXUS-DEMO-02', 'Cable USB-C de prueba', 'Accesorios', 2, 4, 8, 15],
        ['NEXUS-DEMO-03', 'Equipo móvil de prueba', 'Celulares', 0, 2, 350, 499],
        ['NEXUS-DEMO-04', 'Cargador de prueba', 'Accesorios', 14, 5, 18, 29],
    ] as [$code, $label, $category, $quantity, $minimum, $cost, $sale]) {
        $find = $pdo->prepare('SELECT id FROM products WHERE code = ?');
        $find->execute([$code]);
        if ($find->fetchColumn()) {
            continue;
        }
        $insert = $pdo->prepare('INSERT INTO products (code, name, category, quantity, min_stock, cost_price, sale_price, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');
        $status = $quantity <= 0 ? 'SIN_STOCK' : ($quantity <= 5 ? 'STOCK_BAJO' : 'CON_STOCK');
        $insert->execute([$code, $label, $category, $quantity, $minimum, $cost, $sale, $status]);
        if ($quantity > 0) {
            $id = (int) $pdo->lastInsertId();
            $move = $pdo->prepare("INSERT INTO inventory_movements (product_id, type, quantity, stock_resultante, reason, reference_id, created_at, updated_at) VALUES (?, 'entrada', ?, ?, 'stock_inicial', ?, NOW(), NOW())");
            $move->execute([$id, $quantity, $quantity, $id]);
        }
    }

    foreach (['Almacén ficticio NEXUS', 'Taller ficticio NEXUS'] as $label) {
        $find = $pdo->prepare('SELECT id FROM locations WHERE name = ?');
        $find->execute([$label]);
        if (!$find->fetchColumn()) {
            $insert = $pdo->prepare('INSERT INTO locations (name, address, contact_name, is_active) VALUES (?, ?, ?, 1)');
            $insert->execute([$label, 'Dirección ficticia de pruebas', 'Responsable ficticio']);
        }
    }
    $pdo->commit();
    echo json_encode([
        'repair_id' => $repairIds['en_reparacion'],
        'delivered_repair_id' => $repairIds['entregado'],
        'client_id' => (int) $clientId,
        'admin_user_id' => $userIds['admin'],
        'user_ids' => $userIds,
    ]);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Isolated fixture failed: ' . $error->getMessage() . "\n");
    exit(1);
}
