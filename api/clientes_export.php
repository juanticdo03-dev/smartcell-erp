<?php
/**
 * api/clientes_export.php — Datos para exportar el directorio de clientes (Excel / PDF).
 *
 * GET api/clientes_export.php?nombre=&dni=&telefono=
 *
 * - Solo lectura (GET) y solo administradores: son datos personales.
 * - Devuelve TODOS los clientes activos (sin el LIMIT 100 del listado),
 *   aplicando los mismos filtros que la pantalla de Clientes.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/config/auth_guard.php';
requireAdmin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['status' => 'error', 'message' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/config/db.php';

/**
 * Lee un filtro de texto de la URL (recortado y con longitud máxima).
 */
function filtroExportClientes(string $clave): string
{
    $valor = trim((string) ($_GET[$clave] ?? ''));
    return mb_substr($valor, 0, 100, 'UTF-8');
}

/**
 * Escapa los comodines de LIKE para buscar el texto literal.
 */
function likeContiene(string $texto): string
{
    return '%' . addcslashes($texto, '\\%_') . '%';
}

try {
    $nombre   = filtroExportClientes('nombre');
    $dni      = filtroExportClientes('dni');
    $telefono = filtroExportClientes('telefono');

    $where  = ['deleted_at IS NULL'];
    $params = [];

    if ($nombre !== '') {
        $where[] = "TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) LIKE :nombre";
        $params[':nombre'] = likeContiene($nombre);
    }
    if ($dni !== '') {
        $where[] = 'dni LIKE :dni';
        $params[':dni'] = likeContiene($dni);
    }
    if ($telefono !== '') {
        $where[] = 'phone LIKE :telefono';
        $params[':telefono'] = likeContiene($telefono);
    }

    $sql = "SELECT dni, first_name, last_name, phone, created_at
            FROM clients
            WHERE " . implode(' AND ', $where) . "
            ORDER BY (dni = '00000000') DESC, id DESC"; // mismo orden que la tabla de Clientes

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $clientes = [];
    foreach ($stmt->fetchAll() as $fila) {
        $documento = trim((string) $fila['dni']);
        $nombres   = trim((string) $fila['first_name']);
        $apellidos = trim((string) ($fila['last_name'] ?? ''));
        // En los RUC el apellido se guarda como "-": no se muestra.
        if ($apellidos === '-') {
            $apellidos = '';
        }

        $clientes[] = [
            'documento'      => $documento,
            'tipo_documento' => strlen($documento) === 11 ? 'RUC' : 'DNI',
            'cliente'        => trim($nombres . ' ' . $apellidos),
            'telefono'       => (string) ($fila['phone'] ?? ''),
            'registrado'     => $fila['created_at'] ? date('d/m/Y', strtotime($fila['created_at'])) : '',
        ];
    }

    echo json_encode([
        'status'      => 'ok',
        'generado_en' => date('d/m/Y H:i'),
        'filtros'     => ['nombre' => $nombre, 'dni' => $dni, 'telefono' => $telefono],
        'total'       => count($clientes),
        'data'        => $clientes,
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('Error en clientes_export: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'No se pudo generar la exportación.'], JSON_UNESCAPED_UNICODE);
}
