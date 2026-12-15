<?php
// api/reparacion_repuestos.php
// Gestión de repuestos (feature/jhon-repuestos-stock).
// Un repuesto es un producto de la categoría 'Repuestos'. Este archivo:
//   - lista los repuestos con su stock y su stock mínimo;
//   - registra repuestos nuevos, entradas y salidas de stock (solo administrador);
//   - registra el consumo de repuestos en una reparación y descuenta el stock;
//   - devuelve al stock un repuesto quitado de una reparación.
// Cada cambio de stock queda en inventory_movements (kardex).

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAuth();
if (currentUserIsWorker()) {
    http_response_code(403);
    echo json_encode([
        'status' => 'error',
        'message' => 'No tienes permisos para acceder a Repuestos.'
    ]);
    exit;
}
require_once __DIR__ . '/config/db.php';

date_default_timezone_set('America/Lima');
$pdo->exec("SET time_zone = '-05:00'");

// Fundas y micas viven en la misma tabla products, como categorías (sin tablas nuevas)
const CATEGORIAS_STOCK = ['Repuestos', 'Fundas', 'Micas'];
const CATEGORIA_REPUESTOS = 'Repuestos';   // categoría por defecto al crear
const CANTIDAD_MAXIMA = 100000;   // tope razonable por movimiento


function placeholdersCategorias(): string
{
    return implode(',', array_fill(0, count(CATEGORIAS_STOCK), '?'));
}

function responder(int $codigo, array $datos): void
{
    http_response_code($codigo);
    echo json_encode($datos);
    exit;
}

function error422(string $mensaje): void
{
    responder(422, ['status' => 'error', 'message' => $mensaje]);
}

// Entero entre $min y CANTIDAD_MAXIMA; rechaza decimales y textos como "2abc"
function enteroValido($valor, string $campo, int $min = 1): int
{
    $numero = filter_var($valor, FILTER_VALIDATE_INT);
    if ($numero === false || $numero < $min) {
        error422("$campo debe ser un número entero" . ($min > 0 ? ' mayor que 0.' : ' de 0 o más.'));
    }
    if ($numero > CANTIDAD_MAXIMA) {
        error422("$campo no puede ser mayor que " . number_format(CANTIDAD_MAXIMA, 0, '.', ',') . '.');
    }
    return $numero;
}

// Mismo criterio de estado que Productos, Ventas y Movimientos
function estadoStock(int $stock): string
{
    if ($stock <= 0) return 'SIN_STOCK';
    if ($stock <= 5) return 'STOCK_BAJO';
    return 'CON_STOCK';
}

// Bloquea el repuesto mientras se cambia su stock
function bloquearRepuesto(PDO $pdo, int $productId): array
{
    $stmt = $pdo->prepare("
        SELECT id, code, name, quantity, cost_price, sale_price
        FROM products
        WHERE id = ? AND category IN (" . placeholdersCategorias() . ") AND deleted_at IS NULL
        FOR UPDATE
    ");
    $stmt->execute(array_merge([$productId], CATEGORIAS_STOCK));
    $repuesto = $stmt->fetch();
    if (!$repuesto) {
        $pdo->rollBack();
        responder(404, ['status' => 'error', 'message' => 'Producto no encontrado.']);
    }
    return $repuesto;
}

// Cambia el stock y deja el movimiento en el kardex
function moverStock(PDO $pdo, array $repuesto, string $tipo, int $cantidad, string $motivo, ?int $referencia): int
{
    $stockActual = (int)$repuesto['quantity'];
    $nuevoStock = $tipo === 'entrada' ? $stockActual + $cantidad : $stockActual - $cantidad;

    $pdo->prepare("UPDATE products SET quantity = ?, status = ?, updated_at = NOW() WHERE id = ?")
        ->execute([$nuevoStock, estadoStock($nuevoStock), $repuesto['id']]);

    $pdo->prepare("
        INSERT INTO inventory_movements
            (product_id, type, quantity, stock_resultante, reason, reference_id, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
    ")->execute([$repuesto['id'], $tipo, $cantidad, $nuevoStock, $motivo, $referencia]);

    return $nuevoStock;
}

// Orden activa; si no se puede modificar (entregada o anulada), se avisa
function buscarOrden(PDO $pdo, int $repairId, bool $bloquear = false): array
{
    $stmt = $pdo->prepare("
        SELECT id, repair_code, status
        FROM device_repairs
        WHERE id = ? AND deleted_at IS NULL" . ($bloquear ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$repairId]);
    $orden = $stmt->fetch();
    if (!$orden) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        responder(404, ['status' => 'error', 'message' => 'Orden de reparación no encontrada.']);
    }
    if (in_array($orden['status'], ['entregado', 'anulado'], true)) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error422("La orden ya fue {$orden['status']}: no se le pueden agregar repuestos.");
    }
    return $orden;
}

function repuestosDeOrden(PDO $pdo, int $repairId, bool $verCosto): array
{
    $stmt = $pdo->prepare("
        SELECT rp.id, rp.product_id, rp.quantity, rp.unit_price, rp.unit_cost, rp.created_at,
               p.code, p.name, u.name AS user_name
        FROM repair_parts rp
        INNER JOIN products p ON p.id = rp.product_id
        LEFT JOIN users u ON u.id = rp.user_id
        WHERE rp.repair_id = ? AND rp.deleted_at IS NULL
        ORDER BY rp.id
    ");
    $stmt->execute([$repairId]);
    $filas = $stmt->fetchAll();
    if (!$verCosto) {
        foreach ($filas as &$fila) unset($fila['unit_cost']);
    }
    return $filas;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$esAdmin = currentUserIsAdmin();

try {
    // =====================================================
    // CONSULTAS
    // =====================================================
    if ($method === 'GET') {
        $accion = $_GET['action'] ?? 'repuestos';

        // Lista de repuestos con stock, mínimo y aviso de stock bajo
        if ($accion === 'repuestos') {
            $columnas = 'id, code, name, category, quantity, min_stock, sale_price, image_url' . ($esAdmin ? ', cost_price' : '');
            $stmt = $pdo->prepare("
                SELECT $columnas
                FROM products
                WHERE category IN (" . placeholdersCategorias() . ") AND deleted_at IS NULL
                ORDER BY name
            ");
            $stmt->execute(CATEGORIAS_STOCK);
            $repuestos = $stmt->fetchAll();
            foreach ($repuestos as &$r) {
                $r['bajo'] = $r['min_stock'] !== null && (int)$r['quantity'] <= (int)$r['min_stock'];
            }
            responder(200, ['status' => 'ok', 'data' => $repuestos]);
        }

        // Órdenes que aún pueden recibir repuestos (no entregadas ni anuladas)
        if ($accion === 'ordenes') {
            $stmt = $pdo->query("
                SELECT r.id, r.repair_code, r.status, r.device_type, r.device_description, TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS client_name
                FROM device_repairs r
                LEFT JOIN clients c ON c.id = r.client_id
                WHERE r.deleted_at IS NULL AND r.status NOT IN ('entregado', 'anulado')
                ORDER BY r.id DESC
                LIMIT 300
            ");
            responder(200, ['status' => 'ok', 'data' => $stmt->fetchAll()]);
        }

        // Orden (por id o por código del comprobante) con sus repuestos usados
        if ($accion === 'orden') {
            $codigo = strtoupper(trim((string)($_GET['code'] ?? '')));
            if ($codigo !== '') {
                $stmt = $pdo->prepare("SELECT id FROM device_repairs WHERE repair_code = ? AND deleted_at IS NULL LIMIT 1");
                $stmt->execute([$codigo]);
                $repairId = (int)$stmt->fetchColumn();
            } else {
                $repairId = (int)($_GET['repair_id'] ?? 0);
            }
            if ($repairId <= 0) {
                responder(404, ['status' => 'error', 'message' => 'Orden de reparación no encontrada.']);
            }

            $stmt = $pdo->prepare("
                SELECT r.id, r.repair_code, r.status, r.device_type, r.device_description,
                       r.fault_description, r.total_amount, TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS client_name, t.name AS technician_name
                FROM device_repairs r
                LEFT JOIN clients c ON c.id = r.client_id
                LEFT JOIN technicians t ON t.id = r.technician_id
                WHERE r.id = ? AND r.deleted_at IS NULL
            ");
            $stmt->execute([$repairId]);
            $orden = $stmt->fetch();
            if (!$orden) {
                responder(404, ['status' => 'error', 'message' => 'Orden de reparación no encontrada.']);
            }

            $repuestos = repuestosDeOrden($pdo, $repairId, $esAdmin);

            // Auditoría: repuestos quitados de esta orden, quién los agregó y quién los quitó
            $stmt = $pdo->prepare("
                SELECT rp.id, rp.quantity, rp.created_at, rp.deleted_at, p.code, p.name,
                       ua.name AS user_name, uq.name AS removed_by_name
                FROM repair_parts rp
                INNER JOIN products p ON p.id = rp.product_id
                LEFT JOIN users ua ON ua.id = rp.user_id
                LEFT JOIN users uq ON uq.id = rp.removed_by
                WHERE rp.repair_id = ? AND rp.deleted_at IS NOT NULL
                ORDER BY rp.deleted_at DESC
            ");
            $stmt->execute([$repairId]);
            $quitados = $stmt->fetchAll();
            $subtotal = 0;
            foreach ($repuestos as $r) $subtotal += (int)$r['quantity'] * (float)$r['unit_price'];

            responder(200, ['status' => 'ok', 'data' => [
                'orden'     => $orden,
                'repuestos' => $repuestos,
                'quitados'  => $quitados,
                'subtotal'  => round($subtotal, 2)
            ]]);
        }

        // Repuestos que siguen descontados en órdenes eliminadas (solo administrador)
        if ($accion === 'huerfanos') {
            if (!$esAdmin) {
                responder(403, ['status' => 'error', 'message' => 'No tienes permisos de administrador.']);
            }
            $stmt = $pdo->query("
                SELECT rp.id, rp.quantity, rp.unit_price, rp.created_at, p.code, p.name,
                       r.repair_code, r.status, r.deleted_at AS orden_eliminada
                FROM repair_parts rp
                INNER JOIN device_repairs r ON r.id = rp.repair_id
                INNER JOIN products p ON p.id = rp.product_id
                WHERE rp.deleted_at IS NULL AND r.deleted_at IS NOT NULL
                ORDER BY r.deleted_at DESC, rp.id
            ");
            responder(200, ['status' => 'ok', 'data' => $stmt->fetchAll()]);
        }

        // Últimos movimientos de repuestos (kardex filtrado)
        if ($accion === 'movimientos') {
            $productId = (int)($_GET['product_id'] ?? 0);
            $sql = "
                SELECT m.id, m.type, m.quantity, m.stock_resultante, m.reason, m.reference_id, m.created_at,
                       p.code, p.name, r.repair_code
                FROM inventory_movements m
                INNER JOIN products p ON p.id = m.product_id
                -- uso_tecnico: repuesto usado en esa orden; ajuste_positivo con referencia: devuelto de esa orden
                LEFT JOIN device_repairs r ON r.id = m.reference_id
                    AND m.reason IN ('uso_tecnico', 'ajuste_positivo')
                WHERE p.category IN (" . placeholdersCategorias() . ") AND m.deleted_at IS NULL" .
                ($productId > 0 ? ' AND m.product_id = ?' : '') . "
                ORDER BY m.id DESC
                LIMIT 200
            ";
            $params = CATEGORIAS_STOCK;
            if ($productId > 0) $params[] = $productId;
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            responder(200, ['status' => 'ok', 'data' => $stmt->fetchAll()]);
        }

        error422('Acción no válida.');
    }

    if ($method !== 'POST') {
        responder(405, ['status' => 'error', 'message' => 'Método no permitido.']);
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) error422('JSON inválido.');
    $accion = (string)($input['action'] ?? '');

    // Acciones de inventario: solo administrador
    if (in_array($accion, ['crear', 'entrada', 'salida', 'minimo'], true) && !$esAdmin) {
        responder(403, ['status' => 'error', 'message' => 'No tienes permisos de administrador.']);
    }

    // =====================================================
    // REGISTRAR UN REPUESTO NUEVO
    // =====================================================
    if ($accion === 'crear') {
        $nombre    = trim((string)($input['name'] ?? ''));
        $codigo    = strtoupper(trim((string)($input['code'] ?? '')));
        $cantidad  = enteroValido($input['quantity'] ?? 0, 'El stock inicial', 0);
        $costo     = max(0, (float)($input['cost_price'] ?? 0));
        $venta     = (float)($input['sale_price'] ?? 0);
        $categoria = (string)($input['category'] ?? CATEGORIA_REPUESTOS);
        if (!in_array($categoria, CATEGORIAS_STOCK, true)) error422('Categoría no válida.');
        $minimo    = ($input['min_stock'] ?? '') === '' || $input['min_stock'] === null ? null : enteroValido($input['min_stock'], 'El stock mínimo', 0);

        if ($nombre === '' || mb_strlen($nombre) > 255) error422('Escribe el nombre del repuesto.');
        if (preg_match('/[<>]/', $nombre . $codigo)) error422('El nombre y el código no pueden contener los signos < o >.');
        if ($costo > 9999999 || $venta > 9999999) error422('El precio es demasiado alto.');
        if ($venta <= 0) error422('El precio de venta debe ser mayor que 0.');
        if (mb_strlen($codigo) > 255) error422('El código es demasiado largo.');

        $pdo->beginTransaction();

        if ($codigo === '') {
            // Mismo correlativo PRD-00001 que Productos
            $ultimo = $pdo->query("SELECT code FROM products WHERE code REGEXP '^PRD-[0-9]{5}$' ORDER BY CAST(SUBSTRING(code, 5) AS UNSIGNED) DESC LIMIT 1")->fetchColumn();
            $codigo = sprintf('PRD-%05d', $ultimo ? ((int)substr($ultimo, 4) + 1) : 1);
        } else {
            $stmt = $pdo->prepare("SELECT name, deleted_at FROM products WHERE code = ? LIMIT 1");
            $stmt->execute([$codigo]);
            $existe = $stmt->fetch();
            if ($existe) {
                $pdo->rollBack();
                error422($existe['deleted_at']
                    ? "El código $codigo pertenece a un producto eliminado. Usa otro código."
                    : "El código $codigo ya está registrado ({$existe['name']}).");
            }
        }

        $pdo->prepare("
            INSERT INTO products (code, name, category, quantity, min_stock, cost_price, sale_price, status, created_at, updated_at)
            VALUES (?, ?, ?, 0, ?, ?, ?, 'SIN_STOCK', NOW(), NOW())
        ")->execute([$codigo, $nombre, $categoria, $minimo, $costo, $venta]);
        $productId = (int)$pdo->lastInsertId();

        if ($cantidad > 0) {
            moverStock($pdo, ['id' => $productId, 'quantity' => 0], 'entrada', $cantidad, 'stock_inicial', null);
        }

        $pdo->commit();
        responder(200, ['status' => 'ok', 'message' => 'Repuesto registrado.', 'id' => $productId, 'code' => $codigo]);
    }

    // =====================================================
    // ENTRADA / SALIDA MANUAL DE STOCK
    // =====================================================
    if ($accion === 'entrada' || $accion === 'salida') {
        $productId = (int)($input['product_id'] ?? 0);
        $cantidad  = enteroValido($input['quantity'] ?? null, 'La cantidad');
        $motivo    = (string)($input['reason'] ?? '');
        $permitidos = $accion === 'entrada' ? ['stock_inicial', 'ajuste_positivo'] : ['ajuste_negativo'];

        if ($productId <= 0) error422('Elige un repuesto.');
        if (!in_array($motivo, $permitidos, true)) error422('Motivo no válido.');

        $pdo->beginTransaction();
        $repuesto = bloquearRepuesto($pdo, $productId);
        if ($accion === 'salida' && $cantidad > (int)$repuesto['quantity']) {
            $pdo->rollBack();
            error422('No hay stock suficiente. Stock actual: ' . (int)$repuesto['quantity']);
        }
        $nuevo = moverStock($pdo, $repuesto, $accion, $cantidad, $motivo, null);
        $pdo->commit();
        responder(200, ['status' => 'ok', 'message' => 'Stock actualizado.', 'stock' => $nuevo]);
    }

    // =====================================================
    // STOCK MÍNIMO
    // =====================================================
    if ($accion === 'minimo') {
        $productId = (int)($input['product_id'] ?? 0);
        $minimo = ($input['min_stock'] ?? '') === '' || $input['min_stock'] === null ? null : enteroValido($input['min_stock'], 'El stock mínimo', 0);
        $stmt = $pdo->prepare("UPDATE products SET min_stock = ?, updated_at = NOW() WHERE id = ? AND category IN (" . placeholdersCategorias() . ") AND deleted_at IS NULL");
        $stmt->execute(array_merge([$minimo, $productId], CATEGORIAS_STOCK));
        if ($stmt->rowCount() === 0) {
            responder(404, ['status' => 'error', 'message' => 'Producto no encontrado.']);
        }
        responder(200, ['status' => 'ok', 'message' => 'Stock mínimo guardado.']);
    }

    // =====================================================
    // USAR UN REPUESTO EN UNA REPARACIÓN (descuenta stock)
    // =====================================================
    if ($accion === 'usar') {
        $repairId  = (int)($input['repair_id'] ?? 0);
        $productId = (int)($input['product_id'] ?? 0);
        if ($repairId <= 0 || $productId <= 0) error422('Elige la orden y el repuesto.');
        $cantidad  = enteroValido($input['quantity'] ?? null, 'La cantidad');

        $pdo->beginTransaction();
        $orden = buscarOrden($pdo, $repairId, true);
        $repuesto = bloquearRepuesto($pdo, $productId);
        if ($cantidad > (int)$repuesto['quantity']) {
            $pdo->rollBack();
            error422("No hay stock suficiente de {$repuesto['name']}. Stock actual: " . (int)$repuesto['quantity']);
        }

        $pdo->prepare("
            INSERT INTO repair_parts (repair_id, product_id, quantity, unit_cost, unit_price, user_id, created_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ")->execute([$repairId, $productId, $cantidad, $repuesto['cost_price'], $repuesto['sale_price'], $_SESSION['user_id'] ?? null]);

        $nuevo = moverStock($pdo, $repuesto, 'salida', $cantidad, 'uso_tecnico', $repairId);
        $pdo->commit();
        responder(200, ['status' => 'ok', 'message' => 'Repuesto agregado a la orden.', 'stock' => $nuevo]);
    }

    // =====================================================
    // QUITAR UN REPUESTO DE UNA REPARACIÓN (vuelve al stock)
    // =====================================================
    if ($accion === 'quitar') {
        $partId = (int)($input['part_id'] ?? 0);
        if ($partId <= 0) error422('Repuesto de la orden no válido.');

        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT id, repair_id, product_id, quantity FROM repair_parts WHERE id = ? AND deleted_at IS NULL FOR UPDATE");
        $stmt->execute([$partId]);
        $uso = $stmt->fetch();
        if (!$uso) {
            $pdo->rollBack();
            responder(404, ['status' => 'error', 'message' => 'Ese repuesto ya no está en la orden.']);
        }
        // La orden puede estar eliminada: en ese caso solo el administrador devuelve sus repuestos al stock
        $stmt = $pdo->prepare("SELECT id, status, deleted_at FROM device_repairs WHERE id = ? FOR UPDATE");
        $stmt->execute([(int)$uso['repair_id']]);
        $orden = $stmt->fetch();
        $ordenEliminada = !$orden || $orden['deleted_at'] !== null;
        if ($ordenEliminada && !$esAdmin) {
            $pdo->rollBack();
            responder(403, ['status' => 'error', 'message' => 'La orden fue eliminada: solo el administrador puede devolver sus repuestos al stock.']);
        }
        if (!$ordenEliminada && in_array($orden['status'], ['entregado', 'anulado'], true)) {
            $pdo->rollBack();
            error422("La orden ya fue {$orden['status']}: no se pueden quitar repuestos.");
        }

        $stmt = $pdo->prepare("SELECT id, code, name, quantity, cost_price, sale_price FROM products WHERE id = ? FOR UPDATE");
        $stmt->execute([$uso['product_id']]);
        $repuesto = $stmt->fetch();

        $pdo->prepare("UPDATE repair_parts SET deleted_at = NOW(), removed_by = ? WHERE id = ?")
            ->execute([$_SESSION['user_id'] ?? null, $partId]);
        $nuevo = moverStock($pdo, $repuesto, 'entrada', (int)$uso['quantity'], 'ajuste_positivo', (int)$uso['repair_id']);
        $pdo->commit();
        responder(200, ['status' => 'ok', 'message' => 'Repuesto devuelto al stock.', 'stock' => $nuevo]);
    }

    error422('Acción no válida.');

} catch (Throwable $e) {
    try {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    } catch (Throwable $ignorado) {
        // La conexión ya no existe: no hay nada que revertir desde aquí
    }
    error_log('reparacion_repuestos: ' . $e->getMessage());
    $mensaje = 'Error del servidor al procesar repuestos.';
    if ($e instanceof PDOException && ($e->errorInfo[1] ?? null) == 1062) {
        $mensaje = 'Ese código ya está registrado. Vuelve a intentarlo o usa otro código.';
    } elseif ($e instanceof PDOException && in_array($e->errorInfo[1] ?? null, [2006, 2013], true)) {
        $mensaje = 'Se perdió la conexión con la base de datos. Revisa que MySQL siga encendido e inténtalo de nuevo.';
    }
    responder(500, ['status' => 'error', 'message' => $mensaje]);
}
