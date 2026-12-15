-- ============================================================
-- Migración POS rápido: vales + método de pago en ventas
-- Rama: feature/pos-venta-rapida
-- Guardar en: database/migrations/2026_11_09_pos_vouchers_payment.sql
-- Se puede ejecutar varias veces sin romper nada (IF NOT EXISTS).
-- ============================================================

-- 1) Tabla de vales
CREATE TABLE IF NOT EXISTS vouchers (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`           VARCHAR(64)     NOT NULL,
  `description`    VARCHAR(255)    NULL,
  `discount_type`  ENUM('porcentaje','monto') NOT NULL DEFAULT 'porcentaje',
  `discount_value` DECIMAL(10,2)   NOT NULL,
  `min_purchase`   DECIMAL(14,2)   NOT NULL DEFAULT 0.00,
  `valid_from`     DATE            NULL,
  `valid_until`    DATE            NULL,
  `max_uses`       INT UNSIGNED    NULL COMMENT 'NULL = sin límite',
  `used_count`     INT UNSIGNED    NOT NULL DEFAULT 0,
  `is_active`      TINYINT(1)      NOT NULL DEFAULT 1,
  `created_at`     TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`     TIMESTAMP       NULL DEFAULT NULL,
  `deleted_at`     TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `vouchers_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2) Nuevas columnas en ventas
ALTER TABLE `sales`
  ADD COLUMN IF NOT EXISTS `payment_method`  VARCHAR(32)     NOT NULL DEFAULT 'efectivo' AFTER `client_id`,
  ADD COLUMN IF NOT EXISTS `subtotal_amount` DECIMAL(14,2)   NULL AFTER `payment_method`,
  ADD COLUMN IF NOT EXISTS `discount_amount` DECIMAL(14,2)   NOT NULL DEFAULT 0.00 AFTER `subtotal_amount`,
  ADD COLUMN IF NOT EXISTS `voucher_id`      BIGINT UNSIGNED NULL AFTER `discount_amount`;

-- Índice para consultar ventas por vale
ALTER TABLE `sales`
  ADD KEY IF NOT EXISTS `sales_voucher_id_index` (`voucher_id`);

-- 3) Vales de prueba (BORRAR o dejar solo para pruebas locales)
INSERT IGNORE INTO `vouchers`
  (`code`, `description`, `discount_type`, `discount_value`, `min_purchase`, `valid_from`, `valid_until`, `max_uses`, `is_active`, `created_at`, `updated_at`)
VALUES
  ('VALE10',    '10% de descuento',            'porcentaje', 10.00,  0.00, '2026-01-01', '2026-12-31', NULL, 1, NOW(), NOW()),
  ('DESC20',    'S/ 20 de descuento',          'monto',      20.00, 100.00, '2026-01-01', '2026-12-31', 50,   1, NOW(), NOW()),
  ('VENCIDO',   'Vale vencido (prueba)',       'porcentaje', 15.00,  0.00, '2025-01-01', '2025-06-30', NULL, 1, NOW(), NOW()),
  ('INACTIVO',  'Vale desactivado (prueba)',   'porcentaje',  5.00,  0.00, NULL,         NULL,         NULL, 0, NOW(), NOW());
