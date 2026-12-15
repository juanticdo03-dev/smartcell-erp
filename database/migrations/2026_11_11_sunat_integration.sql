-- Migración: soporte de comprobantes electrónicos SUNAT (boleta/factura)
-- Agrega a `sales` las columnas que ya consume api/ventas.php y helpers/sunat_api.php,
-- y crea `serie_counters` para blindar la generación del número correlativo
-- (evita la condición de carrera de usar MAX(numero) cuando una serie recién empieza).

ALTER TABLE sales
    ADD COLUMN IF NOT EXISTS document_type  VARCHAR(20)  NOT NULL DEFAULT 'nota_venta' AFTER total_amount,
    ADD COLUMN IF NOT EXISTS serie          VARCHAR(10)  NULL AFTER document_type,
    ADD COLUMN IF NOT EXISTS numero         INT UNSIGNED NULL AFTER serie,
    ADD COLUMN IF NOT EXISTS customer_doc   VARCHAR(20)  NULL AFTER numero,
    ADD COLUMN IF NOT EXISTS customer_name  VARCHAR(255) NULL AFTER customer_doc,
    ADD COLUMN IF NOT EXISTS sunat_status   VARCHAR(20)  NULL AFTER customer_name,
    ADD COLUMN IF NOT EXISTS hash_cpe       VARCHAR(255) NULL AFTER sunat_status,
    ADD COLUMN IF NOT EXISTS pdf_sunat_url  VARCHAR(500) NULL AFTER hash_cpe,
    ADD COLUMN IF NOT EXISTS sunat_response LONGTEXT     NULL AFTER pdf_sunat_url;

-- Un mismo número no puede repetirse dentro de una misma serie (boleta/factura).
-- Se permite NULL en ambas columnas para las notas de venta (no llevan serie/numero).
ALTER TABLE sales
    ADD UNIQUE KEY IF NOT EXISTS uq_sales_serie_numero (serie, numero);

-- Índice de apoyo para la futura consulta/reintento de estado SUNAT.
ALTER TABLE sales
    ADD INDEX IF NOT EXISTS idx_sales_sunat_status (sunat_status);

-- Contador atómico por serie: una fila siempre existente por serie,
-- para reservar el correlativo con SELECT ... FOR UPDATE + UPDATE, sin depender de MAX(numero).
CREATE TABLE IF NOT EXISTS serie_counters (
    serie          VARCHAR(10) NOT NULL,
    ultimo_numero  INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at     TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (serie)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sembrar las series por defecto usadas en helpers/sunat_api.php (sunatConfig()).
-- Si en el hosting real las series configuradas por variable de entorno son distintas,
-- agregar aquí la fila correspondiente con el mismo valor de SUNAT_SERIE_BOLETA / SUNAT_SERIE_FACTURA.
INSERT IGNORE INTO serie_counters (serie, ultimo_numero) VALUES
    ('BBB1', 0),
    ('FFF1', 0);

-- Si ya existieran ventas con serie/numero cargadas manualmente antes de esta migración,
-- esto deja el contador sincronizado con el máximo ya usado (no debería aplicar en este proyecto,
-- ya que las columnas no existían, pero se deja por seguridad ante reejecuciones futuras).
UPDATE serie_counters sc
SET ultimo_numero = GREATEST(sc.ultimo_numero, (
    SELECT COALESCE(MAX(s.numero), 0) FROM sales s WHERE s.serie = sc.serie
));
