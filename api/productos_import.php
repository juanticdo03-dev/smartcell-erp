<?php
/**
 * api/productos_import.php — Importación masiva de productos desde la plantilla de Excel.
 *
 * El navegador lee el Excel, valida las filas y envía los productos en lotes pequeños
 * (máx. 25 por petición) junto con sus fotos ya comprimidas. Cada fila se guarda en su
 * propia transacción: si una falla, las demás del lote se registran igual.
 *
 * Petición: POST multipart/form-data
 *   - payload: JSON {"idempotency_key": "...", "rows": [{"row": 2, "name": "...", "category": "...",
 *              "cost_price": 0, "sale_price": 0, "quantity": 0, "code": "", "image_url": "", "image_field": "img_2"}]}
 *   - img_<n>: archivo de imagen (opcional) asociado a una fila mediante "image_field".
 *
 * Respuesta: {"status": "ok", "results": [{"row": 2, "ok": true, "id": 10, "code": "PRD-00010"}, ...]}
 */

ob_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config/auth_guard.php';
requireAuth();
if (!currentUserIsAdmin()) {
    header('Location: inventario.php');
    exit;
}
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/idempotency.php';

const IMPORT_MAX_FILAS      = 25;
const IMPORT_MAX_IMAGEN     = 3 * 1024 * 1024; // 3 MB por imagen (el navegador ya las comprime)
const IMPORT_CATEGORIAS     = ['Celulares', 'Computadoras/Laptops', 'Accesorios', 'Repuestos', 'Otros'];
const IMPORT_TIPOS_IMAGEN   = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
const IMPORT_DIR_RELATIVO   = 'uploads/productos/';

function responderImport(int $codigo, array $datos): void
{
    ob_clean();
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Valida y normaliza una fila. Devuelve [datos, null] o [null, mensajeError].
 */
function validarFilaImport(array $fila): array
{
    $nombre = trim((string) ($fila['name'] ?? ''));
    if ($nombre === '' || mb_strlen($nombre) > 255) {
        return [null, 'El nombre es obligatorio (máx. 255 caracteres).'];
    }

    $categoria = trim((string) ($fila['category'] ?? ''));
    if (!in_array($categoria, IMPORT_CATEGORIAS, true)) {
        $categoria = $categoria === '' ? 'Accesorios' : 'Otros';
    }

    $costo = is_numeric($fila['cost_price'] ?? null) ? round((float) $fila['cost_price'], 2) : 0.0;
    if ($costo < 0) {
        return [null, 'El costo no puede ser negativo.'];
    }

    // Mismo mínimo que el formulario "Nuevo producto" (min="0.10")
    if (!is_numeric($fila['sale_price'] ?? null) || (float) $fila['sale_price'] < 0.1) {
        return [null, 'El precio de venta es obligatorio y debe ser de al menos S/ 0.10.'];
    }
    $precio = round((float) $fila['sale_price'], 2);

    $cantidadRaw = $fila['quantity'] ?? 0;
    if ($cantidadRaw === '' || $cantidadRaw === null) {
        $cantidadRaw = 0;
    }
    if (filter_var($cantidadRaw, FILTER_VALIDATE_INT) === false || (int) $cantidadRaw < 0) {
        return [null, 'La cantidad debe ser un número entero de 0 o más.'];
    }
    $cantidad = (int) $cantidadRaw;

    $codigo = preg_replace('/\s+/', '', (string) ($fila['code'] ?? ''));
    if ($codigo !== '' && !preg_match('/^[A-Za-z0-9._-]{3,64}$/', $codigo)) {
        return [null, 'Código no válido. Usa de 3 a 64 caracteres: letras, números, guion, guion bajo o punto.'];
    }

    $imagenUrl = trim((string) ($fila['image_url'] ?? ''));
    if ($imagenUrl !== '') {
        $esquema = strtolower((string) parse_url($imagenUrl, PHP_URL_SCHEME));
        if (!filter_var($imagenUrl, FILTER_VALIDATE_URL) || !in_array($esquema, ['http', 'https'], true) || strlen($imagenUrl) > 255) {
            return [null, 'La URL de la imagen no es válida.'];
        }
    }

    return [[
        'name'       => $nombre,
        'category'   => $categoria,
        'cost_price' => $costo,
        'sale_price' => $precio,
        'quantity'   => $cantidad,
        'code'       => $codigo,
        'image_url'  => $imagenUrl,
    ], null];
}

/**
 * Valida el archivo de imagen asociado a una fila. Devuelve [tmpPath, extension] o lanza RuntimeException.
 */
function validarImagenImport(string $campo): ?array
{
    if (!isset($_FILES[$campo]) || ($_FILES[$campo]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $archivo = $_FILES[$campo];
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('No se pudo recibir la imagen.');
    }
    if ($archivo['size'] > IMPORT_MAX_IMAGEN) {
        throw new RuntimeException('La imagen supera los 3 MB.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
    if (!isset(IMPORT_TIPOS_IMAGEN[$mime])) {
        throw new RuntimeException('Formato de imagen no permitido. Usa JPG, PNG o WEBP.');
    }

    return [$archivo['tmp_name'], IMPORT_TIPOS_IMAGEN[$mime]];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderImport(405, ['status' => 'error', 'message' => 'Método HTTP no soportado.']);
}

$entrada = json_decode((string) ($_POST['payload'] ?? ''), true);
if (!is_array($entrada) || !isset($entrada['rows']) || !is_array($entrada['rows'])) {
    responderImport(422, ['status' => 'error', 'message' => 'Los datos de importación no son válidos.']);
}

$filas = $entrada['rows'];
if (count($filas) === 0) {
    responderImport(422, ['status' => 'error', 'message' => 'No se enviaron productos para importar.']);
}
if (count($filas) > IMPORT_MAX_FILAS) {
    responderImport(422, ['status' => 'error', 'message' => 'Se permiten como máximo ' . IMPORT_MAX_FILAS . ' productos por lote.']);
}

// Evita que un reintento del mismo lote (por ejemplo, tras un corte de red) duplique productos.
$idemp = handleIdempotencyStart($pdo, 'importacion_productos', $entrada, 120);

$dirDestino = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'productos' . DIRECTORY_SEPARATOR;
$resultados = [];

// La comparación usa la intercalación de la tabla (utf8mb4_unicode_ci): no distingue mayúsculas ni tildes.
$stmtBuscarNombre = $pdo->prepare("SELECT code FROM products WHERE name = ? AND deleted_at IS NULL LIMIT 1");
$stmtBuscarCodigo = $pdo->prepare("SELECT name, deleted_at FROM products WHERE code = ? LIMIT 1 FOR UPDATE");
$stmtUltimoCodigo = $pdo->prepare("SELECT code FROM products WHERE code REGEXP '^PRD-[0-9]{5}$' ORDER BY CAST(SUBSTRING(code, 5) AS UNSIGNED) DESC LIMIT 1");
$stmtInsertar     = $pdo->prepare("INSERT INTO products (code, name, category, quantity, cost_price, sale_price, image_url, status, created_at, updated_at)
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
$stmtImagen       = $pdo->prepare("UPDATE products SET image_url = ? WHERE id = ?");
$stmtMovimiento   = $pdo->prepare("INSERT INTO inventory_movements (product_id, type, quantity, reason, stock_resultante, created_at, updated_at)
                                   VALUES (?, 'entrada', ?, 'stock_inicial', ?, NOW(), NOW())");

// Bloqueo con nombre: dos importaciones simultáneas no pueden generar el mismo PRD-xxxxx.
$lock = (int) $pdo->query("SELECT GET_LOCK('smartcell_products_code', 20)")->fetchColumn() === 1;
if (!$lock) {
    releaseIdempotencyLock($pdo, 'importacion_productos', $idemp['key'], $idemp['owner']);
    responderImport(503, ['status' => 'error', 'message' => 'Hay otro registro de productos en curso. Intenta de nuevo en unos segundos.']);
}

try {
    foreach ($filas as $fila) {
        $numeroFila = is_array($fila) ? (int) ($fila['row'] ?? 0) : 0;
        $archivoGuardado = null;

        try {
            if (!is_array($fila)) {
                throw new RuntimeException('Fila con formato inválido.');
            }

            [$datos, $error] = validarFilaImport($fila);
            if ($error !== null) {
                throw new RuntimeException($error);
            }

            $campoImagen = (string) ($fila['image_field'] ?? '');
            $imagen = preg_match('/^img_[0-9]{1,6}$/', $campoImagen) ? validarImagenImport($campoImagen) : null;

            // Evitar duplicados: si ya hay un producto activo con ese nombre, la fila se omite
            $stmtBuscarNombre->execute([$datos['name']]);
            $codigoExistente = $stmtBuscarNombre->fetchColumn();
            if ($codigoExistente !== false) {
                $resultados[] = [
                    'row'     => $numeroFila,
                    'ok'      => false,
                    'skipped' => true,
                    'message' => "Ya está registrado en el inventario (código {$codigoExistente}): no se vuelve a importar.",
                ];
                continue;
            }

            $pdo->beginTransaction();

            $codigo = $datos['code'];
            if ($codigo !== '') {
                $stmtBuscarCodigo->execute([$codigo]);
                $existente = $stmtBuscarCodigo->fetch();
                if ($existente) {
                    throw new RuntimeException($existente['deleted_at'] !== null
                        ? "El código {$codigo} pertenece al producto eliminado \"{$existente['name']}\"."
                        : "El código {$codigo} ya está registrado en \"{$existente['name']}\".");
                }
            } else {
                $stmtUltimoCodigo->execute();
                $ultimo = $stmtUltimoCodigo->fetchColumn();
                $codigo = sprintf('PRD-%05d', $ultimo ? ((int) substr($ultimo, 4) + 1) : 1);
            }

            $cantidad = $datos['quantity'];
            $estado = $cantidad <= 0 ? 'SIN_STOCK' : ($cantidad <= 5 ? 'STOCK_BAJO' : 'CON_STOCK');

            $stmtInsertar->execute([
                $codigo,
                $datos['name'],
                $datos['category'],
                $cantidad,
                $datos['cost_price'],
                $datos['sale_price'],
                $datos['image_url'] !== '' ? $datos['image_url'] : null,
                $estado,
            ]);
            $productoId = (int) $pdo->lastInsertId();

            // La cantidad inicial queda registrada en Movimientos (kardex)
            if ($cantidad > 0) {
                $stmtMovimiento->execute([$productoId, $cantidad, $cantidad]);
            }

            $rutaImagen = $datos['image_url'] !== '' ? $datos['image_url'] : null;
            if ($imagen !== null) {
                if (!is_dir($dirDestino) && !mkdir($dirDestino, 0755, true)) {
                    throw new RuntimeException('No se pudo crear la carpeta de imágenes.');
                }
                $nombreArchivo = 'prod_' . $productoId . '_' . bin2hex(random_bytes(6)) . '.' . $imagen[1];
                if (!move_uploaded_file($imagen[0], $dirDestino . $nombreArchivo)) {
                    throw new RuntimeException('No se pudo guardar la imagen en el servidor.');
                }
                $archivoGuardado = $dirDestino . $nombreArchivo;
                $rutaImagen = IMPORT_DIR_RELATIVO . $nombreArchivo;
                $stmtImagen->execute([$rutaImagen, $productoId]);
            }

            $pdo->commit();

            $resultados[] = [
                'row'       => $numeroFila,
                'ok'        => true,
                'id'        => $productoId,
                'code'      => $codigo,
                'image_url' => $rutaImagen,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($archivoGuardado !== null && is_file($archivoGuardado)) {
                @unlink($archivoGuardado);
            }

            if ($e instanceof RuntimeException) {
                $mensaje = $e->getMessage();
            } elseif ($e instanceof PDOException && $e->getCode() === '23000') {
                $mensaje = 'El código ya está registrado en otro producto.';
            } else {
                error_log('Error en productos_import (fila ' . $numeroFila . '): ' . $e->getMessage());
                $mensaje = 'Error interno al registrar la fila.';
            }

            $resultados[] = ['row' => $numeroFila, 'ok' => false, 'message' => $mensaje];
        }
    }
} finally {
    $pdo->query("SELECT RELEASE_LOCK('smartcell_products_code')");
}

$respuesta = [
    'status'     => 'ok',
    'importados' => count(array_filter($resultados, fn ($r) => $r['ok'])),
    'omitidos'   => count(array_filter($resultados, fn ($r) => !empty($r['skipped']))),
    'fallidos'   => count(array_filter($resultados, fn ($r) => !$r['ok'] && empty($r['skipped']))),
    'results'    => $resultados,
];

storeIdempotencyResponse($pdo, 'importacion_productos', $idemp['key'], $respuesta, $idemp['owner'], 86400);

responderImport(200, $respuesta);
