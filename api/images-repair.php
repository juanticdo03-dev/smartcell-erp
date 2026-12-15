<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAdminForMethods(['DELETE']);
require_once 'config/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$repairId = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_GET['repair_id'] ?? '');

if (empty($repairId)) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "ID o UUID de reparación requerido."]);
    exit;
}

// Ruta física directa sin symlinks
$uploadDir = __DIR__ . '/../uploads/repairs/' . $repairId . '/';

try {
    // 1. LISTAR FOTOS (GET - Polling cada 1.5s desde el frontend o móvil)
    if ($method === 'GET') {
        $images = [];
        if (is_dir($uploadDir)) {
            $archivos = array_diff(scandir($uploadDir), ['.', '..']);
            foreach ($archivos as $archivo) {
                $images[] = [
                    "name" => $archivo,
                    "path" => "uploads/repairs/{$repairId}/{$archivo}",
                    "url"  => "../uploads/repairs/{$repairId}/{$archivo}"
                ];
            }
        }
        echo json_encode(["status" => "ok", "images" => $images]);
        exit;
    }

    // 2. SUBIR FOTO (POST - Desde cámara web o celular vía QR)
    if ($method === 'POST') {
        if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            http_response_code(422);
            echo json_encode(["status" => "error", "message" => "No se recibió ninguna imagen válida."]);
            exit;
        }

        $fileTmp  = $_FILES['image']['tmp_name'];
        $fileName = $_FILES['image']['name'];
        $fileSize = $_FILES['image']['size'];

        // Validar límite (5MB para evitar bloqueos en hosting compartido)
        $maxBytes = 5 * 1024 * 1024;
        if ($fileSize > $maxBytes) {
            http_response_code(422);
            echo json_encode(["status" => "error", "message" => "El archivo supera el límite permitido de 5 MB."]);
            exit;
        }

        // Validar extensión
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $permitidos = ['jpg', 'jpeg', 'png', 'webp', 'heic'];
        if (!in_array($ext, $permitidos)) {
            http_response_code(422);
            echo json_encode(["status" => "error", "message" => "Formato no permitido ({$ext})."]);
            exit;
        }

        // Validar tipo MIME real
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($fileTmp);
        $mimesPermitidos = [
            'image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'
        ];
        if (!in_array($mime, $mimesPermitidos)) {
            http_response_code(422);
            echo json_encode(["status" => "error", "message" => "El contenido del archivo no corresponde a una imagen válida."]);
            exit;
        }

        // Crear directorio si no existe
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $nuevoNombre = time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destinoFisico = $uploadDir . $nuevoNombre;

        if (move_uploaded_file($fileTmp, $destinoFisico)) {
            $imagenData = [
                "name" => $nuevoNombre,
                "path" => "uploads/repairs/{$repairId}/{$nuevoNombre}",
                "url"  => "../uploads/repairs/{$repairId}/{$nuevoNombre}"
            ];

            // Si es un ID numérico ya registrado en BD, sincronizamos la columna JSON
            if (ctype_digit($repairId)) {
                $stmt = $pdo->prepare("SELECT images FROM device_repairs WHERE id = ?");
                $stmt->execute([$repairId]);
                $row = $stmt->fetch();

                if ($row) {
                    $imgsJson = !empty($row['images']) ? json_decode($row['images'], true) : [];
                    $imgsJson[] = $imagenData;

                    $stmtUpdate = $pdo->prepare("UPDATE device_repairs SET images = ?, updated_at = NOW() WHERE id = ?");
                    $stmtUpdate->execute([json_encode($imgsJson, JSON_UNESCAPED_SLASHES), $repairId]);
                }
            }

            echo json_encode(["status" => "ok", "image" => $imagenData]);
            exit;
        }

        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "No se pudo mover el archivo al directorio de destino."]);
        exit;
    }

    // 3. ELIMINAR FOTO (DELETE)
    if ($method === 'DELETE') {
        $input = json_decode(file_get_contents('php://input'), true);
        $imgName = basename($input['name'] ?? ($_GET['name'] ?? ''));

        if (!empty($imgName)) {
            $baseDir = realpath(__DIR__ . '/../uploads/repairs');
            $targetReal = $baseDir !== false ? realpath($uploadDir . $imgName) : false;
            if ($baseDir !== false && $targetReal !== false
                && str_starts_with($targetReal, rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
                && is_file($targetReal)) {
                unlink($targetReal);
            }
        }

        // Si es numérico, actualizar columna JSON en la BD
        if (ctype_digit($repairId)) {
            $stmt = $pdo->prepare("SELECT images FROM device_repairs WHERE id = ?");
            $stmt->execute([$repairId]);
            $row = $stmt->fetch();

            if ($row && !empty($row['images'])) {
                $imgsJson = array_filter(json_decode($row['images'], true), function($i) use ($imgName) {
                    return $i['name'] !== $imgName;
                });
                $stmtUpdate = $pdo->prepare("UPDATE device_repairs SET images = ?, updated_at = NOW() WHERE id = ?");
                $stmtUpdate->execute([json_encode(array_values($imgsJson), JSON_UNESCAPED_SLASHES), $repairId]);
            }
        }

        echo json_encode(["status" => "ok", "message" => "Imagen eliminada con éxito."]);
        exit;
    }

} catch (Throwable $e) {
    error_log("Error en images-repair: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Ocurrió un error interno en el servidor."]);
}