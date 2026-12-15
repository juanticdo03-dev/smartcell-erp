<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAuth();
requireAdmin();
require_once __DIR__ . '/config/db.php';

$filtro = $_GET['periodo'] ?? null;
$fecha  = $_GET['fecha']   ?? null; // Formato: YYYY-MM-DD
$mes    = $_GET['mes']     ?? null; // Formato: YYYY-MM
$tipo   = strtolower(trim((string) ($_GET['tipo'] ?? 'todos')));

if (!in_array($tipo, ['todos', 'ventas', 'reparaciones'], true)) {
    $tipo = 'todos';
}

/**
 * Construye la cláusula WHERE de fechas para una columna timestamp dada.
 */
function construirFiltroFecha(string $columna, ?string $fecha, ?string $mes, ?string $filtro): array
{
    $condicion = '';
    $params = [];

    if (!empty($fecha) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
        $condicion = " AND DATE({$columna}) = ?";
        $params[] = $fecha;
    } elseif (!empty($mes) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
        $condicion = " AND DATE_FORMAT({$columna}, '%Y-%m') = ?";
        $params[] = $mes;
    } elseif ($filtro === 'dia') {
        $condicion = " AND DATE({$columna}) = CURDATE()";
    } elseif ($filtro === 'mes') {
        $condicion = " AND YEAR({$columna}) = YEAR(CURDATE()) AND MONTH({$columna}) = MONTH(CURDATE())";
    }

    return [$condicion, $params];
}

try {
    $ventas = [];
    $reparaciones = [];

    // =====================================================
    // 1. CONSULTA DE VENTAS
    // =====================================================
    if ($tipo === 'todos' || $tipo === 'ventas') {
        [$condFechaVentas, $paramsVentas] = construirFiltroFecha('s.created_at', $fecha, $mes, $filtro);

        // Comprobar disponibilidad de d.unit_cost y d.deleted_at para compatibilidad
        $hasUnitCost = false;
        $hasDetailDeletedAt = false;
        try {
            $checkCol = $pdo->query("SHOW COLUMNS FROM sale_details LIKE 'unit_cost'");
            $hasUnitCost = ($checkCol && $checkCol->rowCount() > 0);
            $checkDel = $pdo->query("SHOW COLUMNS FROM sale_details LIKE 'deleted_at'");
            $hasDetailDeletedAt = ($checkDel && $checkDel->rowCount() > 0);
        } catch (Throwable $e) {
            $hasUnitCost = false;
            $hasDetailDeletedAt = false;
        }

        $costExpr = $hasUnitCost
            ? "COALESCE(NULLIF(d.unit_cost, 0), NULLIF(p.cost_price, 0), NULLIF(p.purchase_price, 0), 0)"
            : "COALESCE(NULLIF(p.cost_price, 0), NULLIF(p.purchase_price, 0), 0)";

        $detailDeletedFilter = $hasDetailDeletedAt ? "AND d.deleted_at IS NULL" : "";

        $sqlVentas = "SELECT s.id,
                             'venta' AS tipo,
                             'Venta' AS tipo_label,
                             s.sale_code AS codigo,
                             s.sale_code,
                             DATE_FORMAT(s.created_at, '%d/%m/%Y %H:%i:%s') AS fecha_hora,
                             s.created_at AS created_at_raw,
                             s.total_amount AS total_venta,
                             SUM(d.quantity * {$costExpr}) AS total_costo,
                             (s.total_amount - SUM(d.quantity * {$costExpr})) AS ganancia_total,
                             TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS cliente,
                             GROUP_CONCAT(CONCAT(d.quantity, 'x ', p.name) ORDER BY d.id ASC SEPARATOR ', ') AS detalle,
                             NULL AS estado
                      FROM sales s
                      INNER JOIN sale_details d ON s.id = d.sale_id {$detailDeletedFilter}
                      INNER JOIN products p ON d.product_id = p.id
                      LEFT JOIN clients c ON s.client_id = c.id
                      WHERE s.deleted_at IS NULL
                        {$condFechaVentas}
                      GROUP BY s.id
                      ORDER BY s.id DESC";

        $stmtVentas = $pdo->prepare($sqlVentas);
        $stmtVentas->execute($paramsVentas);
        $ventas = $stmtVentas->fetchAll(PDO::FETCH_ASSOC);
    }

    // =====================================================
    // 2. CONSULTA DE REPARACIONES (Misma fórmula de dashboard.php)
    //    Ingreso: r.total_amount
    //    Costo: repuestos en repair_parts (excluyendo canceladas/anuladas)
    // =====================================================
    if ($tipo === 'todos' || $tipo === 'reparaciones') {
        [$condFechaRep, $paramsRep] = construirFiltroFecha('r.created_at', $fecha, $mes, $filtro);

        // Verificar dinámicamente si existe la tabla repair_parts
        $stmtTabla = $pdo->query("
            SELECT TABLE_NAME
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'repair_parts'
            LIMIT 1
        ");
        $tieneRepairParts = (bool) $stmtTabla->fetchColumn();

        if ($tieneRepairParts) {
            $costoRepSubquery = "COALESCE((
                SELECT SUM(rp.quantity * COALESCE(NULLIF(rp.unit_cost, 0), NULLIF(p.cost_price, 0), NULLIF(p.purchase_price, 0), 0))
                FROM repair_parts rp
                LEFT JOIN products p ON p.id = rp.product_id
                WHERE rp.repair_id = r.id
                  AND rp.deleted_at IS NULL
            ), 0)";
        } else {
            $costoRepSubquery = "0";
        }

        $sqlRep = "SELECT r.id,
                          'reparacion' AS tipo,
                          'Reparación' AS tipo_label,
                          r.repair_code AS codigo,
                          r.repair_code AS sale_code,
                          DATE_FORMAT(r.created_at, '%d/%m/%Y %H:%i:%s') AS fecha_hora,
                          r.created_at AS created_at_raw,
                          r.total_amount AS total_venta,
                          {$costoRepSubquery} AS total_costo,
                          (r.total_amount - {$costoRepSubquery}) AS ganancia_total,
                          TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS cliente,
                          TRIM(CONCAT(
                              COALESCE(NULLIF(r.device_description, ''), r.device_type, 'Equipo'),
                              CASE
                                  WHEN COALESCE(r.work_type, '') <> '' THEN CONCAT(' · ', r.work_type)
                                  WHEN COALESCE(r.failure_type, '') <> '' THEN CONCAT(' · ', r.failure_type)
                                  ELSE ''
                              END
                          )) AS detalle,
                          r.status AS estado
                   FROM device_repairs r
                   LEFT JOIN clients c ON r.client_id = c.id
                   WHERE r.deleted_at IS NULL
                     AND LOWER(COALESCE(r.status, '')) NOT IN ('cancelado', 'anulado', 'cancelada', 'anulada')
                     {$condFechaRep}
                   ORDER BY r.id DESC";

        $stmtRep = $pdo->prepare($sqlRep);
        $stmtRep->execute($paramsRep);
        $reparaciones = $stmtRep->fetchAll(PDO::FETCH_ASSOC);
    }

    // =====================================================
    // 3. CONSOLIDACIÓN DE MÉTRICAS Y LISTADO UNIFICADO
    // =====================================================
    $ingresosVen = 0.00;
    $costosVen   = 0.00;
    $gananciaVen = 0.00;

    foreach ($ventas as $v) {
        $ingresosVen += floatval($v['total_venta']);
        $costosVen   += floatval($v['total_costo']);
        $gananciaVen += floatval($v['ganancia_total']);
    }

    $ingresosRep = 0.00;
    $costosRep   = 0.00;
    $gananciaRep = 0.00;

    foreach ($reparaciones as $r) {
        $ingresosRep += floatval($r['total_venta']);
        $costosRep   += floatval($r['total_costo']);
        $gananciaRep += floatval($r['ganancia_total']);
    }

    $operaciones = array_merge($ventas, $reparaciones);
    usort($operaciones, static function (array $a, array $b): int {
        $cmp = strcmp((string) ($b['created_at_raw'] ?? ''), (string) ($a['created_at_raw'] ?? ''));
        if ($cmp !== 0) {
            return $cmp;
        }
        return intval($b['id']) <=> intval($a['id']);
    });

    $totalIngresos = $ingresosVen + $ingresosRep;
    $totalCostos   = $costosVen + $costosRep;
    $totalGanancia = $gananciaVen + $gananciaRep;

    echo json_encode([
        "status" => "ok",
        "tipo"   => $tipo,
        "resumen" => [
            "total_ingresos"       => round($totalIngresos, 2),
            "total_ventas"         => round($totalIngresos, 2),
            "total_costos"         => round($totalCostos, 2),
            "ganancia_neta"        => round($totalGanancia, 2),
            "cantidad_operaciones" => count($operaciones),
            "cantidad_ventas"      => count($operaciones),
            "desglose" => [
                "ventas" => [
                    "cantidad" => count($ventas),
                    "ingresos" => round($ingresosVen, 2),
                    "costos"   => round($costosVen, 2),
                    "ganancia" => round($gananciaVen, 2),
                ],
                "reparaciones" => [
                    "cantidad" => count($reparaciones),
                    "ingresos" => round($ingresosRep, 2),
                    "costos"   => round($costosRep, 2),
                    "ganancia" => round($gananciaRep, 2),
                ],
            ],
        ],
        "data" => $operaciones
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log("Error en reportes: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Ocurrió un error interno en el servidor."
    ], JSON_UNESCAPED_UNICODE);
}
