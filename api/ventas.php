<?php
/**
 * api/ventas.php — Módulo Completo de Ventas
 * Sistema: SmartCell ERP
 */

ob_start();
header('Content-Type: application/json; charset=utf-8');

register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        ob_clean();
        if (!headers_sent()) http_response_code(500);
        echo json_encode([
            "status" => "error",
            "message" => "Error interno en el servidor (PHP): " . $error['message']
        ]);
        exit;
    }
});

// Cargar dependencias de configuración e idempotencia
require_once __DIR__ . '/config/auth_guard.php';
requireAuth();
require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/config/db.php';

// Zona horaria explícita
date_default_timezone_set('America/Lima');
if (isset($pdo) && $pdo instanceof PDO) {
    $pdo->exec("SET time_zone = '-05:00'");
}

require_once __DIR__ . '/config/devoluciones.php';
if (file_exists(__DIR__ . '/config/idempotency.php')) require_once __DIR__ . '/config/idempotency.php';
require_once __DIR__ . '/config/vouchers.php';

// TELEGRAM [CAMBIO 1]: cargar helper externo a api/
require_once __DIR__ . '/../helpers/telegram.php';

$method = $_SERVER['REQUEST_METHOD'];
requireAdminForMethods(['DELETE']);

// Validación CSRF obligatoria para operaciones de escritura
if (in_array($method, ['POST', 'DELETE'], true)) {
    validateCSRFToken();
}

$archivosMovidos = [];
$ventaConfirmada = false;
$idemp = null;

try {
    // ════════════════════════════════════════════════════════════════
    // GET — Listado General y Detalle individual para Ticket
    // ════════════════════════════════════════════════════════════════
    if ($method === 'GET') {
        $id = intval($_GET['id'] ?? 0);

        // Detalle individual de un comprobante
        if ($id > 0) {
            $stmtVenta = $pdo->prepare("
                SELECT s.id, s.sale_code, s.sale_date, s.total_amount, s.created_at,
                       s.document_type, s.serie, s.numero, s.customer_doc, s.customer_name,
                       s.sunat_status, s.pdf_sunat_url,
                       TRIM(CONCAT(COALESCE(c.first_name,''),' ',COALESCE(c.last_name,''))) AS client_name,
                       c.dni AS client_dni, c.phone AS client_phone,
                       s.payment_method, s.subtotal_amount, s.discount_amount, v.code AS voucher_code
                FROM sales s
                LEFT JOIN clients c ON s.client_id = c.id
                LEFT JOIN vouchers v ON s.voucher_id = v.id
                WHERE s.id = ? AND s.deleted_at IS NULL LIMIT 1");
            $stmtVenta->execute([$id]);
            $venta = $stmtVenta->fetch();

            if (!$venta) {
                ob_clean();
                http_response_code(404);
                echo json_encode(["status" => "error", "message" => "Comprobante no encontrado."]);
                exit;
            }

            $stmtItems = $pdo->prepare("
                SELECT d.id, d.quantity, d.unit_price, d.unit_cost, d.line_total, p.name AS product_name
                FROM sale_details d
                INNER JOIN products p ON d.product_id = p.id
                WHERE d.sale_id = ? ORDER BY d.id ASC");
            $stmtItems->execute([$id]);

            $stmtFotos = $pdo->prepare("SELECT id, image_path FROM sale_images WHERE sale_id = ? ORDER BY id ASC");
            $stmtFotos->execute([$id]);

            ob_clean();
            echo json_encode([
                "status" => "ok",
                "venta"  => $venta,
                "items"  => $stmtItems->fetchAll(),
                "fotos"  => $stmtFotos->fetchAll()
            ]);
            exit;
        }

        // Listado general para la tabla principal
        $stmt = $pdo->query("
            SELECT s.id, s.sale_code, s.sale_date, s.total_amount, s.created_at,
                   s.document_type, s.serie, s.numero, s.sunat_status, s.pdf_sunat_url,
                   TRIM(CONCAT(COALESCE(c.first_name,''),' ',COALESCE(c.last_name,''))) AS client_name,
                   c.dni AS client_dni,
                   (SELECT COUNT(*) FROM sale_details d WHERE d.sale_id = s.id) AS total_items
            FROM sales s
            LEFT JOIN clients c ON s.client_id = c.id
            WHERE s.deleted_at IS NULL
            ORDER BY s.id DESC
            LIMIT 100
        ");
        $ventas = $stmt->fetchAll();

        ob_clean();
        echo json_encode([
            "status" => "ok",
            "data"   => $ventas,
            "ventas" => $ventas
        ]);
        exit;
    }

    // ════════════════════════════════════════════════════════════════
    // POST — Registrar Nueva Venta
    // ════════════════════════════════════════════════════════════════
    if ($method === 'POST') {
        if (isset($_POST['payload'])) {
            $input = json_decode($_POST['payload'], true);
        } else {
            $input = json_decode(file_get_contents('php://input'), true);
        }

        if (!is_array($input)) {
            throw new RuntimeException("Formato de datos no válido.");
        }

        $clientId = !empty($input['client_id']) ? intval($input['client_id']) : null;
        $items    = $input['items'] ?? [];

        // POS: método de pago y vale (opcional)
        $metodosPermitidos = ['efectivo', 'tarjeta', 'plin', 'transferencia'];
        $paymentMethod = strtolower(trim((string) ($input['payment_method'] ?? 'efectivo')));
        if (!in_array($paymentMethod, $metodosPermitidos, true)) {
            throw new RuntimeException("Método de pago no válido.");
        }
        if (isset($input['voucher_code']) && !is_string($input['voucher_code'])) {
            throw new RuntimeException("Solo se permite un vale por venta.");
        }
        $voucherCode = trim((string) ($input['voucher_code'] ?? ''));

        // Número de operación de Plin (opcional)
        if (isset($input['operation_number']) && !is_string($input['operation_number'])) {
            throw new RuntimeException("Número de operación no válido.");
        }

        $operationNumber = trim((string) ($input['operation_number'] ?? ''));

        if(strlen($operationNumber) > 100) {
            throw new RuntimeException("Número de operación demasiado largo (máx. 100 caracteres).");
        }

        if (!$clientId) {
            throw new RuntimeException("Debe seleccionar un cliente.");
        }

        if (empty($items) || !is_array($items)) {
            throw new RuntimeException("Debe agregar al menos un producto a la venta.");
        }

        // Agrupar ítems por ID para evitar stock negativo por productos repetidos
        $itemsAgrupados = [];
        foreach ($items as $item) {
            $pid = filter_var($item['product_id'] ?? 0, FILTER_VALIDATE_INT);
            $qty = filter_var($item['quantity']   ?? 0, FILTER_VALIDATE_INT);
            if (!$pid || $pid <= 0) {
                throw new RuntimeException("Producto no válido en la venta.");
            }
            if (!$qty || $qty <= 0) {
                throw new RuntimeException("La cantidad debe ser un número entero mayor a 0.");
            }
            $itemsAgrupados[$pid] = ($itemsAgrupados[$pid] ?? 0) + $qty;
        }
        if (empty($itemsAgrupados)) {
            throw new RuntimeException("Los productos o cantidades enviadas no son válidos.");
        }

        // Tipo de comprobante y datos del cliente
        $docType  = $input['document_type'] ?? 'nota_venta';
        $custDoc  = trim($input['customer_doc']  ?? '');
        $custName = trim($input['customer_name'] ?? '');

        if (!in_array($docType, ['nota_venta', 'boleta', 'factura'], true)) {
            throw new RuntimeException("Tipo de comprobante no válido.");
        }
        if ($docType === 'factura' && (!preg_match('/^\d{11}$/', $custDoc) || $custName === '')) {
            throw new RuntimeException("La factura requiere RUC (11 dígitos) y Razón Social.");
        }

        // Control de Idempotencia
        if (function_exists('handleIdempotencyStart')) {
            $idemp = handleIdempotencyStart($pdo, 'venta', $input, 30);
        }

        // ── Bloqueo por caja cerrada ──
        $stmtCajaAbierta = $pdo->query("SELECT id FROM cash_registers WHERE status = 'open' ORDER BY id DESC LIMIT 1");
        if (!$stmtCajaAbierta->fetch()) {
            throw new RuntimeException("No hay un turno de caja abierto. Abre caja antes de registrar ventas.");
        }

        // Procesamiento de evidencias fotográficas opcionales
        $fotos = [];
        $maxFotos = 10;
        $maxBytes = 5 * 1024 * 1024;

        if (isset($_FILES['fotos']) && is_array($_FILES['fotos']['name'])) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $tiposPermitidos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

            foreach ($_FILES['fotos']['name'] as $i => $nombre) {
                $error = $_FILES['fotos']['error'][$i];
                if ($error === UPLOAD_ERR_NO_FILE) continue;
                if ($error !== UPLOAD_ERR_OK) throw new RuntimeException("Error en la subida de una de las imágenes.");
                if (count($fotos) >= $maxFotos) throw new RuntimeException("Se superó el límite de $maxFotos fotografías.");
                if ($_FILES['fotos']['size'][$i] > $maxBytes) throw new RuntimeException("Cada archivo de imagen debe pesar menos de 5 MB.");

                $mime = $finfo->file($_FILES['fotos']['tmp_name'][$i]);
                if (!isset($tiposPermitidos[$mime])) throw new RuntimeException("Formato no permitido. Solo se aceptan JPG, PNG, WEBP o GIF.");

                $fotos[] = ['tmp_name' => $_FILES['fotos']['tmp_name'][$i], 'extension' => $tiposPermitidos[$mime]];
            }
        }

        $directorioFotos = __DIR__ . '/../uploads/ventas/';
        if (!empty($fotos) && !is_dir($directorioFotos) && !mkdir($directorioFotos, 0755, true)) {
            throw new RuntimeException("No se pudo habilitar el directorio de almacenamiento de imágenes.");
        }

        // TRANSACCIÓN BASE DE DATOS
        $pdo->beginTransaction();

        $totalAmount = 0.00;
        $productosData = [];

        // Bloqueo FOR UPDATE para garantizar stock real durante concurrencia
        $stmtCheck = $pdo->prepare("SELECT id, code, name, quantity, sale_price, cost_price FROM products WHERE id = ? FOR UPDATE");

        foreach ($itemsAgrupados as $pid => $qty) {
            $stmtCheck->execute([$pid]);
            $prod = $stmtCheck->fetch();

            if (!$prod) throw new RuntimeException("El producto ID $pid no existe en el catálogo.");
            if ($prod['quantity'] < $qty) {
                throw new RuntimeException("Stock insuficiente para '{$prod['name']}'. Disponible: {$prod['quantity']}, Solicitado: $qty.");
            }

            $productosData[$pid] = [
                'precio'       => (float) $prod['sale_price'],
                'costo'        => (float) $prod['cost_price'],
                'stock_previo' => (int) $prod['quantity'],
                'qty'          => $qty,
                'codigo'       => $prod['code'],
                'nombre'       => $prod['name']
            ];

            $totalAmount += round($qty * $productosData[$pid]['precio'], 2);
        }

        // Cliente válido
        $stmtCli = $pdo->prepare("SELECT id FROM clients WHERE id = ? AND deleted_at IS NULL");
        $stmtCli->execute([$clientId]);
        if (!$stmtCli->fetch()) {
            throw new RuntimeException("El cliente seleccionado no existe.");
        }

        // Vale (se valida otra vez aquí, con bloqueo de fila, dentro de la transacción)
        $subtotalAmount = round($totalAmount, 2);
        $discountAmount = 0.00;
        $voucherId      = null;
        if ($voucherCode !== '') {
            $rv = consumirVale($pdo, $voucherCode, $subtotalAmount);
            $voucherId      = $rv['voucher_id'];
            $discountAmount = $rv['discount'];
        }
        $totalAmount = round($subtotalAmount - $discountAmount, 2);

        // ── Correlativo SUNAT (dentro de la transacción, FOR UPDATE atómico) ──
        $serie  = null;
        $numero = null;
        if ($docType !== 'nota_venta') {
            $serieMap = ['boleta' => 'BBB1', 'factura' => 'FFF1'];
            $serie    = $serieMap[$docType];

            // Bloquear la fila del contador para serializar correlativos concurrentes
            $stmtCnt = $pdo->prepare(
                "SELECT ultimo_numero FROM serie_counters WHERE serie = ? FOR UPDATE"
            );
            $stmtCnt->execute([$serie]);
            $ultimoNumero = (int) $stmtCnt->fetchColumn();
            $numero = $ultimoNumero + 1;

            $pdo->prepare(
                "UPDATE serie_counters SET ultimo_numero = ?, updated_at = NOW() WHERE serie = ?"
            )->execute([$numero, $serie]);
        }

        // Insertar Cabecera de la Venta (incluye columnas SUNAT)
        $code = "SAL-" . strtoupper(bin2hex(random_bytes(4)));
        $stmtSale = $pdo->prepare(
            "INSERT INTO sales
                (sale_code, sale_date, client_id, payment_method, operation_number,
                 subtotal_amount, discount_amount, voucher_id, total_amount,
                 document_type, serie, numero, customer_doc, customer_name,
                 created_at, updated_at)
             VALUES (?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())"
        );
        $stmtSale->execute([
            $code, $clientId, $paymentMethod,
            $operationNumber !=='' ? $operationNumber : null,
            $subtotalAmount, $discountAmount, $voucherId, $totalAmount,
            $docType,
            $serie,
            $numero,
            $custDoc  !== '' ? $custDoc  : null,
            $custName !== '' ? $custName : null,
        ]);
        $saleId = $pdo->lastInsertId();

        // Sentencias preparadas para detalle, stock y Kardex
        $stmtDetail = $pdo->prepare("INSERT INTO sale_details (sale_id, product_id, quantity, unit_price, unit_cost, line_total, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
        $stmtStock  = $pdo->prepare("UPDATE products SET quantity = quantity - ?, status = CASE WHEN quantity - ? <= 0 THEN 'SIN_STOCK' WHEN quantity - ? <= 5 THEN 'STOCK_BAJO' ELSE 'CON_STOCK' END, updated_at = NOW() WHERE id = ?");
        $stmtMove   = $pdo->prepare("INSERT INTO inventory_movements (product_id, type, quantity, stock_resultante, reason, reference_id, created_at, updated_at) VALUES (?, 'salida', ?, ?, 'venta', ?, NOW(), NOW())");

        foreach ($productosData as $pid => $data) {
            $lineTotal  = round($data['qty'] * $data['precio'], 2);
            $nuevoStock = $data['stock_previo'] - $data['qty'];

            $stmtDetail->execute([$saleId, $pid, $data['qty'], $data['precio'], $data['costo'], $lineTotal]);
            $stmtStock->execute([$data['qty'], $data['qty'], $data['qty'], $pid]);
            $stmtMove->execute([$pid, $data['qty'], $nuevoStock, $saleId]);
        }

        // Guardar Fotos si se adjuntaron
        if (!empty($fotos)) {
            $stmtFoto = $pdo->prepare("INSERT INTO sale_images (sale_id, image_path) VALUES (?, ?)");
            foreach ($fotos as $foto) {
                $nombreArchivo = 'venta_' . $saleId . '_' . bin2hex(random_bytes(8)) . '.' . $foto['extension'];
                $destino = $directorioFotos . $nombreArchivo;
                if (!move_uploaded_file($foto['tmp_name'], $destino)) {
                    throw new RuntimeException("Error al guardar la imagen en el servidor.");
                }
                $archivosMovidos[] = $destino;
                $stmtFoto->execute([$saleId, 'uploads/ventas/' . $nombreArchivo]);
            }
        }

        // TELEGRAM [CAMBIO 2]: crear evento junto a la venta, ANTES del commit.
        registrarEventoTelegramSeguro($pdo, 'VENTA', (int)$saleId, [
            'codigo' => $code,
            'importe' => 'S/ ' . number_format($totalAmount, 2, '.', '')
        ]);
        // TELEGRAM: avisar solo al cruzar el umbral (stock previo >5 y final 1..5).
        foreach ($productosData as $pid => $data) {
            $restante = $data['stock_previo'] - $data['qty'];
            if ($data['stock_previo'] > 5 && $restante >= 0 && $restante <= 5) {
                registrarEventoTelegramSeguro($pdo, 'STOCK_BAJO', 'VENTA-' . $saleId . '-PRODUCTO-' . $pid, [
                    'codigo' => 'Producto #' . $pid,
                    'stock' => $restante
                ]);
            }
        }

        $pdo->commit();
        $ventaConfirmada = true;

        // ── Emisión electrónica (fuera de la transacción) ──
        // La venta ya está guardada; si SUNAT/PSE falla, el comprobante queda en estado
        // 'pendiente', 'rechazado' o 'error' para revisión o reintento.
        $sunat = null;
        if ($docType !== 'nota_venta') {
            try {
                $itemsCpe = [];
                foreach ($productosData as $d) {
                    $itemsCpe[] = [
                        'codigo' => $d['codigo'], 'nombre' => $d['nombre'],
                        'cantidad' => $d['qty'], 'precio_con_igv' => $d['precio'],
                    ];
                }
                $sunat = emitirComprobante([
                    'tipo' => $docType, 'serie' => $serie, 'numero' => $numero,
                    'cliente_doc' => $custDoc, 'cliente_nombre' => $custName,
                    'items' => $itemsCpe,
                ]);

                if (empty($sunat['ok'])) {
                    error_log("SUNAT venta $saleId [{$sunat['estado']}]: " . json_encode($sunat['error'] ?? null, JSON_UNESCAPED_UNICODE));
                }

                $pdo->prepare("UPDATE sales SET hash_cpe=?, pdf_sunat_url=?, sunat_status=?, sunat_response=?, updated_at=NOW() WHERE id=?")
                    ->execute([
                        $sunat['hash'] ?? null,
                        $sunat['pdf_url'] ?? null,
                        $sunat['estado'],
                        $sunat['raw'] ?? json_encode($sunat, JSON_UNESCAPED_UNICODE),
                        $saleId
                    ]);
            } catch (Throwable $e) {
                error_log("SUNAT venta $saleId (excepción): " . $e->getMessage());
                $sunat = ['ok' => false, 'estado' => 'pendiente', 'error' => 'Error interno al emitir el comprobante'];
            }
        }

        $mensaje = "Venta $code registrada correctamente.";
        if ($docType !== 'nota_venta' && ($sunat['estado'] ?? '') !== 'aceptado') {
            $mensaje = "Venta $code registrada, pero el comprobante quedó en estado '"
                     . ($sunat['estado'] ?? 'pendiente') . "' y requiere revisión o reintento.";
        }

        $responseData = [
            "status"    => "ok",
            "message"   => "Venta $code registrada correctamente.",
            "sale_id"   => $saleId,
            "sale_code" => $code,
            "discount"  => $discountAmount,
            "total"     => $totalAmount
        ];

        if (function_exists('storeIdempotencyResponse') && $idemp) {
            storeIdempotencyResponse($pdo, 'venta', $idemp['key'], $responseData, $idemp['owner'], $idemp['is_auto'] ? 15 : 86400);
        }

       ob_clean();
        echo json_encode($responseData);
        exit;
    }

    // ════════════════════════════════════════════════════════════════
    // DELETE — Anulación de Comprobante
    // ════════════════════════════════════════════════════════════════
    if ($method === 'DELETE') {
        requireAdmin();
        $id = intval($_GET['id'] ?? 0);
        if ($id <= 0) throw new RuntimeException("ID de venta no válido.");

        anularVenta($pdo, $id);

        ob_clean();
        echo json_encode(["status" => "ok", "message" => "Venta anulada correctamente y stock restaurado en el Kardex."]);
        exit;
    }

    throw new RuntimeException("Método HTTP no soportado.");

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    if (function_exists('releaseIdempotencyLock') && $idemp) {
        releaseIdempotencyLock($pdo, 'venta', $idemp['key'], $idemp['owner']);
    }

    if (!$ventaConfirmada) {
        foreach ($archivosMovidos as $f) {
            if (file_exists($f)) @unlink($f);
        }
    }

    error_log("Error en api/ventas.php: " . $e->getMessage());

    ob_clean();
    http_response_code(($e instanceof RuntimeException || $e instanceof DomainException) ? 422 : 500);
    echo json_encode([
        "status"  => "error",
        "message" => $e->getMessage()
    ]);
}