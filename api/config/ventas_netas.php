<?php
/**
 * Requiere una CTE ventas(id, total_amount).
 * Asigna el total cobrado entre líneas mediante acumulados para conservar
 * exactamente los centavos, incluso con descuentos y devoluciones sucesivas.
 */
function sqlLineasNetas(): string
{
    return <<<'SQL'
        pesos AS (
            SELECT d.id, d.sale_id, d.product_id, d.quantity,
                   CAST(ROUND(v.total_amount * 100, 0) AS DECIMAL(65,0)) AS total_centavos,
                   CAST(ROUND(d.line_total * 100, 0) AS DECIMAL(65,0)) AS peso_precio
            FROM ventas v
            JOIN sale_details d ON d.sale_id = v.id AND d.deleted_at IS NULL
        ), pesos_linea AS (
            SELECT pesos.*,
                   CASE WHEN SUM(peso_precio) OVER (PARTITION BY sale_id) > 0
                        THEN peso_precio ELSE quantity END AS peso
            FROM pesos
        ), acumulados AS (
            SELECT pesos_linea.*,
                   SUM(peso) OVER (PARTITION BY sale_id) AS peso_total,
                   SUM(peso) OVER (PARTITION BY sale_id ORDER BY id ROWS UNBOUNDED PRECEDING) AS peso_acumulado
            FROM pesos_linea
        ), limites AS (
            SELECT acumulados.*,
                   total_centavos * peso_acumulado * 2 + peso_total AS limite_actual,
                   total_centavos * (peso_acumulado - peso) * 2 + peso_total AS limite_anterior,
                   NULLIF(2 * peso_total, 0) AS divisor
            FROM acumulados
        ), asignaciones AS (
            SELECT limites.*,
                   CAST((limite_actual - MOD(limite_actual, divisor)) / divisor
                        - (limite_anterior - MOD(limite_anterior, divisor)) / divisor
                        AS DECIMAL(65,0)) AS centavos_linea
            FROM limites
        ), devoluciones AS (
            SELECT r.sale_detail_id, SUM(r.quantity) AS cantidad_devuelta,
                   SUM(CAST(ROUND(r.amount * 100, 0) AS DECIMAL(65,0))) AS centavos_devueltos
            FROM sale_returns r JOIN asignaciones a ON a.id = r.sale_detail_id
            GROUP BY r.sale_detail_id
        ), lineas AS (
            SELECT a.*, COALESCE(r.cantidad_devuelta, 0) AS cantidad_devuelta,
                   a.quantity - COALESCE(r.cantidad_devuelta, 0) AS cantidad,
                   COALESCE(r.centavos_devueltos, 0) AS centavos_devueltos
            FROM asignaciones a
            LEFT JOIN devoluciones r ON r.sale_detail_id = a.id
        )
        SQL;
}

function sqlReporteNeto(): string
{
    return 'WITH ventas AS (
        SELECT id, total_amount FROM sales
        WHERE deleted_at IS NULL AND sale_date BETWEEN ? AND ?
    ), ' . sqlLineasNetas() . <<<'SQL'
        , ajustes AS (
            SELECT sale_id, SUM(centavos_devueltos) AS centavos_devueltos
            FROM lineas GROUP BY sale_id
        ), ranking AS (
            SELECT l.product_id, p.name, SUM(l.cantidad) AS unidades,
                   SUM(l.centavos_linea - l.centavos_devueltos) / 100 AS importe
            FROM lineas l JOIN products p ON p.id = l.product_id
            WHERE l.cantidad > 0 OR l.centavos_linea <> l.centavos_devueltos
            GROUP BY l.product_id, p.name
        )
        SELECT 0 AS tipo, NULL AS producto_id, NULL AS producto, COUNT(*) AS cantidad,
               COALESCE(SUM(v.total_amount - COALESCE(a.centavos_devueltos, 0) / 100), 0) AS importe,
               (SELECT COALESCE(SUM(importe), 0) FROM ranking) AS total_lineas,
               COALESCE(SUM(a.centavos_devueltos), 0) / 100 AS ajuste_devoluciones
        FROM ventas v LEFT JOIN ajustes a ON a.sale_id = v.id
        UNION ALL
        SELECT 1, product_id, name, unidades, importe, NULL, NULL FROM ranking
        ORDER BY tipo, cantidad DESC, importe DESC, producto_id
        SQL;
}

/** Redondeo positivo exacto a centavos sin pasar por coma flotante. */
function sqlImporteAcumulado(): string
{
    $numerador = '(centavos_linea * (cantidad_devuelta + CAST(? AS DECIMAL(65,0))) * 2 + quantity)';
    // El parámetro aparece una sola vez en una tabla derivada.
    return 'SELECT calculo.*, CAST((numerador - MOD(numerador, 2 * quantity))
                / (2 * quantity) AS DECIMAL(65,0)) - centavos_devueltos AS importe_devolver
            FROM (SELECT lineas.*, ' . $numerador . ' AS numerador FROM lineas WHERE id = ?) calculo';
}
