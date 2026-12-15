<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAdmin();
require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/../helpers/validator.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/idempotency.php';

// TELEGRAM [CAMBIO 1]: cargar helper externo a api/
require_once __DIR__ . '/../helpers/telegram.php';

$method = $_SERVER['REQUEST_METHOD'];

if (in_array($method, ['POST', 'DELETE'], true)) {
    validateCSRFToken();
}

try {
    // 1. LISTAR COMPRAS (GET)
    if ($method === 'GET') {
        $sql = "SELECT p.id, p.purchase_code, p.purchase_date, p.supplier_name, p.total_amount, p.created_at,
                       COUNT(d.id) AS total_items
                FROM purchases p
                LEFT JOIN purchase_details d ON p.id = d.purchase_id
                WHERE p.deleted_at IS NULL
                GROUP BY p.id
                ORDER BY p.id DESC
                LIMIT 50";
        $stmt = $pdo->query($sql);
        echo json_encode(["status" => "ok", "data" => $stmt->fetchAll()]);
        exit;
    }

    // 2. REGISTRAR COMPRA TRANSACCIONAL (POST)
    if ($method === 'POST') {
        $rawInput = file_get_contents('php://input');
        if (empty($rawInput) && isset($_POST['payload'])) {
            $input = json_decode($_POST['payload'], true);
        } else {
            $input = json_decode($rawInput, true);
        }

        if (!is_array($input)) {
            jsonResponseError("Los datos de la compra no son válidos.", 422);
        }

        ApiValidator::make($input)
            ->required('supplier_name')
            ->required('items')
            ->validate();

        $supplier = trim($input['supplier_name']);
        $items    = $input['items'];

        if (empty($items) || !is_array($items)) {
            jsonResponseError("Debe agregar al menos un producto a la compra.", 422);
        }

        foreach ($items as $item) {
            ApiValidator::make($item)
                ->required('product_id')
                ->positiveInt('product_id')
                ->required('quantity')
                ->positiveInt('quantity')
                ->required('unit_price')
                ->decimal('unit_price', true)
                ->validate();
        }

        // Control de Idempotencia y Prevención de Doble Envío
        $idemp = handleIdempotencyStart($pdo, 'compra', $input, 30);

        $totalAmount = 0.00;

        foreach ($items as $item) {
            $qty  = intval($item['quantity'] ?? 0);
            $cost = floatval($item['unit_price'] ?? 0);
            if ($qty <= 0 || $cost < 0) {
                releaseIdempotencyLock($pdo, 'compra', $idemp['key'], $idemp['owner']);
                http_response_code(422);
                echo json_encode(["status" => "error", "message" => "Cantidad o costo unitario inválido."]);
                exit;
            }
            $totalAmount += round($qty * $cost, 2);
        }

        $pdo->beginTransaction();

        // Generar código correlativo PUR-XXXXXXXX con entropía criptográfica
        $code = "PUR-" . strtoupper(bin2hex(random_bytes(4)));

        // 1. Insertar Cabecera de Compra
        $stmtPur = $pdo->prepare("INSERT INTO purchases (purchase_code, purchase_date, supplier_name, total_amount, created_at, updated_at)
                                  VALUES (?, CURDATE(), ?, ?, NOW(), NOW())");
        $stmtPur->execute([$code, $supplier, $totalAmount]);
        $purchaseId = (int)$pdo->lastInsertId();

        // 2. Preparar consultas secundarias con placeholders posicionales (?)
        $stmtDetail = $pdo->prepare("INSERT INTO purchase_details (purchase_id, product_id, quantity, unit_price, line_total, created_at, updated_at)
                                     VALUES (?, ?, ?, ?, ?, NOW(), NOW())");

        $stmtStockInc = $pdo->prepare("UPDATE products
                                       SET quantity = quantity + ?,
                                           cost_price = ?,
                                           status = CASE WHEN quantity + ? > 5 THEN 'CON_STOCK' ELSE 'STOCK_BAJO' END,
                                           updated_at = NOW()
                                       WHERE id = ?");

        $stmtMove = $pdo->prepare("INSERT INTO inventory_movements (product_id, type, quantity, stock_resultante, reason, reference_id, created_at, updated_at)
                                   VALUES (?, 'entrada', ?, ?, 'compra', ?, NOW(), NOW())");

        $stmtGetStock = $pdo->prepare("SELECT quantity FROM products WHERE id = ? FOR UPDATE");

        foreach ($items as $item) {
            $prodId    = intval($item['product_id']);
            $qty       = intval($item['quantity']);
            $unitCost  = floatval($item['unit_price']);
            $lineTotal = round($qty * $unitCost, 2);

            // Detalle: 5 parámetros
            $stmtDetail->execute([$purchaseId, $prodId, $qty, $unitCost, $lineTotal]);

            // Obtener stock actual bajo bloqueo y calcular resultante
            $stmtGetStock->execute([$prodId]);
            $currentStock = (int)$stmtGetStock->fetchColumn();
            $stockResultante = $currentStock + $qty;

            // Stock: 4 parámetros (cantidad a sumar, costo unitario, cantidad para el CASE, id de producto)
            $stmtStockInc->execute([$qty, $unitCost, $qty, $prodId]);

            // Movimiento Kardex: 5 parámetros (product_id, quantity, stock_resultante, reference_id)
            $stmtMove->execute([$prodId, $qty, $stockResultante, $purchaseId]);
        }

        // TELEGRAM [CAMBIO 2]: registrar compra en la misma transacción.
        registrarEventoTelegramSeguro($pdo, 'COMPRA', (int)$purchaseId, [
            'codigo' => $code,
            'importe' => 'S/ ' . number_format($totalAmount, 2, '.', '')
        ]);
        $pdo->commit();

        $responseData = [
            "status"        => "ok",
            "message"       => "Compra $code registrada y stock incrementado correctamente.",
            "purchase_id"   => $purchaseId,
            "purchase_code" => $code
        ];

        // Almacenar respuesta en caché de idempotencia y liberar bloqueo
        storeIdempotencyResponse(
            $pdo,
            'compra',
            $idemp['key'],
            $responseData,
            $idemp['owner'],
            $idemp['is_auto'] ? 15 : 86400
        );

        echo json_encode($responseData);
        exit;
    }

    // 3. ANULAR COMPRA Y REVERTIR STOCK (DELETE)
    if ($method === 'DELETE') {
        $id = intval($_GET['id'] ?? 0);
        ApiValidator::make(['id' => $id])
            ->positiveInt('id')
            ->validate();

        $pdo->beginTransaction();

        $stmtPurchase = $pdo->prepare("
            SELECT id, purchase_code
            FROM purchases
            WHERE id = ?
              AND deleted_at IS NULL
            FOR UPDATE
        ");
        $stmtPurchase->execute([$id]);
        $purchase = $stmtPurchase->fetch();

        if (!$purchase) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode([
                "status" => "error",
                "message" => "La compra no existe o ya fue anulada."
            ]);
            exit;
        }

        $stmtDetails = $pdo->prepare("
            SELECT product_id, SUM(quantity) AS quantity
            FROM purchase_details
            WHERE purchase_id = ?
              AND deleted_at IS NULL
            GROUP BY product_id
        ");
        $stmtDetails->execute([$id]);
        $details = $stmtDetails->fetchAll();

        if (empty($details)) {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode([
                "status" => "error",
                "message" => "La compra no tiene detalles activos asociados."
            ]);
            exit;
        }

        $stmtProduct = $pdo->prepare("
            SELECT id, code, quantity
            FROM products
            WHERE id = ?
            FOR UPDATE
        ");

        $stmtStockDec = $pdo->prepare("
            UPDATE products
            SET status = CASE
                    WHEN quantity - ? <= 0 THEN 'SIN_STOCK'
                    WHEN quantity - ? <= 5 THEN 'STOCK_BAJO'
                    ELSE 'CON_STOCK'
                END,
                quantity = quantity - ?,
                updated_at = NOW()
            WHERE id = ?
        ");

        $stmtMove = $pdo->prepare("
            INSERT INTO inventory_movements
                (product_id, type, quantity, reason, created_at, updated_at)
            VALUES
                (?, 'salida', ?, 'ajuste_negativo', NOW(), NOW())
        ");

        foreach ($details as $detail) {
            $productId = intval($detail['product_id']);
            $qty = intval($detail['quantity']);

            $stmtProduct->execute([$productId]);
            $product = $stmtProduct->fetch();

            if (!$product) {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode([
                    "status" => "error",
                    "message" => "Uno de los productos de la compra ya no existe."
                ]);
                exit;
            }

            if (intval($product['quantity']) < $qty) {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode([
                    "status" => "error",
                    "message" => "No se puede anular la compra porque el stock actual de uno de los productos es menor que la cantidad ingresada originalmente."
                ]);
                exit;
            }

            $stmtStockDec->execute([
                $qty,
                $qty,
                $qty,
                $productId
            ]);

            $stmtMove->execute([
                $productId,
                $qty
            ]);

            // Al anular una compra, el inventario disminuye.
            $stockAntes = (int) $product['quantity'];
            $stockDespues = $stockAntes - $qty;
            if ($stockAntes > 5 && $stockDespues <= 5) {
                registrarEventoTelegramSeguro($pdo, 'STOCK_BAJO',
                    'ANULACION-COMPRA-' . $id . '-PRODUCTO-' . $productId,
                    [
                        'codigo' => (string) $product['code'],
                        'stock' => $stockDespues
                    ]
                );
            }
        }

        $stmtDelete = $pdo->prepare("
            UPDATE purchases
            SET deleted_at = NOW(),
                updated_at = NOW()
            WHERE id = ?
        ");
        $stmtDelete->execute([$id]);

        // TELEGRAM [CAMBIO 3]: anulación de compra, clave distinta a venta.
        registrarEventoTelegramSeguro($pdo, 'ANULACION', 'COMPRA-' . $id, [
            'codigo' => $purchase['purchase_code'],
            'estado' => 'COMPRA ANULADA'
        ]);
        $pdo->commit();

        echo json_encode([
            "status" => "ok",
            "message" => "Compra " . $purchase['purchase_code'] . " anulada y stock revertido correctamente."
        ]);
        exit;
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (isset($idemp)) {
        releaseIdempotencyLock($pdo, 'compra', $idemp['key'], $idemp['owner']);
    }
    error_log("Error en compras: " . $e->getMessage());
    http_response_code($e instanceof RuntimeException ? 422 : 500);
    echo json_encode(["status" => "error", "message" => $e instanceof RuntimeException ? $e->getMessage() : "Ocurrió un error interno en el servidor."]);
}
