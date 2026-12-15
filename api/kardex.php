<?php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config/auth_guard.php';
requireAdmin();

require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/config/db.php';

// TELEGRAM [CAMBIO 1]: cargar helper externo a api/
require_once __DIR__ . '/../helpers/telegram.php';

$method = $_SERVER['REQUEST_METHOD'];

if (in_array($method, ['POST', 'DELETE'], true)) {
    validateCSRFToken();
}

try {

    // =====================================================
    // LISTAR MOVIMIENTOS
    // =====================================================

    if ($method === 'GET') {

        $sql = "
            SELECT
                m.id,
                m.type,
                m.quantity,
                m.reason,
                m.created_at,
                p.code AS product_code,
                p.name AS product_name
            FROM inventory_movements m
            INNER JOIN products p
                ON m.product_id = p.id
            WHERE m.deleted_at IS NULL
            ORDER BY m.id DESC
            LIMIT 100
        ";

        $stmt = $pdo->query($sql);

        echo json_encode([
            'status' => 'ok',
            'data'   => $stmt->fetchAll()
        ]);

        exit;
    }


    // =====================================================
    // CREAR MOVIMIENTO MANUAL
    // =====================================================

    if ($method === 'POST') {

        $input = json_decode(
            file_get_contents('php://input'),
            true
        );

        if (!is_array($input)) {

            http_response_code(400);

            echo json_encode([
                'status'  => 'error',
                'message' => 'Datos inválidos.'
            ]);

            exit;
        }


        $productId = intval($input['product_id'] ?? 0);
        $type      = trim($input['type'] ?? '');
        $quantity  = intval($input['quantity'] ?? 0);
        $reason    = trim($input['reason'] ?? '');


        if ($productId <= 0 || $quantity <= 0) {

            http_response_code(422);

            echo json_encode([
                'status'  => 'error',
                'message' => 'Selecciona un producto y una cantidad válida.'
            ]);

            exit;
        }


        if (!in_array($type, ['entrada', 'salida'], true)) {

            http_response_code(422);

            echo json_encode([
                'status'  => 'error',
                'message' => 'Tipo de movimiento inválido.'
            ]);

            exit;
        }


        $razonesEntrada = [
            'stock_inicial',
            'ajuste_positivo'
        ];

        $razonesSalida = [
            'uso_tecnico',
            'ajuste_negativo'
        ];


        if (
            $type === 'entrada' &&
            !in_array($reason, $razonesEntrada, true)
        ) {

            http_response_code(422);

            echo json_encode([
                'status'  => 'error',
                'message' => 'Motivo de entrada inválido.'
            ]);

            exit;
        }


        if (
            $type === 'salida' &&
            !in_array($reason, $razonesSalida, true)
        ) {

            http_response_code(422);

            echo json_encode([
                'status'  => 'error',
                'message' => 'Motivo de salida inválido.'
            ]);

            exit;
        }


        $pdo->beginTransaction();


        // Bloquear producto mientras se ajusta stock
        $stmtProducto = $pdo->prepare("
            SELECT
                id,
                name,
                quantity
            FROM products
            WHERE id = ?
              AND deleted_at IS NULL
            FOR UPDATE
        ");

        $stmtProducto->execute([$productId]);

        $producto = $stmtProducto->fetch();


        if (!$producto) {

            $pdo->rollBack();

            http_response_code(404);

            echo json_encode([
                'status'  => 'error',
                'message' => 'Producto no encontrado.'
            ]);

            exit;
        }


        $stockActual = intval($producto['quantity']);


        if ($type === 'salida' && $quantity > $stockActual) {

            $pdo->rollBack();

            http_response_code(422);

            echo json_encode([
                'status'  => 'error',
                'message' => 'No hay stock suficiente. Stock actual: ' . $stockActual
            ]);

            exit;
        }


        $nuevoStock =
            $type === 'entrada'
                ? $stockActual + $quantity
                : $stockActual - $quantity;


        if ($nuevoStock <= 0) {

            $estado = 'SIN_STOCK';

        } elseif ($nuevoStock <= 5) {

            $estado = 'STOCK_BAJO';

        } else {

            $estado = 'CON_STOCK';
        }


        $stmtUpdate = $pdo->prepare("
            UPDATE products
            SET
                quantity   = ?,
                status     = ?,
                updated_at = NOW()
            WHERE id = ?
        ");

        $stmtUpdate->execute([
            $nuevoStock,
            $estado,
            $productId
        ]);


        $stmtMovimiento = $pdo->prepare("
            INSERT INTO inventory_movements
            (
                product_id,
                type,
                quantity,
                stock_resultante,
                reason,
                reference_id,
                created_at,
                updated_at
            )
            VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");

        $stmtMovimiento->execute([
            $productId,
            $type,
            $quantity,
            $nuevoStock,
            $reason,
            $productId
        ]);

        // TELEGRAM [CAMBIO 2]: notificar movimientos manuales de entrada.
        $movimientoId = (int)$pdo->lastInsertId();
        if ($type === 'entrada') {
            registrarEventoTelegramSeguro($pdo, 'INGRESO_PRODUCTO', 'KARDEX-' . $movimientoId, [
                'codigo' => 'Producto #' . $productId,
                'cantidad' => $quantity,
                'stock' => $nuevoStock
            ]);
        }
        // TELEGRAM: alertar cuando una salida cruza el umbral de 5 unidades.
        if ($type === 'salida' && $stockActual > 5 && $nuevoStock >= 0 && $nuevoStock <= 5) {
            registrarEventoTelegramSeguro($pdo, 'STOCK_BAJO', 'KARDEX-' . $movimientoId, [
                'codigo' => 'Producto #' . $productId,
                'stock' => $nuevoStock
            ]);
        }

        $pdo->commit();


        echo json_encode([
            'status'    => 'ok',
            'message'   => 'Movimiento registrado correctamente.',
            'new_stock' => $nuevoStock
        ]);

        exit;
    }


    http_response_code(405);

    echo json_encode([
        'status'  => 'error',
        'message' => 'Método no permitido.'
    ]);


} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'SmartCell Kardex: ' . $e->getMessage()
    );

    http_response_code(500);

    echo json_encode([
        'status'  => 'error',
        'message' => 'No se pudo procesar el movimiento.'
    ]);
}