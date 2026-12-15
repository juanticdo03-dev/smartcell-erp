-- ============================================================
-- Migracion: pagos Yape/Plin y recuperacion del esquema de ventas
-- Compatible con MariaDB 10.4
-- No elimina ventas ni detalles existentes.
-- No inserta vales de prueba.
-- ============================================================

-- 1. Tabla de vales, necesaria para el codigo actual de ventas.
CREATE TABLE IF NOT EXISTS `vouchers` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(64) NOT NULL,
    `description` VARCHAR(255) NULL,
    `discount_type` ENUM('porcentaje','monto') NOT NULL DEFAULT 'porcentaje',
    `discount_value` DECIMAL(10,2) NOT NULL,
    `min_purchase` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `valid_from` DATE NULL,
    `valid_until` DATE NULL,
    `max_uses` INT UNSIGNED NULL,
    `used_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `vouchers_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Completar las columnas que utiliza api/ventas.php.
ALTER TABLE `sales`
    ADD COLUMN IF NOT EXISTS `payment_method` VARCHAR(32) NOT NULL DEFAULT 'efectivo' AFTER `client_id`,
    ADD COLUMN IF NOT EXISTS `operation_number` VARCHAR(100) NULL AFTER `payment_method`,
    ADD COLUMN IF NOT EXISTS `subtotal_amount` DECIMAL(14,2) NULL AFTER `operation_number`,
    ADD COLUMN IF NOT EXISTS `discount_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER `subtotal_amount`,
    ADD COLUMN IF NOT EXISTS `voucher_id` BIGINT UNSIGNED NULL AFTER `discount_amount`,
    ADD COLUMN IF NOT EXISTS `document_type` VARCHAR(20) NOT NULL DEFAULT 'nota_venta' AFTER `total_amount`,
    ADD COLUMN IF NOT EXISTS `serie` VARCHAR(10) NULL AFTER `document_type`,
    ADD COLUMN IF NOT EXISTS `numero` INT UNSIGNED NULL AFTER `serie`,
    ADD COLUMN IF NOT EXISTS `customer_doc` VARCHAR(20) NULL AFTER `numero`,
    ADD COLUMN IF NOT EXISTS `customer_name` VARCHAR(255) NULL AFTER `customer_doc`,
    ADD COLUMN IF NOT EXISTS `sunat_status` VARCHAR(20) NULL AFTER `customer_name`,
    ADD COLUMN IF NOT EXISTS `hash_cpe` VARCHAR(255) NULL AFTER `sunat_status`,
    ADD COLUMN IF NOT EXISTS `pdf_sunat_url` VARCHAR(500) NULL AFTER `hash_cpe`,
    ADD COLUMN IF NOT EXISTS `sunat_response` LONGTEXT NULL AFTER `pdf_sunat_url`;

-- 3. Completar el subtotal de las ventas antiguas.
UPDATE `sales`
SET `subtotal_amount` = `total_amount`
WHERE `subtotal_amount` IS NULL;

-- 4. Indices necesarios.
ALTER TABLE `sales`
    ADD KEY IF NOT EXISTS `sales_voucher_id_index` (`voucher_id`),
    ADD UNIQUE KEY IF NOT EXISTS `uq_sales_serie_numero` (`serie`, `numero`),
    ADD KEY IF NOT EXISTS `idx_sales_sunat_status` (`sunat_status`);

-- 5. Relacionar vales con ventas, solo si la relacion no existe.
SET @fk_sales_voucher_exists = (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'sales'
      AND CONSTRAINT_NAME = 'fk_sales_voucher'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);

SET @sql_fk_sales_voucher = IF(
    @fk_sales_voucher_exists = 0,
    'ALTER TABLE `sales` ADD CONSTRAINT `fk_sales_voucher` FOREIGN KEY (`voucher_id`) REFERENCES `vouchers` (`id`) ON DELETE SET NULL',
    'SELECT ''La relacion fk_sales_voucher ya existe'' AS resultado'
);

PREPARE stmt_fk_sales_voucher FROM @sql_fk_sales_voucher;
EXECUTE stmt_fk_sales_voucher;
DEALLOCATE PREPARE stmt_fk_sales_voucher;

-- 6. Contadores para boletas y facturas.
CREATE TABLE IF NOT EXISTS `serie_counters` (
    `serie` VARCHAR(10) NOT NULL,
    `ultimo_numero` INT UNSIGNED NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`serie`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `serie_counters` (`serie`, `ultimo_numero`)
VALUES ('BBB1', 0), ('FFF1', 0);

UPDATE `serie_counters` sc
SET sc.ultimo_numero = GREATEST(
    sc.ultimo_numero,
    (
        SELECT COALESCE(MAX(s.numero), 0)
        FROM `sales` s
        WHERE s.serie = sc.serie
    )
);
