<?php

declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
require_once __DIR__ . '/config/auth_guard.php';
requireAuth();
// El token CSRF vive en $_SESSION: garantizar que la sesión esté activa
// (no duplica la lógica de auth_guard.php, solo evita un fallo silencioso).
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
/**
 * Respuesta JSON estándar. Termina la ejecución.
 */
function garResponder(int $codigo, array $contenido): void
{
    http_response_code($codigo);
    echo json_encode(
        $contenido,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}
/**
 * Respuesta de error. Termina la ejecución.
 */
function garError(int $codigo, string $mensaje): void
{
    garResponder($codigo, [
        'status'  => 'error',
        'message' => $mensaje
    ]);
}
/**
 * Validación de identificadores positivos. Devuelve 0 si no es válido.
 */
function garEnteroPositivo($valor): int
{
    if (!is_int($valor) && !is_string($valor)) {
        return 0;
    }
    if (!preg_match('/^[1-9][0-9]*$/D', (string) $valor)) {
        return 0;
    }
    $resultado = filter_var((string) $valor, FILTER_VALIDATE_INT);
    return $resultado === false ? 0 : $resultado;
}
/**
 * Validar fechas reales con formato YYYY-MM-DD.
 */
function garFecha($valor): ?string
{
    if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $valor)) {
        return null;
    }
    if ((int) substr($valor, 0, 4) < 1000) {
        return null;
    }
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    if (!$fecha instanceof DateTimeImmutable || $fecha->format('Y-m-d') !== $valor) {
        return null;
    }
    return $valor;
}
/**
 * Leer los datos JSON enviados por JavaScript.
 * Compatible con PHP 8.0 (no usa array_is_list).
 */
function garLeerJson(): array
{
    $tipo = strtolower(
        trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0])
    );
    if ($tipo !== 'application/json') {
        garError(415, 'Se requiere Content-Type: application/json.');
    }
    $raw = file_get_contents('php://input', false, null, 0, 16385);
    if ($raw === false || strlen($raw) > 16384) {
        garError(413, 'La solicitud supera el tamaño permitido.');
    }
    try {
        $objeto = json_decode($raw, false, 32, JSON_THROW_ON_ERROR);
        if (!is_object($objeto)) {
            garError(422, 'Los datos deben enviarse como un objeto JSON.');
        }
        $datos = (array) $objeto;
    } catch (JsonException $e) {
        garError(400, 'Los datos JSON no son válidos.');
    }
    // Debe ser un objeto JSON ({...}), no un escalar ni una lista ([...]).
    if (
        !is_array($datos) ||
        ($datos !== [] && array_keys($datos) === range(0, count($datos) - 1))
    ) {
        garError(422, 'Los datos deben enviarse como un objeto JSON.');
    }
    return $datos;
}
/**
 * Validar los campos de una garantía.
 * $origenActual: source_repair_id ya guardado (solo en edición). La
 * confirmación humana solo se exige cuando el origen cambia.
 *
 * @return_ array{0:_string_,1:_string_,2:_string_,3:_?string_,4:_?int_}
 */
function garCampos(array $datos, ?int $origenActual = null): array
{
    $tipo = $datos['warranty_type'] ?? null;
    if (!is_string($tipo) || !in_array($tipo, ['reparacion', 'fabrica', 'tienda'], true)) {
        garError(422, 'Selecciona un tipo de garantía válido.');
    }
    $desde = garFecha($datos['starts_on'] ?? null);
    $hasta = garFecha($datos['ends_on'] ?? null);
    if ($desde === null || $hasta === null) {
        garError(422, 'Las fechas de inicio y vencimiento no son válidas.');
    }
    if ($hasta < $desde) {
        garError(422, 'La fecha de vencimiento debe ser igual o posterior al inicio.');
    }
    $notas = $datos['coverage_notes'] ?? '';
    if ($notas === null) {
        $notas = '';
    }
    if (!is_string($notas)) {
        garError(422, 'Las observaciones deben ser texto.');
    }
    $notas = trim($notas);
    $largo = function_exists('mb_strlen')
        ? mb_strlen($notas, 'UTF-8')
        : preg_match_all('/./us', $notas);
    if ($largo === false || $largo > 500) {
        garError(422, 'Las observaciones no pueden superar 500 caracteres.');
    }
    $origen = $datos['source_repair_id'] ?? null;
    $origen = ($origen === '' || $origen === null)
        ? null
        : garEnteroPositivo($origen);
    if ($origen === 0) {
        garError(422, 'La reparación anterior no es válida.');
    }
    if (
        $origen !== null &&
        $origen !== $origenActual &&
        ($datos['confirm_same_device'] ?? false) !== true
    ) {
        garError(422, 'Debes confirmar que ambas reparaciones corresponden al mismo equipo.');
    }
    return [
        $tipo,
        $desde,
        $hasta,
        $notas === '' ? null : $notas,
        $origen
    ];
}
/**
 * Buscar una reparación activa.
 */
function garBuscarReparacion(PDO $pdo, int $id): ?array
{
    $consulta = $pdo->prepare(
        'SELECT id, client_id, device_type, device_description, created_at
         FROM device_repairs
         WHERE id = ?
           AND deleted_at IS NULL
         LIMIT 1'
    );
    $consulta->execute([$id]);
    $resultado = $consulta->fetch(PDO::FETCH_ASSOC);
    return $resultado ?: null;
}
/**
 * Normalizar texto para comparar equipos.
 */
function garNormalizar($valor): string
{
    $texto = trim((string) $valor);
    return function_exists('mb_strtolower')
        ? mb_strtolower($texto, 'UTF-8')
        : strtolower($texto);
}
/**
 * Validar la reparación anterior (origen de la garantía).
 */
function garValidarOrigen(
    PDO $pdo,
    int $reparacionId,
    ?int $origenId,
    string $inicio,
    string $fin
): void {
    if ($origenId === null) {
        return;
    }
    if ($origenId === $reparacionId) {
        garError(422, 'La reparación anterior debe ser distinta de la actual.');
    }
    $actual   = garBuscarReparacion($pdo, $reparacionId);
    $anterior = garBuscarReparacion($pdo, $origenId);
    if ($actual === null || $anterior === null) {
        garError(404, 'No se encontró la reparación actual o la anterior.');
    }
    if ((string) $actual['client_id'] !== (string) $anterior['client_id']) {
        garError(422, 'Ambas órdenes deben pertenecer al mismo cliente.');
    }
    // La orden de origen debe ser realmente anterior a la actual.
    if (
        !empty($actual['created_at']) &&
        !empty($anterior['created_at']) &&
        $anterior['created_at'] > $actual['created_at']
    ) {
        garError(422, 'La reparación de origen no puede ser posterior a la orden actual.');
    }
    // Coincidir en modelo y tipo NO demuestra identidad: además se exige
    // la confirmación humana recibida en garCampos().
    if (
        garNormalizar($actual['device_type']) !== garNormalizar($anterior['device_type']) ||
        garNormalizar($actual['device_description']) !== garNormalizar($anterior['device_description'])
    ) {
        garError(422, 'El tipo y la descripción del equipo no coinciden. Verifica el equipo antes de vincular una garantía.');
    }
    $consulta = $pdo->prepare(
        'SELECT starts_on, ends_on
         FROM repair_warranties
         WHERE repair_id = ?
           AND is_void = 0
           AND (manual_status IS NULL OR manual_status = \'vigente\')
           AND CURDATE() BETWEEN starts_on AND ends_on
         LIMIT 1'
    );
    $consulta->execute([$origenId]);
    $garantiaOrigen = $consulta->fetch(PDO::FETCH_ASSOC);
    if (!$garantiaOrigen) {
        garError(422, 'La reparación anterior no tiene una garantía vigente para transferir.');
    }
    // La cobertura heredada no puede empezar antes ni terminar después
    // que la garantía original. substr() por si la columna fuese DATETIME.
    $origenInicio = substr((string) $garantiaOrigen['starts_on'], 0, 10);
    $origenFin    = substr((string) $garantiaOrigen['ends_on'], 0, 10);
    if ($inicio < $origenInicio || $fin > $origenFin) {
        garError(422, 'Las fechas deben estar dentro de la vigencia de la garantía de origen.');
    }
}
/**
 * Detectar posibles garantías anteriores del mismo cliente, tipo y modelo.
 * Nunca afirmar que es el mismo dispositivo sin IMEI/serie y validación humana.
 */
function garSugerencias(PDO $pdo, int $repairId): array
{
    $actual = garBuscarReparacion($pdo, $repairId);
    if ($actual === null) {
        garError(404, 'La reparación seleccionada no existe.');
    }
    $sql = 'SELECT
                a.id AS source_repair_id,
                a.repair_code AS source_repair_code,
                a.device_description,
                w.warranty_type,
                w.starts_on,
                w.ends_on
            FROM device_repairs a
            INNER JOIN repair_warranties w ON w.repair_id = a.id
            WHERE a.deleted_at IS NULL
              AND a.client_id = ?
              AND a.id <> ?
              AND a.device_type = ?
              AND TRIM(a.device_description) = ?
              AND w.is_void = 0
              AND (w.manual_status IS NULL OR w.manual_status = \'vigente\')
              AND CURDATE() BETWEEN w.starts_on AND w.ends_on';
    $params = [
        $actual['client_id'],
        $repairId,
        $actual['device_type'],
        trim((string) $actual['device_description'])
    ];
    // La orden anterior no puede ser posterior a la actual.
    if (!empty($actual['created_at'])) {
        $sql .= ' AND (a.created_at IS NULL OR a.created_at <= ?)';
        $params[] = $actual['created_at'];
    }
    $sql .= ' ORDER BY w.ends_on DESC, a.id DESC LIMIT 10';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
/**
 * Usa exclusivamente el permiso centralizado existente.
 * No duplica la lógica de roles ni modifica auth_guard.php.
 */
function garPuedeEditar(): bool
{
    return function_exists('currentUserIsAdmin')
        && currentUserIsAdmin();
}
/**
 * Método HTTP.
 */
$metodo = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($metodo, ['GET', 'POST', 'PUT'], true)) {
    header('Allow: GET, POST, PUT');
    garError(405, 'Método HTTP no permitido.');
}
/**
 * Protección de operaciones de escritura: administrador + CSRF.
 */
if ($metodo !== 'GET') {
    requireAdmin();
    $recibido = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $esperado = $_SESSION['warranty_csrf_token'] ?? '';
    if (
        !is_string($recibido) ||
        !is_string($esperado) ||
        $esperado === '' ||
        !hash_equals($esperado, $recibido)
    ) {
        garError(403, 'Token de seguridad inválido. Recarga la página.');
    }
}
/**
 * Estado de la garantía calculado en MySQL.
 */
$estadoSql = "CASE
    WHEN w.id IS NULL THEN 'sin_garantia'
    WHEN w.is_void = 1 THEN 'anulada'
    WHEN w.manual_status IN ('pendiente', 'vencida') THEN w.manual_status
    WHEN CURDATE() < w.starts_on THEN 'pendiente'
    WHEN CURDATE() > w.ends_on THEN 'vencida'
    ELSE 'vigente'
END";
/**
 * Prioridad alta: órdenes abiertas con garantía vigente.
 */
$prioridadSql = "CASE
    WHEN r.status IN ('recibido', 'en_reparacion', 'en_observacion')
        AND ($estadoSql) = 'vigente'
        THEN CASE WHEN w.source_repair_id IS NOT NULL THEN 2 ELSE 1 END
    ELSE 0
END";
try {
    /**
     * Conexión PDO de SmartCell (dentro del try para capturar fallos de conexión).
     */
    require_once __DIR__ . '/config/db.php';
    if (!isset($pdo) || !$pdo instanceof PDO) {
        throw new RuntimeException('Conexión PDO no disponible.');
    }
    /**
     * GET: CONSULTAR GARANTÍAS
     */
    if ($metodo === 'GET') {
        $accionGet = $_GET['action'] ?? 'list';
        if (!is_string($accionGet) || !in_array($accionGet, ['list', 'suggestions', 'repair_detail'], true)) {
            garError(422, 'Consulta no permitida.');
        }
        // Consulta de cliente por ID, para identificar la orden en el formulario.
        if ($accionGet === 'repair_detail') {
            $reparacionId = garEnteroPositivo($_GET['repair_id'] ?? null);
            if ($reparacionId === 0) {
                garError(422, 'Indica una reparación válida.');
            }
            $detalle = $pdo->prepare("SELECT r.id AS repair_id, r.repair_code,
                TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS client_name
                FROM device_repairs r
                LEFT JOIN clients c ON r.client_id = c.id
                WHERE r.id = ? AND r.deleted_at IS NULL LIMIT 1");
            $detalle->execute([$reparacionId]);
            $registro = $detalle->fetch(PDO::FETCH_ASSOC);
            if (!$registro) {
                garError(404, 'No se encontró la reparación.');
            }
            garResponder(200, ['status' => 'ok', 'data' => $registro]);
        }
        if ($accionGet === 'suggestions') {
            $reparacionId = garEnteroPositivo($_GET['repair_id'] ?? null);
            if ($reparacionId === 0) {
                garError(422, 'Indica una reparación válida.');
            }
            garResponder(200, [
                'status'                   => 'ok',
                'data'                     => garSugerencias($pdo, $reparacionId),
                'verified_device_identity' => false,
                'message'                  => 'Las coincidencias son sugerencias: confirma la identidad física del equipo antes de vincularlas.'
            ]);
        }
        $busqueda = $_GET['q'] ?? '';
        $filtro   = $_GET['estado'] ?? 'todos';
        $tipoFiltro = $_GET['tipo'] ?? 'todos';
        if (!is_string($tipoFiltro) || !in_array($tipoFiltro, ['todos', 'reparacion', 'fabrica', 'tienda'], true)) {
            garError(422, 'Tipo de garantía inválido.');
        }
        if (!is_string($busqueda) || !is_string($filtro)) {
            garError(422, 'Los filtros no son válidos.');
        }
        $busqueda = trim($busqueda);
        if (strlen($busqueda) > 80) {
            garError(422, 'La búsqueda no puede superar 80 bytes.');
        }
        $filtrosPermitidos = ['todos', 'vigente', 'vencida', 'sin_garantia', 'pendiente', 'anulada', 'retornos', 'por_vencer'];
        if (!in_array($filtro, $filtrosPermitidos, true)) {
            garError(422, 'Estado de garantía inválido.');
        }
        $pagina = garEnteroPositivo($_GET['pagina'] ?? '1');
        if ($pagina === 0 || $pagina > 100000) {
            garError(422, 'La página solicitada no es válida.');
        }
        $porPagina  = 25;
        $where      = ' WHERE r.deleted_at IS NULL';
        $parametros = [];
        /**
         * Búsqueda por código o dispositivo.
         */
        if ($busqueda !== '') {
            $seguro = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $busqueda);
            $where .= " AND (
                    r.repair_code LIKE ? ESCAPE '!'
                    OR r.device_description LIKE ? ESCAPE '!'
                    OR TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) LIKE ? ESCAPE '!'
                )";
            $parametros = array_fill(0, 3, '%' . $seguro . '%');
        }
        if ($tipoFiltro !== 'todos') {
            $where .= ' AND w.warranty_type = ?';
            $parametros[] = $tipoFiltro;
        }
        $join = '
            FROM device_repairs r
            LEFT JOIN clients c ON r.client_id = c.id
            LEFT JOIN repair_warranties w
                ON w.repair_id = r.id
        ';
        /**
         * Resumen global (respeta la búsqueda).
         */
        $statsSql = "
            SELECT
                COUNT(*) AS total,
                COALESCE(SUM(($estadoSql) = 'vigente'), 0)      AS vigente,
                COALESCE(SUM(($estadoSql) = 'vencida'), 0)      AS vencida,
                COALESCE(SUM(($estadoSql) = 'pendiente'), 0)    AS pendiente,
                COALESCE(SUM(($estadoSql) = 'anulada'), 0)      AS anulada,
                COALESCE(SUM(($estadoSql) = 'sin_garantia'), 0) AS sin_garantia,
                COALESCE(SUM(($prioridadSql) > 0), 0) AS prioritarias,
                COALESCE(SUM(($prioridadSql) = 2), 0) AS retornos,
                COALESCE(SUM(($estadoSql) = 'vigente' AND DATEDIFF(w.ends_on, CURDATE()) BETWEEN 0 AND 7), 0) AS por_vencer
            $join
            $where
        ";
        $resumen = $pdo->prepare($statsSql);
        $resumen->execute($parametros);
        $totales = $resumen->fetch(PDO::FETCH_ASSOC);
        if (!is_array($totales)) {
            $totales = [
                'total' => 0,
                'vigente' => 0,
                'vencida' => 0,
                'pendiente' => 0,
                'anulada' => 0,
                'sin_garantia' => 0,
                'prioritarias' => 0,
                'retornos' => 0,
                'por_vencer' => 0
            ];
        }
        /**
         * Paginación.
         */
        $totalFiltrado = $filtro === 'todos'
            ? (int) $totales['total']
            : (int) $totales[$filtro];
        $paginas = max(1, (int) ceil($totalFiltrado / $porPagina));
        $pagina  = min($pagina, $paginas);
        $offset  = ($pagina - 1) * $porPagina;
        $whereFiltrado       = $where;
        $parametrosFiltrados = $parametros;
        if ($filtro === 'retornos') {
            $whereFiltrado .= " AND ($prioridadSql) = 2";
        } elseif ($filtro === 'por_vencer') {
            $whereFiltrado .= " AND ($estadoSql) = 'vigente' AND DATEDIFF(w.ends_on, CURDATE()) BETWEEN 0 AND 7";
        } elseif ($filtro !== 'todos') {
            $whereFiltrado .= " AND ($estadoSql) = ?";
            $parametrosFiltrados[] = $filtro;
        }
        /**
         * Listado.
         */
        $sql = "
            SELECT
                r.id AS repair_id,
                r.repair_code,
                TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS client_name,
                r.device_description,
                r.device_type,
                r.status AS repair_status,
                r.created_at,
                w.id AS warranty_id,
                w.source_repair_id,
                w.warranty_type,
                w.starts_on,
                w.ends_on,
                w.coverage_notes,
                w.is_void,
                w.manual_status,
                $estadoSql AS warranty_status,
                $prioridadSql AS priority
            $join
            $whereFiltrado
            ORDER BY priority DESC, r.created_at DESC, r.id DESC
            LIMIT ? OFFSET ?
        ";
        $lista  = $pdo->prepare($sql);
        $indice = 1;
        foreach ($parametrosFiltrados as $valor) {
            $lista->bindValue($indice++, $valor, PDO::PARAM_STR);
        }
        $lista->bindValue($indice++, $porPagina, PDO::PARAM_INT);
        $lista->bindValue($indice, $offset, PDO::PARAM_INT);
        $lista->execute();
        /**
         * Permisos de edición y token CSRF.
         */
        $admin = garPuedeEditar();
        if ($admin && empty($_SESSION['warranty_csrf_token'])) {
            $_SESSION['warranty_csrf_token'] = bin2hex(random_bytes(32));
        }
        garResponder(200, [
            'status'     => 'ok',
            'data'       => $lista->fetchAll(PDO::FETCH_ASSOC),
            'can_edit'   => $admin,
            'csrf_token' => $admin ? $_SESSION['warranty_csrf_token'] : null,
            'meta'       => [
                'hoy'            => (string) $pdo->query('SELECT CURDATE()')->fetchColumn(),
                'pagina'         => $pagina,
                'por_pagina'     => $porPagina,
                'paginas'        => $paginas,
                'total_filtrado' => $totalFiltrado,
                'totales'        => array_map('intval', $totales)
            ]
        ]);
    }
    /**
     * Leer datos para POST o PUT.
     */
    $datos = garLeerJson();
    /**
     * POST: REGISTRAR GARANTÍA
     */
    if ($metodo === 'POST') {
        $reparacionId = garEnteroPositivo($datos['repair_id'] ?? null);
        if ($reparacionId === 0) {
            garError(422, 'Selecciona una reparación válida.');
        }
        if (garBuscarReparacion($pdo, $reparacionId) === null) {
            garError(404, 'No se encontró la reparación.');
        }
        // Evitar duplicados: una garantía por orden.
        $existe = $pdo->prepare(
            'SELECT id FROM repair_warranties WHERE repair_id = ? LIMIT 1'
        );
        $existe->execute([$reparacionId]);
        if ($existe->fetchColumn() !== false) {
            garError(409, 'Esta reparación ya tiene una garantía registrada. Edítala en lugar de crear otra.');
        }
        [$tipo, $desde, $hasta, $notas, $origen] = garCampos($datos);
        garValidarOrigen($pdo, $reparacionId, $origen, $desde, $hasta);
        $stmt = $pdo->prepare(
            'INSERT INTO repair_warranties (
                repair_id,
                source_repair_id,
                warranty_type,
                starts_on,
                ends_on,
                coverage_notes
            ) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$reparacionId, $origen, $tipo, $desde, $hasta, $notas]);
        garResponder(201, [
            'status'  => 'ok',
            'message' => 'Garantía registrada correctamente.'
        ]);
    }
    /**
     * PUT: localizar la garantía.
     */
    $garantiaId = garEnteroPositivo($datos['warranty_id'] ?? null);
    if ($garantiaId === 0) {
        garError(422, 'Indica una garantía válida.');
    }
    $stmt = $pdo->prepare(
        'SELECT repair_id, source_repair_id, starts_on, ends_on
         FROM repair_warranties
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->execute([$garantiaId]);
    $garantiaActual = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$garantiaActual) {
        garError(404, 'Garantía no encontrada.');
    }
    $reparacionId = (int) $garantiaActual['repair_id'];
    if (garBuscarReparacion($pdo, $reparacionId) === null) {
        garError(404, 'La reparación asociada no está disponible.');
    }
    $origenActual = $garantiaActual['source_repair_id'] !== null
        ? (int) $garantiaActual['source_repair_id']
        : null;
    $accion = $datos['action'] ?? null;
    // Cambiar el estado sin modificar fechas, tipo, origen u observaciones.
    if ($accion === 'set_status') {
        $modo = $datos['manual_status'] ?? null;
        if (!is_string($modo) || !in_array($modo, ['automatico', 'vigente', 'pendiente', 'vencida', 'anulada'], true)) {
            garError(422, 'Selecciona un estado válido.');
        }
        if ($modo === 'vigente') {
            $hoy = (string) $pdo->query('SELECT CURDATE()')->fetchColumn();
            if (
                $hoy < substr((string) $garantiaActual['starts_on'], 0, 10) ||
                $hoy > substr((string) $garantiaActual['ends_on'], 0, 10)
            ) {
                garError(422, 'No se puede activar fuera de las fechas de cobertura. Revisa la vigencia en Editar.');
            }
        }
        $anulada = $modo === 'anulada' ? 1 : 0;
        $manual = in_array($modo, ['vigente', 'pendiente', 'vencida'], true) ? $modo : null;
        $stmt = $pdo->prepare('UPDATE repair_warranties SET manual_status = ?, is_void = ? WHERE id = ?');
        $stmt->execute([$manual, $anulada, $garantiaId]);
        garResponder(200, ['status' => 'ok', 'message' => 'Estado de garantía actualizado correctamente.']);
    }
    /**
     * PUT: ANULAR O REACTIVAR.
     */
    if ($accion === 'toggle') {
        if (
            !array_key_exists('is_void', $datos) ||
            !in_array($datos['is_void'], [0, 1], true)
        ) {
            garError(422, 'El estado de anulación no es válido.');
        }

        $anulada = (int) $datos['is_void'];
        $stmt = $pdo->prepare(
            'UPDATE repair_warranties
         SET is_void = ?, manual_status = NULL
         WHERE id = ?'
        );
        $stmt->execute([$anulada, $garantiaId]);
        garResponder(200, [
            'status' => 'ok',
            'message' => $anulada
                ? 'Garantía anulada correctamente.'
                : 'Garantía reactivada correctamente.'
        ]);
    }
    /**
     * PUT: EDITAR GARANTÍA.
     */
    if ($accion !== 'update') {
        garError(422, 'La acción indicada no es válida.');
    }
    [$tipo, $desde, $hasta, $notas, $origen] = garCampos($datos, $origenActual);
    // Solo se revalida el origen si cambió: así se pueden corregir notas o
    // fechas de una garantía heredada aunque la original ya haya vencido.
    if ($origen !== $origenActual || ($origen !== null && ($desde !== substr((string) $garantiaActual['starts_on'], 0, 10) || $hasta !== substr((string) $garantiaActual['ends_on'], 0, 10)))) {
        garValidarOrigen($pdo, $reparacionId, $origen, $desde, $hasta);
    }
    $stmt = $pdo->prepare(
        'UPDATE repair_warranties
         SET
            source_repair_id = ?,
            warranty_type = ?,
            starts_on = ?,
            ends_on = ?,
            coverage_notes = ?
         WHERE id = ?'
    );
    $stmt->execute([$origen, $tipo, $desde, $hasta, $notas, $garantiaId]);
    garResponder(200, [
        'status'  => 'ok',
        'message' => 'Garantía actualizada correctamente.'
    ]);
} catch (PDOException $e) {
    error_log('[SmartCell Garantías] ' . $e->getMessage());
    $sqlState = (string) $e->getCode();
    $driver   = $e->errorInfo[1] ?? null;
    // Servidor MySQL apagado o credenciales/host incorrectos.
    if (in_array($driver, [2002, 2003, 2006, 2013], true) || $sqlState === 'HY000' && $driver === null) {
        garError(503, 'No se pudo conectar con la base de datos. Verifica que MySQL esté activo.');
    }
    if ($sqlState === '23000') {
        garError(409, 'La reparación ya tiene garantía o hay una referencia inválida.');
    }
    if ($sqlState === '42S02' || $driver === 1146) {
        garError(503, 'Falta la tabla repair_warranties. Coordina su migración con el responsable de base de datos.');
    }
    if ($sqlState === '42S22' || $driver === 1054) {
        garError(503, 'Falta una columna requerida. Verifica la estructura y aplica la migración de estado manual si está pendiente.');
    }
    garError(500, 'Error de base de datos al gestionar garantías.');
} catch (Throwable $e) {
    error_log('[SmartCell Garantías] ' . $e->getMessage());
    garError(500, 'No fue posible completar la operación.');
}
