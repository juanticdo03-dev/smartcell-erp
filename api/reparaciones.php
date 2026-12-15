<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAdminForMethods(['DELETE']);
require_once __DIR__ . '/../helpers/security.php';
require_once 'config/db.php';
require_once __DIR__ . '/../helpers/validator.php';

date_default_timezone_set('America/Lima');
$pdo->exec("SET time_zone = '-05:00'");

// TELEGRAM [CAMBIO 1]: cargar helper externo a api/
require_once __DIR__ . '/../helpers/telegram.php';

$method = $_SERVER['REQUEST_METHOD'];

// Validación CSRF para escrituras (POST, PUT, DELETE)
if (in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
    validateCSRFToken();
}

/**
 * Guarda los archivos recibidos en $_FILES['evidencias'] dentro de uploads/repairs/.
 * Mismas reglas que antes: JPG, PNG, WEBP, MP4 o WEBM, máximo 5 MB y tipo real validado con finfo.
 * $etapa: 'antes' (al recibir el equipo) o 'despues' (equipo reparado).
 * Devuelve ['archivos' => datos para la columna images, 'omitidos' => cantidad rechazada, 'rutas' => rutas físicas].
 */
function guardarEvidencias(string $etapa): array
{
    $resultado = ['archivos' => [], 'omitidos' => 0, 'rutas' => []];
    // Se revisan TODOS los archivos: el selector vacío del formulario llega como primer elemento
    // y antes hacía que se ignoraran las fotos agregadas después (por ejemplo, las de la cámara).
    if (empty($_FILES['evidencias']['name']) || !is_array($_FILES['evidencias']['name'])) {
        return $resultado;
    }

    $dirDestino = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'repairs' . DIRECTORY_SEPARATOR;
    if (!is_dir($dirDestino)) {
        mkdir($dirDestino, 0755, true);
    }

    $permitidos      = ['jpg', 'jpeg', 'png', 'webp', 'mp4', 'webm'];
    $mimesPermitidos = ['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'video/webm'];
    $maxBytes        = 5 * 1024 * 1024;
    $finfo           = new finfo(FILEINFO_MIME_TYPE);
    $totalFiles      = count($_FILES['evidencias']['name']);

    for ($i = 0; $i < $totalFiles; $i++) {
        $error = $_FILES['evidencias']['error'][$i] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue; // selector vacío: no es un error
        }
        if ($error !== UPLOAD_ERR_OK) {
            $resultado['omitidos']++;
            continue;
        }

        $tmpName  = $_FILES['evidencias']['tmp_name'][$i];
        $origName = $_FILES['evidencias']['name'][$i];
        $fileSize = $_FILES['evidencias']['size'][$i] ?? 0;
        $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

        if ($fileSize > $maxBytes || !in_array($ext, $permitidos, true) || !in_array($finfo->file($tmpName), $mimesPermitidos, true)) {
            $resultado['omitidos']++;
            continue;
        }

        $nuevoNombre = 'evid_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!move_uploaded_file($tmpName, $dirDestino . $nuevoNombre)) {
            $resultado['omitidos']++;
            continue;
        }

        $resultado['rutas'][] = $dirDestino . $nuevoNombre;
        $resultado['archivos'][] = [
            "name"  => $nuevoNombre,
            "type"  => in_array($ext, ['mp4', 'webm'], true) ? 'video' : 'image',
            "stage" => $etapa,
            "path"  => "uploads/repairs/" . $nuevoNombre,
            "url"   => "../uploads/repairs/" . $nuevoNombre
        ];
    }

    return $resultado;
}

/**
 * Elimina físicamente archivos de evidencia dentro de uploads/repairs/
 * validando realpath() para prevenir path traversal.
 */
function eliminarArchivosEvidencia(array $imagenes, ?int $repairId = null): void
{
    $baseDir = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'repairs');
    if ($baseDir === false) {
        return;
    }
    $basePrefix = rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

    foreach ($imagenes as $item) {
        $candidatos = [];
        if (is_string($item) && trim($item) !== '') {
            $candidatos[] = basename($item);
        } elseif (is_array($item)) {
            if (!empty($item['path']) && is_string($item['path'])) {
                $rel = ltrim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $item['path']), DIRECTORY_SEPARATOR);
                $prefijo = 'uploads' . DIRECTORY_SEPARATOR . 'repairs' . DIRECTORY_SEPARATOR;
                if (str_starts_with($rel, $prefijo)) {
                    $candidatos[] = substr($rel, strlen($prefijo));
                }
            }
            if (!empty($item['name']) && is_string($item['name'])) {
                $candidatos[] = basename($item['name']);
                if ($repairId !== null && $repairId > 0) {
                    $candidatos[] = $repairId . DIRECTORY_SEPARATOR . basename($item['name']);
                }
            }
        }

        foreach (array_unique($candidatos) as $rel) {
            if ($rel === '' || str_contains($rel, '..')) {
                continue;
            }
            $realPath = realpath($baseDir . DIRECTORY_SEPARATOR . $rel);
            if ($realPath !== false && str_starts_with($realPath, $basePrefix) && is_file($realPath)) {
                @unlink($realPath);
            }
        }
    }

    if ($repairId !== null && $repairId > 0) {
        $subDir = realpath($baseDir . DIRECTORY_SEPARATOR . $repairId);
        if ($subDir !== false && str_starts_with($subDir, $basePrefix) && is_dir($subDir)) {
            $subPrefix = rtrim($subDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            $archivos = @scandir($subDir);
            if (is_array($archivos)) {
                foreach ($archivos as $archivo) {
                    if ($archivo === '.' || $archivo === '..') {
                        continue;
                    }
                    $realArchivo = realpath($subDir . DIRECTORY_SEPARATOR . $archivo);
                    if ($realArchivo !== false && str_starts_with($realArchivo, $subPrefix) && is_file($realArchivo)) {
                        @unlink($realArchivo);
                    }
                }
            }
            @rmdir($subDir);
        }
    }
}

try {
    // 1. LISTAR O CONSULTAR REPARACIÓN (GET)
    if ($method === 'GET') {
        $id = intval($_GET['id'] ?? 0);

        // Búsqueda por código (lector de código de barras del comprobante): ?code=REP-320834
        $codigoBuscado = strtoupper(trim((string) ($_GET['code'] ?? '')));
        if ($id <= 0 && $codigoBuscado !== '') {
            if (!preg_match('/^[A-Z0-9-]{3,64}$/', $codigoBuscado)) {
                http_response_code(422);
                echo json_encode(["status" => "error", "message" => "Código de reparación no válido."], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $stmtCodigo = $pdo->prepare("SELECT id FROM device_repairs WHERE repair_code = ? AND deleted_at IS NULL LIMIT 1");
            $stmtCodigo->execute([$codigoBuscado]);
            $id = (int) $stmtCodigo->fetchColumn();
            if ($id <= 0) {
                http_response_code(404);
                echo json_encode(["status" => "error", "message" => "No se encontró ninguna orden con el código {$codigoBuscado}."], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        // A) Detalle de una reparación individual (para ticket de servicio o modal)
        if ($id > 0) {
            $stmt = $pdo->prepare("SELECT r.*, 
                                          TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS client_name,
                                          c.phone AS client_phone, c.dni AS client_dni,
                                          COALESCE(t.name, 'Sin asignar') AS technician_name
                                   FROM device_repairs r
                                   LEFT JOIN clients c ON r.client_id = c.id
                                   LEFT JOIN technicians t ON r.technician_id = t.id
                                   WHERE r.id = ? AND r.deleted_at IS NULL
                                   LIMIT 1");
            $stmt->execute([$id]);
            $reparacion = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$reparacion) {
                http_response_code(404);
                echo json_encode(["status" => "error", "message" => "Reparación no encontrada."], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $reparacion['images'] = !empty($reparacion['images']) ? json_decode($reparacion['images'], true) : [];

            echo json_encode(["status" => "ok", "data" => $reparacion], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // B) Listado general (últimas 100 órdenes)
        $sql = "SELECT r.id, r.repair_code, r.device_type, r.device_description,
                       COALESCE(r.failure_type, 'Otro') AS failure_type,
                       COALESCE(r.work_type, 'Por definir') AS work_type,
                       r.repair_notes, r.fault_description, r.status, r.total_amount, r.advance_amount, 
                       r.images, r.created_at,
                       TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS client_name,
                       c.phone AS client_phone, c.dni AS client_dni,
                       COALESCE(t.name, 'Sin asignar') AS technician_name
                FROM device_repairs r
                LEFT JOIN clients c ON r.client_id = c.id
                LEFT JOIN technicians t ON r.technician_id = t.id
                WHERE r.deleted_at IS NULL
                ORDER BY r.id DESC
                LIMIT 100";
        $stmt = $pdo->query($sql);
        $reparaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($reparaciones as &$rep) {
            $rep['images'] = !empty($rep['images']) ? json_decode($rep['images'], true) : [];
        }

        echo json_encode(["status" => "ok", "data" => $reparaciones], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 2. CREAR REPARACIÓN (POST)
    if ($method === 'POST' && ($_POST['action'] ?? '') === 'agregar_evidencias') {
        ApiValidator::make($_POST)
            ->required('id')
            ->positiveInt('id')
            ->validate();

        $id = intval($_POST['id']);

        $etapa = ($_POST['stage'] ?? 'despues') === 'antes' ? 'antes' : 'despues';
        $nuevas = guardarEvidencias($etapa);

        if (empty($nuevas['archivos'])) {
            http_response_code(422);
            echo json_encode([
                "status"  => "error",
                "message" => "No se recibió ninguna foto válida (JPG, PNG o WEBP de hasta 5 MB)."
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT images, status FROM device_repairs WHERE id = ? AND deleted_at IS NULL FOR UPDATE");
            $stmt->execute([$id]);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$fila) {
                $pdo->rollBack();
                foreach ($nuevas['rutas'] as $ruta) { @unlink($ruta); }
                http_response_code(404);
                echo json_encode(["status" => "error", "message" => "La orden no existe o fue eliminada."], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (in_array($fila['status'], ['entregado', 'anulado'], true)) {
                $pdo->rollBack();
                foreach ($nuevas['rutas'] as $ruta) { @unlink($ruta); }
                jsonResponseError("La orden ya fue {$fila['status']}: no se pueden agregar evidencias.", 422);
            }

            $actuales = !empty($fila['images']) ? (json_decode($fila['images'], true) ?: []) : [];
            $todas = array_merge($actuales, $nuevas['archivos']);

            $pdo->prepare("UPDATE device_repairs SET images = ?, updated_at = NOW() WHERE id = ?")
                ->execute([json_encode($todas, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $id]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            foreach ($nuevas['rutas'] as $ruta) { @unlink($ruta); }
            throw $e;
        }

        echo json_encode([
            "status"    => "ok",
            "message"   => count($nuevas['archivos']) . " foto(s) agregada(s).",
            "agregadas" => count($nuevas['archivos']),
            "omitidas"  => $nuevas['omitidos'],
            "images"    => $todas
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && ($_POST['action'] ?? '') === 'eliminar_evidencia') {
        ApiValidator::make($_POST)
            ->required('id')
            ->positiveInt('id')
            ->required('name')
            ->validate();

        $id     = intval($_POST['id']);
        $nombre = basename(trim((string) ($_POST['name'] ?? '')));

        $eliminadas = [];
        $restantes  = [];

        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT images, status FROM device_repairs WHERE id = ? AND deleted_at IS NULL FOR UPDATE");
        $stmt->execute([$id]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$fila) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(["status" => "error", "message" => "La orden no existe o fue eliminada."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (in_array($fila['status'], ['entregado', 'anulado'], true)) {
            $pdo->rollBack();
            jsonResponseError("La orden ya fue {$fila['status']}: no se pueden eliminar evidencias.", 422);
        }

        $actuales = !empty($fila['images']) ? (json_decode($fila['images'], true) ?: []) : [];
        foreach ($actuales as $item) {
            $itemNombre = is_string($item) ? basename($item) : basename((string) ($item['name'] ?? ''));
            if ($itemNombre === $nombre) {
                $eliminadas[] = $item;
            } else {
                $restantes[] = $item;
            }
        }

        $pdo->prepare("UPDATE device_repairs SET images = ?, updated_at = NOW() WHERE id = ?")
            ->execute([json_encode(array_values($restantes), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $id]);
        $pdo->commit();

        if (!empty($eliminadas)) {
            eliminarArchivosEvidencia($eliminadas);
        } else {
            eliminarArchivosEvidencia([['name' => $nombre]]);
        }

        echo json_encode([
            "status"  => "ok",
            "message" => "Evidencia eliminada correctamente.",
            "images"  => array_values($restantes)
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST') {
        ApiValidator::make($_POST)
            ->required('client_id')
            ->positiveInt('client_id')
            ->required('device_description', 'El modelo del equipo es obligatorio.')
            ->required('fault_description', 'La descripción de fallas es obligatoria.')
            ->decimal('total_amount', true)
            ->decimal('advance_amount', true)
            ->validate();

        $clientId    = intval($_POST['client_id']);
        if (!empty($_POST['technician_id'])) {
            ApiValidator::make($_POST)->positiveInt('technician_id')->validate();
        }
        $techId      = !empty($_POST['technician_id']) ? intval($_POST['technician_id']) : null;
        $deviceType  = trim($_POST['device_type'] ?? 'Celular');
        $deviceDesc  = trim($_POST['device_description']);
        $deviceLock  = trim($_POST['device_lock'] ?? '');
        $failureType = trim($_POST['failure_type'] ?? 'Otro');
        $faultDesc   = trim($_POST['fault_description']);
        $workType    = trim($_POST['work_type'] ?? '');
        $repairNotes = trim($_POST['repair_notes'] ?? '');
        $totalAmount = floatval($_POST['total_amount'] ?? 0.00);
        $advanceAmt  = floatval($_POST['advance_amount'] ?? 0.00);

        if ($advanceAmt > 0) {
            $stmtCaja = $pdo->query("SELECT id FROM cash_registers WHERE status = 'open' ORDER BY id DESC LIMIT 1");
            if (!$stmtCaja->fetch()) {
                jsonResponseError("No hay un turno de caja abierto. Abre caja antes de registrar cobros o adelantos de taller.", 422);
            }
        }

        // Evidencias tomadas al recibir el equipo (etapa "antes")
        $imagenesData = guardarEvidencias('antes')['archivos'];

        $jsonImages = json_encode($imagenesData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $repairCode = "REP-" . strtoupper(bin2hex(random_bytes(4)));

        // TELEGRAM [CAMBIO 2]: transacción para guardar reparación y evento unidos.
        $pdo->beginTransaction();
        $sql = "INSERT INTO device_repairs (repair_code, client_id, technician_id, device_type, device_description,
                                            device_lock, failure_type, fault_description, work_type, repair_notes, status, total_amount, advance_amount,
                                            images, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'recibido', ?, ?, ?, NOW(), NOW())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $repairCode, $clientId, $techId, $deviceType, $deviceDesc,
            $deviceLock, $failureType ?: 'Otro', $faultDesc, $workType ?: null, $repairNotes ?: null, 
            $totalAmount, $advanceAmt, $jsonImages
        ]);

        // TELEGRAM: no transmitir device_lock ni datos personales a Telegram.
        $repairId = (int)$pdo->lastInsertId();
        registrarEventoTelegramSeguro($pdo, 'REPARACION', $repairId, [
            'codigo' => $repairCode,
            'estado' => 'RECIBIDO'
        ]);
        $pdo->commit();

        $notificacion = null;
        try {
            require_once __DIR__ . '/../helpers/notificaciones.php';
            $notificacion = notificarCambioEstadoReparacion($pdo, $repairId, 'recibido', null);
        } catch (Throwable $eNotif) {
            error_log("SmartCell notificaciones [POST reparacion $repairId]: " . $eNotif->getMessage());
        }

        echo json_encode([
            "status"       => "ok",
            "message"      => "Orden $repairCode registrada exitosamente.",
            "repair_id"    => $repairId,
            "repair_code"  => $repairCode,
            "archivos"     => count($imagenesData),
            "notificacion" => $notificacion
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 3. ACTUALIZAR ESTADO O TRABAJO (PUT)
    if ($method === 'PUT') {
        $input = json_decode(file_get_contents('php://input'), true);

        if (!is_array($input)) {
            jsonResponseError("Datos de actualización inválidos.", 422);
        }

        $v = ApiValidator::make($input)
            ->required('id')
            ->positiveInt('id');

        if (array_key_exists('status', $input) && $input['status'] !== null && $input['status'] !== '') {
            $v->inArray('status', ['recibido', 'en_reparacion', 'en_observacion', 'reparado', 'listo', 'entregado', 'anulado']);
        }
        $v->validate();

        $id          = intval($input['id']);
        $status      = isset($input['status']) && trim((string)$input['status']) !== '' ? trim((string)$input['status']) : null;
        $workType    = isset($input['work_type']) ? trim((string)$input['work_type']) : null;
        $repairNotes = isset($input['repair_notes']) ? trim((string)$input['repair_notes']) : null;

        $pdo->beginTransaction();
        $check = $pdo->prepare('SELECT status, total_amount, advance_amount, deleted_at FROM device_repairs WHERE id = ? FOR UPDATE');
        $check->execute([$id]);
        $anteriorFila = $check->fetch(PDO::FETCH_ASSOC);

        if (!$anteriorFila || $anteriorFila['deleted_at'] !== null) {
            $pdo->rollBack();
            jsonResponseError("Reparación no encontrada.", 404);
        }

        $anterior = (string)$anteriorFila['status'];
        if (in_array($anterior, ['entregado', 'anulado'], true)) {
            $pdo->rollBack();
            jsonResponseError("No se puede modificar una orden que ya ha sido entregada o anulada.", 422);
        }

        $nuevoEstado = $status !== null ? $status : $anterior;

        if ($nuevoEstado === 'entregado' && (float)$anteriorFila['total_amount'] > (float)$anteriorFila['advance_amount']) {
            $stmtCaja = $pdo->query("SELECT id FROM cash_registers WHERE status = 'open' ORDER BY id DESC LIMIT 1");
            if (!$stmtCaja->fetch()) {
                $pdo->rollBack();
                jsonResponseError("No hay un turno de caja abierto. Abre caja antes de entregar y cobrar la reparación.", 422);
            }
        }

        $stmt = $pdo->prepare("
            UPDATE device_repairs
            SET status = ?,
                work_type = COALESCE(?, work_type),
                repair_notes = COALESCE(?, repair_notes),
                delivered_at = CASE WHEN ? = 'entregado' THEN COALESCE(delivered_at, NOW()) ELSE delivered_at END,
                updated_at = NOW()
            WHERE id = ? AND deleted_at IS NULL
        ");

        $stmt->execute([
            $nuevoEstado,
            $workType !== null && $workType !== '' ? $workType : null,
            $repairNotes !== null && $repairNotes !== '' ? $repairNotes : null,
            $nuevoEstado,
            $id
        ]);

        if ((string)$anterior !== $nuevoEstado) {
            registrarEventoTelegramSeguro($pdo, 'REPARACION_ESTADO',
                $id . '-' . bin2hex(random_bytes(8)), [
                    'codigo' => 'Reparación #' . $id,
                    'estado' => $nuevoEstado
                ]
            );
        }
        $pdo->commit();

        $notificacion = null;
        if ((string)$anterior !== $nuevoEstado) {
            try {
                require_once __DIR__ . '/../helpers/notificaciones.php';
                $notificacion = notificarCambioEstadoReparacion($pdo, $id, $nuevoEstado, (string)$anterior);
            } catch (Throwable $eNotif) {
                error_log("SmartCell notificaciones [PUT reparacion $id]: " . $eNotif->getMessage());
            }
        }

        echo json_encode([
            "status"       => "ok",
            "message"      => "Servicio actualizado correctamente.",
            "notificacion" => $notificacion
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 4. ELIMINAR (DELETE)
    if ($method === 'DELETE') {
        ApiValidator::make($_GET)
            ->required('id')
            ->positiveInt('id')
            ->validate();

        $id = intval($_GET['id']);

        $pdo->beginTransaction();

        // Bloquear la fila y verificar que exista y no esté ya anulada
        $stmtRep = $pdo->prepare(
            "SELECT id, deleted_at, images FROM device_repairs WHERE id = ? FOR UPDATE"
        );
        $stmtRep->execute([$id]);
        $repFila = $stmtRep->fetch(PDO::FETCH_ASSOC);

        if (!$repFila || $repFila['deleted_at'] !== null) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode([
                "status"  => "error",
                "message" => "La orden no existe o ya fue anulada anteriormente."
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Consultar repuestos activos consumidos en esta reparación
        $stmtParts = $pdo->prepare(
            "SELECT rp.product_id, rp.quantity
             FROM repair_parts rp
             WHERE rp.repair_id = ? AND rp.deleted_at IS NULL"
        );
        $stmtParts->execute([$id]);
        $repuestos = $stmtParts->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($repuestos)) {
            $stmtProd    = $pdo->prepare(
                "SELECT id, quantity FROM products WHERE id = ? FOR UPDATE"
            );
            $stmtStock   = $pdo->prepare(
                "UPDATE products
                 SET quantity   = quantity + ?,
                     status     = CASE
                                      WHEN quantity + ? <= 0 THEN 'SIN_STOCK'
                                      WHEN quantity + ? <= 5 THEN 'STOCK_BAJO'
                                      ELSE 'CON_STOCK'
                                  END,
                     updated_at = NOW()
                 WHERE id = ?"
            );
            $stmtKardex  = $pdo->prepare(
                "INSERT INTO inventory_movements
                     (product_id, type, quantity, stock_resultante, reason, reference_id, created_at, updated_at)
                 VALUES (?, 'entrada', ?, ?, 'anulación', ?, NOW(), NOW())"
            );
            $stmtDelPart = $pdo->prepare(
                "UPDATE repair_parts SET deleted_at = NOW() WHERE repair_id = ? AND deleted_at IS NULL"
            );

            foreach ($repuestos as $rp) {
                $pid = (int) $rp['product_id'];
                $qty = (int) $rp['quantity'];

                // Leer stock actual con bloqueo
                $stmtProd->execute([$pid]);
                $prod = $stmtProd->fetch(PDO::FETCH_ASSOC);
                if (!$prod) {
                    continue; // producto eliminado — no bloquea la anulación
                }

                $nuevoStock = (int) $prod['quantity'] + $qty;

                $stmtStock->execute([$qty, $qty, $qty, $pid]);
                $stmtKardex->execute([$pid, $qty, $nuevoStock, $id]);
            }

            // Marcar los repuestos como eliminados (soft-delete)
            $stmtDelPart->execute([$id]);
        }

        // Soft-delete de la reparación
        $pdo->prepare("UPDATE device_repairs SET deleted_at = NOW() WHERE id = ?")
            ->execute([$id]);

        $pdo->commit();

        // Limpiar físicamente las fotos de evidencia en uploads/repairs/
        $imagenesEliminar = !empty($repFila['images']) ? (json_decode($repFila['images'], true) ?: []) : [];
        if (is_array($imagenesEliminar)) {
            eliminarArchivosEvidencia($imagenesEliminar, $id);
        }

        echo json_encode(["status" => "ok", "message" => "Orden dada de baja y stock de repuestos restaurado."], JSON_UNESCAPED_UNICODE);
        exit;
    }

} catch (Throwable $e) {
    // El fallo de la cola de Telegram no debe revertir la reparación.
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log("Error en reparaciones: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Ocurrió un error interno en el servidor."], JSON_UNESCAPED_UNICODE);
}