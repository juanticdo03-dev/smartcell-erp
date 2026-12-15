<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAdminForMethods(['POST', 'PUT', 'DELETE']);
require_once __DIR__ . '/../helpers/security.php';
require_once 'config/db.php';

// TELEGRAM [CAMBIO 1]: cargar helper externo a api/
require_once __DIR__ . '/../helpers/telegram.php';

$method = $_SERVER['REQUEST_METHOD'];

if (in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
    validateCSRFToken();
}

try {
    if ($method === 'GET') {
        
        $userRole = strtolower((string)($_SESSION['user_role'] ?? 'user'));

        $isAdmin = currentUserIsAdmin();

        if($isAdmin){
        $stmt = $pdo->query("SELECT id, code, name, category, quantity, cost_price, sale_price, min_stock, image_url, status
                             FROM products
                             WHERE deleted_at IS NULL
                             ORDER BY id DESC");
        } else {
            $stmt = $pdo->query("SELECT id, code, name, category, quantity, sale_price, min_stock, image_url, status
                                 FROM products
                                 WHERE deleted_at IS NULL
                                 ORDER BY id DESC");
        }
        echo json_encode(["status" => "ok", "data" => $stmt->fetchAll()]);
        exit;
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "JSON inválido."]);
            exit;
        }

        $name      = trim($input['name'] ?? '');
        $code      = trim($input['code'] ?? '');
        $category  = trim($input['category'] ?? 'Repuestos');
        $quantity  = max(0, intval($input['quantity'] ?? 0));
        $salePrice = floatval($input['sale_price'] ?? 0.00);
        $costPrice = max(0, floatval($input['cost_price'] ?? 0.00));
        $imageUrl  = trim($input['image_url'] ?? '');

        $categoriasPermitidas = [
            'Celulares',
            'Computadoras/Laptops',
            'Accesorios',
            'Repuestos',
            'Fundas',
            'Micas',
            'Otros'
        ];

        if (!in_array($category, $categoriasPermitidas, true)) {
            $category = 'Otros';
        }

        if ($imageUrl !== '') {
            $urlValida = filter_var($imageUrl, FILTER_VALIDATE_URL);
            $scheme = strtolower(parse_url($imageUrl, PHP_URL_SCHEME) ?? '');

            if (!$urlValida || !in_array($scheme, ['http', 'https'], true)) {
                http_response_code(422);
                echo json_encode([
                    "status" => "error",
                    "message" => "La URL de imagen no es válida."
                ]);
                exit;
            }
        }

        if (empty($name) || $salePrice <= 0) {
            http_response_code(422);
            echo json_encode(["status" => "error", "message" => "Nombre y precio de venta válido son obligatorios."]);
            exit;
        }

        // Generación correlativa secuencial PRD-00001 idéntica a ProductController
        if (empty($code)) {
            $stmtLast = $pdo->query("SELECT code FROM products WHERE code REGEXP '^PRD-[0-9]{5}$' ORDER BY CAST(SUBSTRING(code, 5) AS UNSIGNED) DESC LIMIT 1");
            $lastCode = $stmtLast->fetchColumn();
            $nextNumber = $lastCode ? ((int)substr($lastCode, 4) + 1) : 1;
            $code = sprintf('PRD-%05d', $nextNumber);
        }

        $status = ($quantity <= 0) ? 'SIN_STOCK' : (($quantity <= 5) ? 'STOCK_BAJO' : 'CON_STOCK');

        // TELEGRAM [CAMBIO 2]: transacción con el alta del producto.
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("INSERT INTO products (code, name, category, quantity, cost_price, sale_price, image_url, status, created_at, updated_at)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
        $stmt->execute([$code, $name, $category, $quantity, $costPrice, $salePrice, $imageUrl ?: null, $status]);

        $productId = (int)$pdo->lastInsertId();

        // Registrar movimiento inicial en Kardex si el producto nace con stock
        if ($quantity > 0) {
            $stmtKardex = $pdo->prepare(
                "INSERT INTO inventory_movements
                    (product_id, type, quantity, stock_resultante, reason, reference_id, created_at, updated_at)
                 VALUES (?, 'entrada', ?, ?, 'stock_inicial', ?, NOW(), NOW())"
            );
            $stmtKardex->execute([$productId, $quantity, $quantity, $productId]);
        }

        registrarEventoTelegramSeguro($pdo, 'INGRESO_PRODUCTO', $productId, [
            'codigo' => $code,
            'cantidad' => $quantity
        ]);
        // TELEGRAM: aviso inicial si el producto nace con stock bajo.
        if ($quantity >= 0 && $quantity <= 5) {
            registrarEventoTelegramSeguro($pdo, 'STOCK_BAJO', 'ALTA-' . $productId, [
                'codigo' => $code,
                'stock' => $quantity
            ]);
        }
        $pdo->commit();

        echo json_encode(["status" => "ok", "message" => "Producto registrado exitosamente.", "code" => $code]);
        exit;
    }

    if ($method === 'PUT') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "JSON inválido."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $id = intval($input['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "ID de producto inválido."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $name      = trim($input['name'] ?? '');
        $category  = trim($input['category'] ?? '');
        $costPrice = floatval($input['cost_price'] ?? 0);
        $salePrice = floatval($input['sale_price'] ?? 0);
        $minStock  = isset($input['min_stock']) && $input['min_stock'] !== '' && $input['min_stock'] !== null
            ? max(0, intval($input['min_stock']))
            : null;

        if (empty($name)) {
            http_response_code(422);
            echo json_encode(["status" => "error", "message" => "El nombre del producto es obligatorio."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($salePrice < 0 || $costPrice < 0) {
            http_response_code(422);
            echo json_encode(["status" => "error", "message" => "Los precios no pueden ser negativos."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Verificar que el producto exista y no esté eliminado (bloqueado hasta terminar, para el historial)
        $pdo->beginTransaction();
        $stmtCheck = $pdo->prepare("SELECT id, cost_price, sale_price FROM products WHERE id = ? AND deleted_at IS NULL FOR UPDATE");
        $stmtCheck->execute([$id]);
        $actual = $stmtCheck->fetch();
        if (!$actual) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(["status" => "error", "message" => "El producto no existe o fue eliminado."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmtUpd = $pdo->prepare(
            "UPDATE products
             SET name = ?,
                 category = ?,
                 cost_price = ?,
                 sale_price = ?,
                 min_stock = ?,
                 updated_at = NOW()
             WHERE id = ? AND deleted_at IS NULL"
        );
        $stmtUpd->execute([$name, $category ?: 'General', $costPrice, $salePrice, $minStock, $id]);

        // Historial de precios (feature/productos-editar-precio): solo si cambió el costo o el precio de venta.
        // Si falta la tabla (migración 2026_11_20_product_price_history.sql sin correr) se guarda igual sin historial.
        $costoAnterior = round((float) $actual['cost_price'], 2);
        $ventaAnterior = round((float) $actual['sale_price'], 2);
        $costoNuevo    = round($costPrice, 2);
        $ventaNueva    = round($salePrice, 2);
        if ($costoAnterior !== $costoNuevo || $ventaAnterior !== $ventaNueva) {
            try {
                $stmtHist = $pdo->prepare(
                    "INSERT INTO product_price_history (product_id, old_cost, new_cost, old_sale, new_sale, user_id, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, NOW())"
                );
                $stmtHist->execute([$id, $costoAnterior, $costoNuevo, $ventaAnterior, $ventaNueva, $_SESSION['user_id'] ?? null]);
            } catch (PDOException $eHist) {
                if (($eHist->errorInfo[1] ?? null) != 1146) {
                    throw $eHist;
                }
                error_log('productos PUT: falta la tabla product_price_history, se guarda sin historial.');
            }
        }

        $pdo->commit();

        echo json_encode([
            "status"  => "ok",
            "message" => "Producto actualizado exitosamente."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'DELETE') {
        $id = intval($_GET['id'] ?? 0);
        $stmt = $pdo->prepare("UPDATE products SET deleted_at = NOW() WHERE id = ?");
        $stmt->execute([$id]);
        echo json_encode(["status" => "ok", "message" => "Producto eliminado correctamente."]);
        exit;
    }
} catch (Throwable $e) {
    // La cola Telegram no interrumpe el alta: el wrapper maneja errores.
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log("Error en productos: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Ocurrió un error interno en el servidor."]);
}