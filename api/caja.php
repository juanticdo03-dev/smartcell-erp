<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/config/auth_guard.php';
requireAdmin();
require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/../helpers/validator.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'POST') {
    validateCSRFToken();
}

require_once __DIR__ . '/config/db.php';

function cajaCentavos($value): int
{
    if (is_int($value) || is_float($value)) {
        $value = number_format((float) $value, 2, '.', '');
    }
    if (!is_string($value) || !preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', trim($value))) {
        throw new InvalidArgumentException('Ingresa un importe válido con máximo dos decimales.');
    }
    $parts = explode('.', trim($value), 2);
    return ((int) $parts[0] * 100) + (int) str_pad($parts[1] ?? '', 2, '0');
}

function cajaImporte(int $cents): string
{
    $sign = $cents < 0 ? '-' : '';
    $abs = abs($cents);
    return $sign . intdiv($abs, 100) . '.' . str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
}

function cajaTexto($value, int $limit, bool $allowEmpty = false): string
{
    if (!is_string($value)) {
        throw new InvalidArgumentException('El texto recibido no es válido.');
    }
    $value = trim($value);
    if (!$allowEmpty && $value === '') {
        throw new InvalidArgumentException("Ingresa un texto de 1 a {$limit} caracteres.");
    }
    if (mb_strlen($value, 'UTF-8') > $limit) {
        throw new InvalidArgumentException("El texto excede el máximo de {$limit} caracteres.");
    }
    return $value;
}

function columnasTabla(PDO $pdo, string $table): array
{
    if (!in_array($table, ['sales', 'device_repairs'], true)) {
        return [];
    }
    $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}`");
    $cols = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $cols[$row['Field']] = true;
    }
    return $cols;
}

function normalizarMetodo(?string $metodo): string
{
    $m = strtolower(trim((string) $metodo));
    if ($m === 'plin') return 'plin';
    if ($m === 'efectivo' || $m === '') return 'efectivo';
    return 'otros';
}

function calcularTurno(PDO $pdo, array $register): array
{
    $businessDate = $register['business_date'];
    $openedAt = $register['opened_at'];

    $salesCols = columnasTabla($pdo, 'sales');
    $whereSales = ['1=1'];
    $paramsSales = [];

    if (isset($salesCols['deleted_at'])) {
        $whereSales[] = 'deleted_at IS NULL';
    }
    if (isset($salesCols['status'])) {
        $whereSales[] = "(status IS NULL OR LOWER(status) NOT IN ('anulada', 'cancelada', 'void'))";
    }
    if (isset($salesCols['sale_date']) && isset($salesCols['created_at'])) {
        $whereSales[] = 'sale_date = ? AND (created_at IS NULL OR created_at >= ?)';
        $paramsSales[] = $businessDate;
        $paramsSales[] = $openedAt;
    } elseif (isset($salesCols['created_at'])) {
        $whereSales[] = 'DATE(created_at) = ? AND created_at >= ?';
        $paramsSales[] = $businessDate;
        $paramsSales[] = $openedAt;
    } elseif (isset($salesCols['sale_date'])) {
        $whereSales[] = 'sale_date = ?';
        $paramsSales[] = $businessDate;
    }

    $selectSaleCode = isset($salesCols['sale_code']) ? 'sale_code' : "CONCAT('V-', id) AS sale_code";
    $selectMethod = isset($salesCols['payment_method']) ? 'payment_method' : "'efectivo' AS payment_method";
    $selectOp = isset($salesCols['operation_number']) ? 'operation_number' : 'NULL AS operation_number';
    $selectCreated = isset($salesCols['created_at']) ? 'created_at' : 'CONCAT(sale_date, " 00:00:00") AS created_at';

    $stmtSales = $pdo->prepare(
        "SELECT id, {$selectSaleCode}, {$selectMethod}, {$selectOp}, total_amount, {$selectCreated}
         FROM sales
         WHERE " . implode(' AND ', $whereSales) . "
         ORDER BY id DESC"
    );
    $stmtSales->execute($paramsSales);
    $salesRows = $stmtSales->fetchAll(PDO::FETCH_ASSOC);

    $salesCents = ['efectivo' => 0, 'plin' => 0, 'otros' => 0];
    $ingresosSistema = [];

    foreach ($salesRows as $s) {
        $cents = cajaCentavos((string) ($s['total_amount'] ?? '0'));
        if ($cents <= 0) continue;
        $m = normalizarMetodo($s['payment_method'] ?? 'efectivo');
        $salesCents[$m] += $cents;
        $op = !empty($s['operation_number']) ? " (Op. {$s['operation_number']})" : '';
        $ingresosSistema[] = [
            'origen' => 'Venta',
            'referencia' => $s['sale_code'] . $op,
            'metodo' => $m,
            'monto' => cajaImporte($cents),
            'fecha' => $s['created_at'] ?? $businessDate
        ];
    }

    $repairCols = columnasTabla($pdo, 'device_repairs');
    $repairsCents = ['efectivo' => 0, 'plin' => 0, 'otros' => 0];

    if (isset($repairCols['advance_amount'])) {
        $whereRep = ['advance_amount > 0'];
        $paramsRep = [];
        if (isset($repairCols['deleted_at'])) {
            $whereRep[] = 'deleted_at IS NULL';
        }
        if (isset($repairCols['created_at'])) {
            $whereRep[] = 'DATE(created_at) = ? AND created_at >= ?';
            $paramsRep[] = $businessDate;
            $paramsRep[] = $openedAt;
        }
        $repCode = isset($repairCols['repair_code']) ? 'repair_code' : "CONCAT('REP-', id) AS repair_code";
        $repMethod = isset($repairCols['advance_payment_method'])
            ? 'advance_payment_method AS payment_method'
            : (isset($repairCols['payment_method']) ? 'payment_method' : "'efectivo' AS payment_method");
        $repCreated = isset($repairCols['created_at']) ? 'created_at' : 'NOW() AS created_at';

        $stmtRep = $pdo->prepare(
            "SELECT id, {$repCode}, {$repMethod}, advance_amount, {$repCreated}
             FROM device_repairs
             WHERE " . implode(' AND ', $whereRep) . "
             ORDER BY id DESC"
        );
        $stmtRep->execute($paramsRep);
        foreach ($stmtRep->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $cents = cajaCentavos((string) ($r['advance_amount'] ?? '0'));
            if ($cents <= 0) continue;
            $m = normalizarMetodo($r['payment_method'] ?? 'efectivo');
            $repairsCents[$m] += $cents;
            $ingresosSistema[] = [
                'origen' => 'Adelanto taller',
                'referencia' => $r['repair_code'],
                'metodo' => $m,
                'monto' => cajaImporte($cents),
                'fecha' => $r['created_at']
            ];
        }
    }

    $stmtMov = $pdo->prepare(
        'SELECT id, movement_type, payment_method, amount, description, created_by, created_at
         FROM cash_movements
         WHERE cash_register_id = ?
         ORDER BY id DESC'
    );
    $stmtMov->execute([$register['id']]);
    $movements = $stmtMov->fetchAll(PDO::FETCH_ASSOC);

    $manualIn = ['efectivo' => 0, 'plin' => 0];
    $manualOut = ['efectivo' => 0, 'plin' => 0];

    foreach ($movements as $mov) {
        $m = normalizarMetodo($mov['payment_method']);
        if (!isset($manualIn[$m])) continue;
        $cents = cajaCentavos((string) $mov['amount']);
        if ($mov['movement_type'] === 'income') {
            $manualIn[$m] += $cents;
        } else {
            $manualOut[$m] += $cents;
        }
    }

    $openingCents = cajaCentavos((string) $register['opening_amount']);
    $expectedCash = $openingCents + $salesCents['efectivo'] + $repairsCents['efectivo'] + $manualIn['efectivo'] - $manualOut['efectivo'];
    $expectedPlin = $salesCents['plin'] + $repairsCents['plin'] + $manualIn['plin'] - $manualOut['plin'];

    $totalIngresosCents =
        $salesCents['efectivo'] + $salesCents['plin'] +
        $repairsCents['efectivo'] + $repairsCents['plin'] +
        $manualIn['efectivo'] + $manualIn['plin'];

    $totalEgresosCents = $manualOut['efectivo'] + $manualOut['plin'];

    return [
        'caja' => $register,
        'movimientos' => $movements,
        'ingresos_sistema' => array_slice($ingresosSistema, 0, 25),
        'centavos' => [
            'expected_cash' => $expectedCash,
            'expected_plin' => $expectedPlin
        ],
        'resumen' => [
            'fondo_inicial' => cajaImporte($openingCents),
            'ventas_efectivo' => cajaImporte($salesCents['efectivo']),
            'ventas_plin' => cajaImporte($salesCents['plin']),
            'ventas_otros' => cajaImporte($salesCents['otros']),
            'adelantos_efectivo' => cajaImporte($repairsCents['efectivo']),
            'adelantos_plin' => cajaImporte($repairsCents['plin']),
            'ingresos_manuales' => cajaImporte($manualIn['efectivo'] + $manualIn['plin']),
            'egresos_efectivo' => cajaImporte($manualOut['efectivo']),
            'egresos_totales' => cajaImporte($totalEgresosCents),
            'ingresos_totales' => cajaImporte($totalIngresosCents),
            'esperado_efectivo' => cajaImporte($expectedCash),
            'esperado_plin' => cajaImporte($expectedPlin),
            'esperado_total' => cajaImporte($expectedCash + $expectedPlin)
        ]
    ];
}

function obtenerHistorial(PDO $pdo): array
{
    $stmt = $pdo->query(
        "SELECT r.id, r.business_date, r.opened_at, r.closed_at, r.opening_amount,
                r.expected_cash, r.expected_plin,
                r.counted_cash, r.counted_plin,
                r.difference_cash, r.difference_plin,
                r.closing_notes,
                u1.name AS opened_by_name,
                u2.name AS closed_by_name
         FROM cash_registers r
         LEFT JOIN users u1 ON u1.id = r.opened_by
         LEFT JOIN users u2 ON u2.id = r.closed_by
         WHERE r.status = 'closed'
         ORDER BY r.id DESC
         LIMIT 10"
    );
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

try {
    if ($method === 'GET') {
        $stmt = $pdo->query("SELECT * FROM cash_registers WHERE status = 'open' ORDER BY id DESC LIMIT 1");
        $register = $stmt->fetch(PDO::FETCH_ASSOC);
        $historial = obtenerHistorial($pdo);

        if ($register) {
            $data = calcularTurno($pdo, $register);
            unset($data['centavos']);
            echo json_encode(['status' => 'ok', 'historial' => $historial] + $data, JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode([
                'status' => 'ok',
                'caja' => null,
                'movimientos' => [],
                'ingresos_sistema' => [],
                'resumen' => null,
                'historial' => $historial
            ], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    $action = $_POST['action'] ?? '';
    ApiValidator::make($_POST)
        ->required('action')
        ->inArray('action', ['abrir', 'egreso', 'movimiento', 'cerrar'])
        ->validate();

    $now = new DateTimeImmutable('now', new DateTimeZone('America/Lima'));
    $userId = (int) $_SESSION['user_id'];

    if ($action === 'abrir') {
        ApiValidator::make($_POST)
            ->required('opening_amount')
            ->decimal('opening_amount', true)
            ->validate();

        $opening = cajaCentavos($_POST['opening_amount'] ?? null);
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "INSERT INTO cash_registers (business_date, opened_by, opened_at, opening_amount, status)
             VALUES (?, ?, ?, ?, 'open')"
        );
        $stmt->execute([
            $now->format('Y-m-d'),
            $userId,
            $now->format('Y-m-d H:i:s'),
            cajaImporte($opening)
        ]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();

        http_response_code(201);
        echo json_encode([
            'status' => 'ok',
            'message' => 'Turno de caja abierto correctamente.',
            'cash_register_id' => $id
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $registerId = $_POST['cash_register_id'] ?? '';
    ApiValidator::make($_POST)
        ->required('cash_register_id')
        ->positiveInt('cash_register_id')
        ->validate();

    if ($action === 'cerrar') {
        ApiValidator::make($_POST)
            ->required('counted_cash')
            ->decimal('counted_cash', true)
            ->required('counted_plin')
            ->decimal('counted_plin', true)
            ->validate();

        $countedCash = cajaCentavos($_POST['counted_cash'] ?? null);
        $countedPlin = cajaCentavos($_POST['counted_plin'] ?? null);
        $notes = cajaTexto($_POST['closing_notes'] ?? '', 500, true);

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT * FROM cash_registers WHERE id = ? FOR UPDATE');
        $stmt->execute([$registerId]);
        $register = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$register || $register['status'] !== 'open') {
            throw new DomainException('No se encontró un turno abierto para cerrar.');
        }

        $calc = calcularTurno($pdo, $register);
        $expCash = $calc['centavos']['expected_cash'];
        $expPlin = $calc['centavos']['expected_plin'];

        $diffCash = $countedCash - $expCash;
        $diffPlin = $countedPlin - $expPlin;

        $stmtClose = $pdo->prepare(
            "UPDATE cash_registers
             SET status = 'closed',
                 closed_by = ?,
                 closed_at = ?,
                 expected_cash = ?,
                 expected_yape = '0.00',
                 expected_plin = ?,
                 counted_cash = ?,
                 counted_yape = '0.00',
                 counted_plin = ?,
                 difference_cash = ?,
                 difference_yape = '0.00',
                 difference_plin = ?,
                 closing_notes = ?
             WHERE id = ?"
        );
        $stmtClose->execute([
            $userId,
            $now->format('Y-m-d H:i:s'),
            cajaImporte($expCash),
            cajaImporte($expPlin),
            cajaImporte($countedCash),
            cajaImporte($countedPlin),
            cajaImporte($diffCash),
            cajaImporte($diffPlin),
            $notes !== '' ? $notes : null,
            $registerId
        ]);
        $pdo->commit();

        echo json_encode([
            'status' => 'ok',
            'message' => 'Turno cerrado y cuadrado correctamente.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $movType = $_POST['movement_type'] ?? ($action === 'egreso' ? 'expense' : '');
    ApiValidator::make([
        'movement_type' => $movType,
        'payment_method' => $_POST['payment_method'] ?? 'efectivo',
        'amount' => $_POST['amount'] ?? null,
        'request_key' => $_POST['request_key'] ?? ''
    ])
        ->required('movement_type')
        ->inArray('movement_type', ['income', 'expense'])
        ->required('payment_method')
        ->inArray('payment_method', ['efectivo', 'plin'])
        ->required('amount')
        ->decimal('amount', false)
        ->required('request_key')
        ->validate();

    $payMethod = $_POST['payment_method'] ?? 'efectivo';
    $amount = cajaCentavos($_POST['amount'] ?? null);

    $description = cajaTexto($_POST['description'] ?? null, 255);
    $key = $_POST['request_key'] ?? '';
    if (!is_string($key) || !preg_match('/^[a-f0-9]{32}$/D', $key)) {
        throw new InvalidArgumentException('Identificación de solicitud no válida.');
    }

    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT * FROM cash_registers WHERE id = ? FOR UPDATE');
    $stmt->execute([$registerId]);
    $register = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$register) {
        throw new DomainException('La caja seleccionada no existe.');
    }

    $stmtDup = $pdo->prepare(
        'SELECT cash_register_id, movement_type, payment_method, amount, description, created_by
         FROM cash_movements WHERE request_key = ? FOR UPDATE'
    );
    $stmtDup->execute([$key]);
    $previous = $stmtDup->fetch(PDO::FETCH_ASSOC);

    if ($previous) {
        if ((string) $previous['cash_register_id'] !== $registerId
            || $previous['movement_type'] !== $movType
            || $previous['payment_method'] !== $payMethod
            || cajaCentavos((string) $previous['amount']) !== $amount
            || $previous['description'] !== $description
            || (int) $previous['created_by'] !== $userId) {
            throw new DomainException('La clave de solicitud ya fue utilizada con otros datos.');
        }
        $pdo->commit();
        echo json_encode(['status' => 'ok', 'message' => 'El movimiento ya estaba registrado.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($register['status'] !== 'open') {
        throw new DomainException('El turno de caja ya se encuentra cerrado.');
    }

    $stmtIns = $pdo->prepare(
        "INSERT INTO cash_movements
            (cash_register_id, request_key, movement_type, payment_method, amount, description, created_by, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmtIns->execute([
        $registerId,
        $key,
        $movType,
        $payMethod,
        cajaImporte($amount),
        $description,
        $userId,
        $now->format('Y-m-d H:i:s')
    ]);
    $pdo->commit();

    http_response_code(201);
    echo json_encode([
        'status' => 'ok',
        'message' => $movType === 'income' ? 'Ingreso registrado correctamente.' : 'Egreso registrado correctamente.'
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e instanceof InvalidArgumentException) {
        http_response_code(400);
        $message = $e->getMessage();
    } elseif ($e instanceof DomainException) {
        http_response_code(409);
        $message = $e->getMessage();
    } elseif ($e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062) {
        http_response_code(409);
        $message = 'Ya existe un turno abierto o un movimiento duplicado. Actualiza la pantalla.';
    } else {
        error_log('Error en Caja: ' . $e->getMessage());
        http_response_code(500);
        $message = 'No se pudo procesar la operación en Caja.';
    }
    echo json_encode(['status' => 'error', 'message' => $message], JSON_UNESCAPED_UNICODE);
}