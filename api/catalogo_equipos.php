<?php
// api/catalogo_equipos.php
// Catálogo de equipos: categorías, marcas y modelos.
//
// Lectura (GET): cualquier usuario con sesión (para que otros módulos, como reparaciones,
//                puedan consumirlo con fetch en sus desplegables).
// Escritura (POST/PUT/DELETE): solo administrador.
//
// Uso:
//   GET    ?resource=categorias|marcas|modelos   [&category_id=&brand_id=&q=&activos=1]
//   GET    ?resource=catalogo                    -> árbol categoría > marcas > modelos (solo activos)
//   POST   ?resource=...   body JSON             -> crear
//   PUT    ?resource=...   body JSON {id,...}    -> editar / activar / desactivar
//   DELETE ?resource=...&id=N                    -> eliminación lógica (deleted_at)

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAuth();
requireAdminForMethods(['POST', 'PUT', 'DELETE']);
require_once __DIR__ . '/config/db.php';

$method   = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$resource = trim((string)($_GET['resource'] ?? ''));

const TABLAS = [
    'categorias' => ['table' => 'equipment_categories', 'label' => 'La categoría'],
    'marcas'     => ['table' => 'equipment_brands',     'label' => 'La marca'],
    'modelos'    => ['table' => 'equipment_models',     'label' => 'El modelo'],
];

function responder(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function error(string $msg, int $code = 422): void
{
    responder(['status' => 'error', 'message' => $msg], $code);
}

function leerJson(): array
{
    $input = json_decode(file_get_contents('php://input'), true);
    return is_array($input) ? $input : [];
}

function validarNombre($valor, int $max): string
{
    $nombre = trim(preg_replace('/\s+/', ' ', (string)$valor));
    if ($nombre === '') {
        error('El nombre es obligatorio.');
    }
    if (mb_strlen($nombre) > $max) {
        error("El nombre no puede superar los $max caracteres.");
    }
    return $nombre;
}

function existeActivo(PDO $pdo, string $tabla, int $id): bool
{
    // $tabla viene siempre de la constante TABLAS (no de la entrada del usuario)
    $stmt = $pdo->prepare("SELECT 1 FROM $tabla WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$id]);
    return (bool)$stmt->fetchColumn();
}

if (!isset(TABLAS[$resource]) && $resource !== 'catalogo') {
    error('Recurso no válido. Usa: categorias, marcas, modelos o catalogo.', 400);
}

try {
    // ---------------------------------------------------------------- GET
    if ($method === 'GET') {
        $soloActivos = ($_GET['activos'] ?? '') === '1';

        if ($resource === 'catalogo') {
            $rows = $pdo->query("
                SELECT c.id AS category_id, c.name AS category,
                       b.id AS brand_id,    b.name AS brand,
                       m.id AS model_id,    m.name AS model
                FROM equipment_models m
                JOIN equipment_categories c ON c.id = m.category_id AND c.deleted_at IS NULL AND c.is_active = 1
                JOIN equipment_brands     b ON b.id = m.brand_id    AND b.deleted_at IS NULL AND b.is_active = 1
                WHERE m.deleted_at IS NULL AND m.is_active = 1
                ORDER BY c.name, b.name, m.name
            ")->fetchAll();

            $arbol = [];
            foreach ($rows as $r) {
                $cid = (int)$r['category_id'];
                $bid = (int)$r['brand_id'];
                $arbol[$cid]['id'] = $cid;
                $arbol[$cid]['name'] = $r['category'];
                $arbol[$cid]['brands'][$bid]['id'] = $bid;
                $arbol[$cid]['brands'][$bid]['name'] = $r['brand'];
                $arbol[$cid]['brands'][$bid]['models'][] = ['id' => (int)$r['model_id'], 'name' => $r['model']];
            }
            foreach ($arbol as &$cat) {
                $cat['brands'] = array_values($cat['brands']);
            }
            unset($cat);
            responder(['status' => 'ok', 'data' => array_values($arbol)]);
        }

        if ($resource === 'categorias' || $resource === 'marcas') {
            $tabla = TABLAS[$resource]['table'];
            $campoCount = $resource === 'categorias' ? 'category_id' : 'brand_id';
            $sql = "SELECT t.id, t.name, t.is_active,
                           (SELECT COUNT(*) FROM equipment_models m
                             WHERE m.$campoCount = t.id AND m.deleted_at IS NULL) AS models_count
                    FROM $tabla t
                    WHERE t.deleted_at IS NULL";
            $params = [];
            if ($soloActivos) {
                $sql .= " AND t.is_active = 1";
            }
            if (($q = trim((string)($_GET['q'] ?? ''))) !== '') {
                $sql .= " AND t.name LIKE ?";
                $params[] = '%' . $q . '%';
            }
            $sql .= " ORDER BY t.name ASC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            responder(['status' => 'ok', 'data' => $stmt->fetchAll()]);
        }

        // modelos
        $sql = "SELECT m.id, m.name, m.is_active,
                       m.category_id, c.name AS category,
                       m.brand_id,    b.name AS brand
                FROM equipment_models m
                JOIN equipment_categories c ON c.id = m.category_id
                JOIN equipment_brands     b ON b.id = m.brand_id
                WHERE m.deleted_at IS NULL AND c.deleted_at IS NULL AND b.deleted_at IS NULL";
        $params = [];
        if ($soloActivos) {
            $sql .= " AND m.is_active = 1";
        }
        if ((int)($_GET['category_id'] ?? 0) > 0) {
            $sql .= " AND m.category_id = ?";
            $params[] = (int)$_GET['category_id'];
        }
        if ((int)($_GET['brand_id'] ?? 0) > 0) {
            $sql .= " AND m.brand_id = ?";
            $params[] = (int)$_GET['brand_id'];
        }
        if (($q = trim((string)($_GET['q'] ?? ''))) !== '') {
            $sql .= " AND (m.name LIKE ? OR b.name LIKE ?)";
            $params[] = '%' . $q . '%';
            $params[] = '%' . $q . '%';
        }
        $sql .= " ORDER BY c.name, b.name, m.name LIMIT 1000";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        responder(['status' => 'ok', 'data' => $stmt->fetchAll()]);
    }

    if ($resource === 'catalogo') {
        error('El recurso "catalogo" es solo de lectura.', 405);
    }

    $tabla = TABLAS[$resource]['table'];
    $label = TABLAS[$resource]['label'];

    // ---------------------------------------------------------------- POST
    if ($method === 'POST') {
        $in = leerJson();
        $nombre = validarNombre($in['name'] ?? '', $resource === 'modelos' ? 120 : 80);

        if ($resource === 'modelos') {
            $categoryId = (int)($in['category_id'] ?? 0);
            $brandId    = (int)($in['brand_id'] ?? 0);
            if (!existeActivo($pdo, 'equipment_categories', $categoryId)) {
                error('Selecciona una categoría válida.');
            }
            if (!existeActivo($pdo, 'equipment_brands', $brandId)) {
                error('Selecciona una marca válida.');
            }

            $dup = $pdo->prepare("SELECT id, deleted_at FROM equipment_models WHERE category_id = ? AND brand_id = ? AND name = ?");
            $dup->execute([$categoryId, $brandId, $nombre]);
            $existente = $dup->fetch();
            if ($existente) {
                if ($existente['deleted_at'] === null) {
                    error('Ese modelo ya existe para la marca y categoría elegidas.', 409);
                }
                $pdo->prepare("UPDATE equipment_models SET deleted_at = NULL, is_active = 1 WHERE id = ?")->execute([$existente['id']]);
                responder(['status' => 'ok', 'message' => 'Modelo registrado correctamente.', 'id' => (int)$existente['id']], 201);
            }

            $pdo->prepare("INSERT INTO equipment_models (category_id, brand_id, name) VALUES (?, ?, ?)")
                ->execute([$categoryId, $brandId, $nombre]);
            responder(['status' => 'ok', 'message' => 'Modelo registrado correctamente.', 'id' => (int)$pdo->lastInsertId()], 201);
        }

        // categorías y marcas (nombre único)
        $dup = $pdo->prepare("SELECT id, deleted_at FROM $tabla WHERE name = ?");
        $dup->execute([$nombre]);
        $existente = $dup->fetch();
        if ($existente) {
            if ($existente['deleted_at'] === null) {
                error("$label ya existe.", 409);
            }
            $pdo->prepare("UPDATE $tabla SET deleted_at = NULL, is_active = 1 WHERE id = ?")->execute([$existente['id']]);
            responder(['status' => 'ok', 'message' => "$label se registró correctamente.", 'id' => (int)$existente['id']], 201);
        }

        $pdo->prepare("INSERT INTO $tabla (name) VALUES (?)")->execute([$nombre]);
        responder(['status' => 'ok', 'message' => "$label se registró correctamente.", 'id' => (int)$pdo->lastInsertId()], 201);
    }

    // ---------------------------------------------------------------- PUT
    if ($method === 'PUT') {
        $in = leerJson();
        $id = (int)($in['id'] ?? 0);
        if ($id <= 0 || !existeActivo($pdo, $tabla, $id)) {
            error('Registro no encontrado.', 404);
        }

        $sets = [];
        $params = [];

        if (array_key_exists('name', $in)) {
            $sets[] = 'name = ?';
            $params[] = validarNombre($in['name'], $resource === 'modelos' ? 120 : 80);
        }
        if (array_key_exists('is_active', $in)) {
            $sets[] = 'is_active = ?';
            $params[] = !empty($in['is_active']) ? 1 : 0;
        }
        if ($resource === 'modelos') {
            if (array_key_exists('category_id', $in)) {
                if (!existeActivo($pdo, 'equipment_categories', (int)$in['category_id'])) {
                    error('Selecciona una categoría válida.');
                }
                $sets[] = 'category_id = ?';
                $params[] = (int)$in['category_id'];
            }
            if (array_key_exists('brand_id', $in)) {
                if (!existeActivo($pdo, 'equipment_brands', (int)$in['brand_id'])) {
                    error('Selecciona una marca válida.');
                }
                $sets[] = 'brand_id = ?';
                $params[] = (int)$in['brand_id'];
            }
        }
        if (!$sets) {
            error('No hay cambios para guardar.');
        }

        $params[] = $id;
        try {
            $pdo->prepare("UPDATE $tabla SET " . implode(', ', $sets) . " WHERE id = ? AND deleted_at IS NULL")->execute($params);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') { // clave única duplicada
                error('Ya existe un registro con ese nombre.', 409);
            }
            throw $e;
        }
        responder(['status' => 'ok', 'message' => 'Cambios guardados correctamente.']);
    }

    // ---------------------------------------------------------------- DELETE
    if ($method === 'DELETE') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0 || !existeActivo($pdo, $tabla, $id)) {
            error('Registro no encontrado.', 404);
        }

        // No dejar modelos huérfanos: categoría o marca con modelos activos no se elimina.
        if ($resource === 'categorias' || $resource === 'marcas') {
            $campo = $resource === 'categorias' ? 'category_id' : 'brand_id';
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM equipment_models WHERE $campo = ? AND deleted_at IS NULL");
            $stmt->execute([$id]);
            if ((int)$stmt->fetchColumn() > 0) {
                error("$label tiene modelos registrados. Elimina o reasigna esos modelos primero.", 409);
            }
        }

        $pdo->prepare("UPDATE $tabla SET deleted_at = NOW() WHERE id = ?")->execute([$id]);
        responder(['status' => 'ok', 'message' => 'Registro eliminado.']);
    }

    error('Método no permitido.', 405);

} catch (PDOException $e) {
    error_log('Error en catalogo_equipos: ' . $e->getMessage());
    error('Ocurrió un error interno en el servidor.', 500);
}
