<?php
/**
 * api/clientes_buscar.php — Búsqueda rápida de clientes (Reparación rápida).
 *
 * GET api/clientes_buscar.php?q=<DNI/RUC, celular o nombre>
 *
 * - Solo lectura (GET), para administrador y técnico-vendedor (quienes
 *   registran reparaciones).
 * - Busca entre TODOS los clientes activos (no solo los 100 del listado)
 *   y devuelve como máximo 10 coincidencias, primero las exactas.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/config/auth_guard.php';
requireAuth();

if (!currentUserIsAdmin() && !currentUserIsTechnicianSeller()) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'No tienes permisos para buscar clientes.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['status' => 'error', 'message' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/config/db.php';

$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60, 'UTF-8');

if (mb_strlen($q, 'UTF-8') < 3) {
    http_response_code(422);
    echo json_encode(['status' => 'error', 'message' => 'Escribe al menos 3 caracteres.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $esNumero = ctype_digit($q);
    $like = '%' . addcslashes($q, '\\%_') . '%';

    if ($esNumero) {
        // DNI/RUC o celular: primero las coincidencias exactas
        $sql = "SELECT id, dni, first_name, last_name, phone
                FROM clients
                WHERE deleted_at IS NULL
                  AND (dni LIKE :like1 OR phone LIKE :like2)
                ORDER BY (dni = :exacto1 OR phone = :exacto2) DESC, first_name ASC, id ASC
                LIMIT 10";
        $params = [':like1' => $like, ':like2' => $like, ':exacto1' => $q, ':exacto2' => $q];
    } else {
        $sql = "SELECT id, dni, first_name, last_name, phone
                FROM clients
                WHERE deleted_at IS NULL
                  AND TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) LIKE :like
                ORDER BY first_name ASC, last_name ASC, id ASC
                LIMIT 10";
        $params = [':like' => $like];
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $clientes = array_map(static function (array $c): array {
        $apellidos = trim((string) ($c['last_name'] ?? ''));
        return [
            'id'        => (int) $c['id'],
            'dni'       => (string) $c['dni'],
            'full_name' => trim(trim((string) $c['first_name']) . ' ' . ($apellidos === '-' ? '' : $apellidos)),
            'phone'     => (string) ($c['phone'] ?? ''),
        ];
    }, $stmt->fetchAll());

    echo json_encode(['status' => 'ok', 'data' => $clientes], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('Error en clientes_buscar: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'No se pudo buscar el cliente.'], JSON_UNESCAPED_UNICODE);
}
