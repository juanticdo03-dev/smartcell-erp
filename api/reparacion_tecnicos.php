<?php
// api/reparacion_tecnicos.php
// Técnicos de una orden de reparación (feature/matias-tecnicosrep).
//   GET  ?repair_id=12                        -> técnicos asignados y técnicos disponibles de la orden
//   GET  ?resumen=1                           -> técnicos de todas las órdenes (columna "Técnico" de la lista)
//   POST action=asignar   repair_id, technician_id [, principal=1]
//   POST action=quitar    repair_id, technician_id
//   POST action=reemplazar repair_id, technician_id (actual), new_technician_id
//   POST action=principal repair_id, technician_id
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/config/auth_guard.php';
// TODO: cambiar por requireRole([...]) cuando Deyvis publique la función en auth_guard.php.
//       Hoy solo existen los roles 'admin' y 'worker', y ambos pueden gestionar técnicos.
requireAuth();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/../helpers/reparacion_tecnicos.php';

function entero(string $campo, $valor): int
{
    $numero = filter_var($valor, FILTER_VALIDATE_INT);
    if ($numero === false || $numero <= 0) {
        throw new TecnicoRepException("El campo $campo no es válido.", 422);
    }
    return $numero;
}

try {
    $metodo = $_SERVER['REQUEST_METHOD'];

    if ($metodo === 'GET') {
        if (isset($_GET['resumen'])) {
            echo json_encode(['status' => 'ok', 'data' => repTecResumen($pdo)], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $repairId = entero('repair_id', $_GET['repair_id'] ?? null);
        echo json_encode(['status' => 'ok', 'data' => repTecDetalle($pdo, $repairId)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($metodo === 'POST') {
        $accion    = (string) ($_POST['action'] ?? '');
        $repairId  = entero('repair_id', $_POST['repair_id'] ?? null);
        $tecnicoId = entero('technician_id', $_POST['technician_id'] ?? null);
        $usuarioId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;

        switch ($accion) {
            case 'asignar':
                $detalle = repTecAsignar($pdo, $repairId, $tecnicoId, $usuarioId, !empty($_POST['principal']));
                $mensaje = 'Técnico asignado.';
                break;
            case 'quitar':
                $detalle = repTecQuitar($pdo, $repairId, $tecnicoId);
                $mensaje = 'Técnico quitado de la orden.';
                break;
            case 'reemplazar':
                $nuevoId = entero('new_technician_id', $_POST['new_technician_id'] ?? null);
                $detalle = repTecReemplazar($pdo, $repairId, $tecnicoId, $nuevoId, $usuarioId);
                $mensaje = 'Técnico cambiado.';
                break;
            case 'principal':
                $detalle = repTecMarcarPrincipal($pdo, $repairId, $tecnicoId);
                $mensaje = 'Técnico principal actualizado.';
                break;
            default:
                throw new TecnicoRepException('Acción no válida.', 422);
        }

        echo json_encode(['status' => 'ok', 'message' => $mensaje, 'data' => $detalle], JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
} catch (TecnicoRepException $e) {
    http_response_code($e->codigoHttp());
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('reparacion_tecnicos: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'No se pudo procesar la solicitud de técnicos.'], JSON_UNESCAPED_UNICODE);
}
