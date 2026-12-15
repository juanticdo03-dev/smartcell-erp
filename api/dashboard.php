<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config/auth_guard.php';
requireAuth();
requireAdmin();
require_once __DIR__ . '/config/db.php';

// =====================================================
// 1. VALIDACIÓN DE PARÁMETROS Y RANGOS DE FECHA
// =====================================================
$periodosPermitidos = ['hoy', 'ayer', 'antier', 'mes'];
$periodoSolicitado = isset($_GET['periodo']) ? (string) $_GET['periodo'] : 'hoy';
$periodo = in_array($periodoSolicitado, $periodosPermitidos, true) ? $periodoSolicitado : 'hoy';

$mes = isset($_GET['mes']) ? (string) $_GET['mes'] : date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
    $mes = date('Y-m');
}

if ($periodo === 'ayer') {
    $fechaInicio = date('Y-m-d', strtotime('-1 day'));
    $fechaFin = $fechaInicio;
} elseif ($periodo === 'antier') {
    $fechaInicio = date('Y-m-d', strtotime('-2 days'));
    $fechaFin = $fechaInicio;
} elseif ($periodo === 'mes') {
    $fechaInicio = $mes . '-01';
    $fechaFin = date('Y-m-t', strtotime($fechaInicio));
} else {
    $fechaInicio = date('Y-m-d');
    $fechaFin = $fechaInicio;
}

$dtInicio = $fechaInicio . ' 00:00:00';
$dtFin = date('Y-m-d', strtotime($fechaFin . ' +1 day')) . ' 00:00:00';

$paramsRangoFecha = [
    ':fecha_inicio' => $fechaInicio,
    ':fecha_fin' => $fechaFin,
];

$paramsRangoDateTime = [
    ':dt_inicio' => $dtInicio,
    ':dt_fin' => $dtFin,
];

function ejecutarEscalar(PDO $pdo, string $sql, array $params = [])
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

function ejecutarFila(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : [];
}

function ejecutarLista(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

try {

    // =====================================================
    // 2. CONTADORES RÁPIDOS (PERIODO SELECCIONADO)
    // =====================================================
    $ordenesTotales = (int) ejecutarEscalar(
        $pdo,
        "SELECT COUNT(*)
         FROM device_repairs r
         WHERE r.deleted_at IS NULL
           AND r.created_at >= :dt_inicio
           AND r.created_at < :dt_fin",
        $paramsRangoDateTime
    );

    $stockBajo = (int) ejecutarEscalar(
        $pdo,
        "SELECT COUNT(*)
         FROM products
         WHERE deleted_at IS NULL
           AND quantity > 0
           AND quantity <= 5"
    );

    // =====================================================
    // 3. MÉTRICAS FINANCIERAS DEL PERIODO (INGRESOS Y GANANCIA NETA)
    // =====================================================
    $ingresosRep = (float) ejecutarEscalar(
        $pdo,
        "SELECT COALESCE(SUM(r.total_amount), 0)
         FROM device_repairs r
         WHERE r.deleted_at IS NULL
           AND r.created_at >= :dt_inicio
           AND r.created_at < :dt_fin",
        $paramsRangoDateTime
    );

    // Costo real de repuestos/materiales usados en las reparaciones del periodo.
    // Detecta dinámicamente qué tabla de repuestos existe en el esquema activo.
    $tablaRepuestos = (string) ejecutarEscalar(
        $pdo,
        "SELECT TABLE_NAME
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME IN ('repair_parts', 'reparacion_repuestos')
         LIMIT 1"
    );

    $costoRepuestosRep = 0.0;

    if ($tablaRepuestos === 'repair_parts') {
        // Bloque 1: repair_parts
        $costoRepuestosRep = (float) ejecutarEscalar(
            $pdo,
            "SELECT COALESCE(SUM(rp.quantity * COALESCE(NULLIF(rp.unit_cost, 0), NULLIF(p.cost_price, 0), NULLIF(p.purchase_price, 0), 0)), 0)
             FROM repair_parts rp
             INNER JOIN device_repairs r ON r.id = rp.repair_id
             LEFT JOIN products p ON p.id = rp.product_id
             WHERE r.deleted_at IS NULL
               AND rp.deleted_at IS NULL
               AND r.created_at >= :dt_inicio
               AND r.created_at < :dt_fin",
            $paramsRangoDateTime
        );
    } elseif ($tablaRepuestos === 'reparacion_repuestos') {
        // Bloque 2: reparacion_repuestos
        $costoRepuestosRep = (float) ejecutarEscalar(
            $pdo,
            "SELECT COALESCE(SUM(rp.cantidad * COALESCE(NULLIF(rp.costo_unitario, 0), NULLIF(p.cost_price, 0), NULLIF(p.purchase_price, 0), 0)), 0)
             FROM reparacion_repuestos rp
             INNER JOIN device_repairs r ON r.id = rp.reparacion_id
             LEFT JOIN products p ON p.id = rp.producto_id
             WHERE r.deleted_at IS NULL
               AND rp.deleted_at IS NULL
               AND r.created_at >= :dt_inicio
               AND r.created_at < :dt_fin",
            $paramsRangoDateTime
        );
    } else {
        // Bloque 3: inventory_movements (esquema base bd_smartcell)
        $costoRepuestosRep = (float) ejecutarEscalar(
            $pdo,
            "SELECT COALESCE(SUM(im.quantity * COALESCE(NULLIF(p.cost_price, 0), NULLIF(p.purchase_price, 0), 0)), 0)
             FROM inventory_movements im
             INNER JOIN products p ON p.id = im.product_id
             LEFT JOIN device_repairs r ON r.id = im.reference_id
             WHERE im.deleted_at IS NULL
               AND im.type = 'salida'
               AND im.reason = 'uso_tecnico'
               AND (im.reference_id IS NULL OR r.deleted_at IS NULL)
               AND COALESCE(r.created_at, im.created_at) >= :dt_inicio
               AND COALESCE(r.created_at, im.created_at) < :dt_fin",
            $paramsRangoDateTime
        );
    }

    // Ganancia neta de reparaciones (INGRESOS - COSTO REPUESTOS)
    $gananciaRep = $ingresosRep - $costoRepuestosRep;

    // Ventas del periodo (ingresos brutos)
    $ingresosVen = (float) ejecutarEscalar(
        $pdo,
        "SELECT COALESCE(SUM(s.total_amount), 0)
         FROM sales s
         WHERE s.deleted_at IS NULL
           AND s.sale_date BETWEEN :fecha_inicio AND :fecha_fin",
        $paramsRangoFecha
    );

    // Bloque 4: gananciaVen (periodo)
    $resGananciaVen = ejecutarFila(
        $pdo,
        "SELECT
        COALESCE(SUM(
            CASE
                WHEN COALESCE(NULLIF(sd.unit_cost, 0), NULLIF(p.cost_price, 0), NULLIF(p.purchase_price, 0), 0) > 0
                THEN sd.line_total - (sd.quantity * COALESCE(NULLIF(sd.unit_cost, 0), NULLIF(p.cost_price, 0), NULLIF(p.purchase_price, 0), 0))
                ELSE 0
            END
        ), 0) AS ganancia,
        COUNT(DISTINCT CASE
            WHEN COALESCE(NULLIF(sd.unit_cost, 0), NULLIF(p.cost_price, 0), NULLIF(p.purchase_price, 0), 0) <= 0
            THEN s.id
            ELSE NULL
        END) AS ventas_sin_costo
     FROM sale_details sd
     INNER JOIN sales s ON s.id = sd.sale_id
     INNER JOIN products p ON p.id = sd.product_id
     WHERE s.deleted_at IS NULL
       AND sd.deleted_at IS NULL
       AND s.sale_date BETWEEN :fecha_inicio AND :fecha_fin",
        $paramsRangoFecha
    );

    $gananciaVen = (float) ($resGananciaVen['ganancia'] ?? 0);
    $ventasSinCostoPeriodo = (int) ($resGananciaVen['ventas_sin_costo'] ?? 0);

    // =====================================================
    // 4. FALLAS FRECUENTES (ÚLTIMOS 6 MESES)
    // =====================================================
    $fallasFrecuentes = ejecutarLista(
        $pdo,
        "SELECT
            LEFT(COALESCE(NULLIF(failure_type, ''), NULLIF(fault_description, ''), 'Otro'), 45) AS nombre,
            COUNT(*) AS total
         FROM device_repairs
         WHERE deleted_at IS NULL
           AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
         GROUP BY nombre
         ORDER BY total DESC
         LIMIT 5"
    );

    // =====================================================
    // 5. EQUIPOS MÁS REPARADOS (ÚLTIMOS 6 MESES)
    // =====================================================
    $equiposMasReparados = ejecutarLista(
        $pdo,
        "SELECT device_description AS nombre, COUNT(*) AS total
         FROM device_repairs
         WHERE deleted_at IS NULL
           AND device_description <> ''
           AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
         GROUP BY device_description
         ORDER BY total DESC
         LIMIT 5"
    );

    // =====================================================
    // 6. SERVICIOS MÁS REQUERIDOS
    // =====================================================
    $serviciosRequeridos = ejecutarLista(
        $pdo,
        "SELECT
            COALESCE(NULLIF(work_type, ''), CONCAT('Soporte ', device_type)) AS nombre,
            COUNT(*) AS total
         FROM device_repairs
         WHERE deleted_at IS NULL
         GROUP BY nombre
         ORDER BY total DESC
         LIMIT 5"
    );

    // =====================================================
    // 7. REPUESTOS / PRODUCTOS MÁS VENDIDOS
    // =====================================================
    $repuestosUsados = ejecutarLista(
        $pdo,
        "SELECT p.name AS nombre, SUM(sd.quantity) AS total
         FROM sale_details sd
         INNER JOIN sales s ON s.id = sd.sale_id
         INNER JOIN products p ON p.id = sd.product_id
         WHERE s.deleted_at IS NULL
           AND sd.deleted_at IS NULL
         GROUP BY p.id, p.name
         ORDER BY total DESC
         LIMIT 5"
    );

    // =====================================================
    // 8. ALERTAS DE EQUIPOS DEMORADOS (3+ DÍAS EN TALLER)
    // =====================================================
    $equiposDemorados = ejecutarLista(
        $pdo,
        "SELECT
            r.repair_code,
            TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS client_name,
            r.device_description,
            r.status,
            DATEDIFF(CURDATE(), DATE(r.created_at)) AS dias
         FROM device_repairs r
         INNER JOIN clients c ON c.id = r.client_id
         WHERE r.deleted_at IS NULL
           AND r.status IN ('recibido', 'en_reparacion')
           AND DATEDIFF(CURDATE(), DATE(r.created_at)) >= 3
         ORDER BY dias DESC
         LIMIT 6"
    );

    // =====================================================
    // 9. MÉTRICAS GLOBALES DE VENTAS, COMPRAS Y TALLER
    // =====================================================
    $ventasMes = ejecutarFila(
        $pdo,
        "SELECT
            COALESCE(SUM(total_amount), 0) AS total_ventas,
            COUNT(id) AS cantidad_ventas
         FROM sales
         WHERE deleted_at IS NULL
           AND YEAR(sale_date) = YEAR(CURDATE())
           AND MONTH(sale_date) = MONTH(CURDATE())"
    );

    $ventasHoy = ejecutarFila(
        $pdo,
        "SELECT
            COALESCE(SUM(total_amount), 0) AS total,
            COUNT(id) AS cantidad
         FROM sales
         WHERE deleted_at IS NULL
           AND sale_date = CURDATE()"
    );

    $comprasMes = ejecutarFila(
        $pdo,
        "SELECT
            COALESCE(SUM(total_amount), 0) AS total_compras,
            COUNT(id) AS cantidad_compras
         FROM purchases
         WHERE deleted_at IS NULL
           AND YEAR(purchase_date) = YEAR(CURDATE())
           AND MONTH(purchase_date) = MONTH(CURDATE())"
    );

    // Ganancia registrada del mes (con NULLIF completo)
    $gananciaMes = ejecutarFila(
        $pdo,
        "SELECT
            COALESCE(SUM(
                CASE
                    WHEN COALESCE(NULLIF(d.unit_cost, 0), NULLIF(p.cost_price, 0), NULLIF(p.purchase_price, 0), 0) > 0
                    THEN d.line_total - (d.quantity * COALESCE(NULLIF(d.unit_cost, 0), NULLIF(p.cost_price, 0), NULLIF(p.purchase_price, 0), 0))
                    ELSE 0
                END
            ), 0) AS ganancia,
            COUNT(DISTINCT CASE
                WHEN COALESCE(NULLIF(d.unit_cost, 0), NULLIF(p.cost_price, 0), NULLIF(p.purchase_price, 0), 0) <= 0
                THEN s.id
                ELSE NULL
            END) AS ventas_sin_costo
         FROM sale_details d
         INNER JOIN sales s ON s.id = d.sale_id
         INNER JOIN products p ON p.id = d.product_id
         WHERE s.deleted_at IS NULL
           AND d.deleted_at IS NULL
           AND YEAR(s.sale_date) = YEAR(CURDATE())
           AND MONTH(s.sale_date) = MONTH(CURDATE())"
    );

    $taller = ejecutarFila(
        $pdo,
        "SELECT COUNT(id) AS equipos_taller
         FROM device_repairs
         WHERE deleted_at IS NULL
           AND status IN ('recibido', 'en_reparacion')"
    );

    $stock = ejecutarFila(
        $pdo,
        "SELECT
            COUNT(id) AS total_productos,
            COALESCE(SUM(CASE WHEN quantity <= 5 AND quantity > 0 THEN 1 ELSE 0 END), 0) AS productos_alerta,
            COALESCE(SUM(CASE WHEN quantity <= 0 THEN 1 ELSE 0 END), 0) AS sin_stock
         FROM products
         WHERE deleted_at IS NULL"
    );

    $clientes = ejecutarFila(
        $pdo,
        "SELECT COUNT(id) AS total_clientes
         FROM clients
         WHERE deleted_at IS NULL"
    );

    $recientes = ejecutarLista(
        $pdo,
        "SELECT
            r.repair_code,
            r.device_description,
            r.status,
            r.created_at,
            TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS client_name
         FROM device_repairs r
         LEFT JOIN clients c ON r.client_id = c.id
         WHERE r.deleted_at IS NULL
           AND r.status IN ('recibido', 'en_reparacion')
         ORDER BY r.id DESC
         LIMIT 5"
    );

    // =====================================================
    // 10. GRÁFICOS - ÚLTIMOS 6 MESES (VENTAS VS COMPRAS)
    // =====================================================
    $ventasGraficoDB = [];
    foreach (ejecutarLista(
        $pdo,
        "SELECT DATE_FORMAT(sale_date, '%Y-%m') AS periodo,
                COALESCE(SUM(total_amount), 0) AS total
         FROM sales
         WHERE deleted_at IS NULL
           AND sale_date >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
         GROUP BY DATE_FORMAT(sale_date, '%Y-%m')
         ORDER BY periodo ASC"
    ) as $fila) {
        $ventasGraficoDB[$fila['periodo']] = floatval($fila['total']);
    }

    $comprasGraficoDB = [];
    foreach (ejecutarLista(
        $pdo,
        "SELECT DATE_FORMAT(purchase_date, '%Y-%m') AS periodo,
                COALESCE(SUM(total_amount), 0) AS total
         FROM purchases
         WHERE deleted_at IS NULL
           AND purchase_date >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
         GROUP BY DATE_FORMAT(purchase_date, '%Y-%m')
         ORDER BY periodo ASC"
    ) as $fila) {
        $comprasGraficoDB[$fila['periodo']] = floatval($fila['total']);
    }

    $meses = [
        1 => 'Ene',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Abr',
        5 => 'May',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Ago',
        9 => 'Sep',
        10 => 'Oct',
        11 => 'Nov',
        12 => 'Dic'
    ];

    $labels = [];
    $serieVentas = [];
    $serieCompras = [];

    $inicio = new DateTimeImmutable('first day of this month');
    $inicio = $inicio->modify('-5 months');

    for ($i = 0; $i < 6; $i++) {
        $fecha = $inicio->modify("+{$i} months");
        $periodoGrafico = $fecha->format('Y-m');
        $labels[] = $meses[intval($fecha->format('n'))] . ' ' . $fecha->format('y');
        $serieVentas[] = $ventasGraficoDB[$periodoGrafico] ?? 0;
        $serieCompras[] = $comprasGraficoDB[$periodoGrafico] ?? 0;
    }

    // =====================================================
    // 11. HORA DEL SERVIDOR Y ACTIVIDAD RECIENTE
    // =====================================================
    $serverNow = (string) ejecutarEscalar(
        $pdo,
        "SELECT DATE_FORMAT(NOW(), '%d/%m/%Y %H:%i:%s')"
    );

    $actividad = ejecutarLista(
        $pdo,
        "SELECT tipo, titulo, detalle, monto, estado, fecha
         FROM (
             SELECT 'venta' AS tipo, 'Venta registrada' AS titulo,
                    sale_code AS detalle, total_amount AS monto,
                    NULL AS estado, created_at AS fecha
             FROM sales WHERE deleted_at IS NULL

             UNION ALL

             SELECT 'compra' AS tipo, 'Compra registrada' AS titulo,
                    purchase_code AS detalle, total_amount AS monto,
                    NULL AS estado, created_at AS fecha
             FROM purchases WHERE deleted_at IS NULL

             UNION ALL

             SELECT 'reparacion' AS tipo, 'Equipo en taller' AS titulo,
                    CONCAT(repair_code, ' · ', device_description) AS detalle,
                    NULL AS monto, status AS estado, created_at AS fecha
             FROM device_repairs WHERE deleted_at IS NULL

             UNION ALL

             SELECT 'cliente' AS tipo, 'Nuevo cliente' AS titulo,
                    TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) AS detalle,
                    NULL AS monto, NULL AS estado, created_at AS fecha
             FROM clients WHERE deleted_at IS NULL
         ) actividad_general
         ORDER BY fecha DESC
         LIMIT 7"
    );

    // =====================================================
    // 12. MÉTRICAS DE ÓRDENES, ABONOS, COMPRAS Y VENTAS ANUALES
    // =====================================================
    $abonosPeriodo = (float) ejecutarEscalar(
        $pdo,
        "SELECT COALESCE(SUM(r.advance_amount), 0)
         FROM device_repairs r
         WHERE r.deleted_at IS NULL
           AND r.created_at >= :dt_inicio
           AND r.created_at < :dt_fin",
        $paramsRangoDateTime
    );

    $comprasPeriodo = (float) ejecutarEscalar(
        $pdo,
        "SELECT COALESCE(SUM(p.total_amount), 0)
         FROM purchases p
         WHERE p.deleted_at IS NULL
           AND p.purchase_date BETWEEN :fecha_inicio AND :fecha_fin",
        $paramsRangoFecha
    );

    $estadosOrdenes = ejecutarFila(
        $pdo,
        "SELECT
            COALESCE(SUM(CASE WHEN status = 'recibido' THEN 1 ELSE 0 END), 0) AS por_reparar,
            COALESCE(SUM(CASE WHEN status = 'en_reparacion' THEN 1 ELSE 0 END), 0) AS en_proceso,
            COALESCE(SUM(CASE WHEN status IN ('reparado', 'entregado') THEN 1 ELSE 0 END), 0) AS completadas
         FROM device_repairs
         WHERE deleted_at IS NULL"
    );

    $stmtVentasAnuales = $pdo->query(
        "SELECT MONTH(sale_date) AS mes, COALESCE(SUM(total_amount), 0) AS total
         FROM sales
         WHERE deleted_at IS NULL
           AND YEAR(sale_date) = YEAR(CURDATE())
         GROUP BY MONTH(sale_date)"
    );
    $ventasAnuales = $stmtVentasAnuales->fetchAll(PDO::FETCH_KEY_PAIR);

    $serieMensual = [];
    for ($m = 1; $m <= 12; $m++) {
        $serieMensual[] = (float) ($ventasAnuales[$m] ?? 0);
    }

    // =====================================================
    // RESPUESTA JSON UNIFICADA
    // =====================================================
    echo json_encode([
        'status' => 'ok',
        'data' => [
            // --- Dashboard filtrable (periodo seleccionado) ---
            'periodo' => $periodo,
            'mes' => $mes,
            'ordenes_totales' => $ordenesTotales,
            'productos_alerta' => $stockBajo,
            'ingresos_reparaciones' => $ingresosRep,
            'costo_repuestos_reparaciones' => $costoRepuestosRep,
            'ganancia_reparaciones' => $gananciaRep,
            'ingresos_ventas' => $ingresosVen,
            'ganancia_ventas' => $gananciaVen,
            'ventas_sin_costo_periodo' => $ventasSinCostoPeriodo,

            // --- Listados analíticos ---
            'fallas_frecuentes' => $fallasFrecuentes,
            'equipos_mas_reparados' => $equiposMasReparados,
            'servicios_requeridos' => $serviciosRequeridos,
            'repuestos_usados' => $repuestosUsados,
            'equipos_demorados' => $equiposDemorados,

            // --- Métricas globales / clásicas ---
            'total_ventas' => floatval($ventasMes['total_ventas'] ?? 0),
            'cantidad_ventas' => intval($ventasMes['cantidad_ventas'] ?? 0),
            'ventas_hoy' => floatval($ventasHoy['total'] ?? 0),
            'cantidad_ventas_hoy' => intval($ventasHoy['cantidad'] ?? 0),
            'total_compras' => floatval($comprasMes['total_compras'] ?? 0),
            'cantidad_compras' => intval($comprasMes['cantidad_compras'] ?? 0),
            'ganancia_mes' => floatval($gananciaMes['ganancia'] ?? 0),
            'ventas_sin_costo_mes' => intval($gananciaMes['ventas_sin_costo'] ?? 0),
            'equipos_taller' => intval($taller['equipos_taller'] ?? 0),
            'total_productos' => intval($stock['total_productos'] ?? 0),
            'sin_stock' => intval($stock['sin_stock'] ?? 0),
            'total_clientes' => intval($clientes['total_clientes'] ?? 0),
            'server_now' => $serverNow,
            'recientes' => $recientes,
            'actividad' => $actividad,
            'graficos' => [
                'labels' => $labels,
                'ventas' => $serieVentas,
                'compras' => $serieCompras
            ],

            // --- Métricas de órdenes y ventas anuales ---
            'abonos_periodo' => $abonosPeriodo,
            'compras_periodo' => $comprasPeriodo,
            'estados_ordenes' => $estadosOrdenes,
            'ventas_anuales' => $serieMensual,
        ]
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    error_log('Dashboard SmartCell: ' . $e->getMessage());
    echo json_encode([
        'status' => 'error',
        'message' => 'No se pudieron cargar las métricas del panel.'
    ], JSON_UNESCAPED_UNICODE);
}