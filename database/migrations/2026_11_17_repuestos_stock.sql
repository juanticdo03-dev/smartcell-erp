-- Migración: Gestión de repuestos (feature/jhon-repuestos-stock)
-- Los repuestos son productos de la categoría 'Repuestos'.
-- 1) Stock mínimo por producto, para avisar cuando un repuesto se está acabando.
-- 2) Repuestos usados en cada reparación (consumo). Al quitar uno se marca deleted_at,
--    se guarda quién lo quitó (removed_by) y su stock vuelve al inventario.
-- Se puede correr varias veces sin error. No incluye datos de prueba.

ALTER TABLE products
    ADD COLUMN IF NOT EXISTS min_stock INT UNSIGNED NULL DEFAULT NULL AFTER quantity;

CREATE TABLE IF NOT EXISTS repair_parts (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    repair_id   BIGINT UNSIGNED NOT NULL,
    product_id  BIGINT UNSIGNED NOT NULL,
    quantity    INT UNSIGNED NOT NULL,
    unit_cost   DECIMAL(14,2) NOT NULL DEFAULT 0,
    unit_price  DECIMAL(12,2) NOT NULL DEFAULT 0,
    user_id     BIGINT UNSIGNED NULL,
    removed_by  BIGINT UNSIGNED NULL,
    created_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at  TIMESTAMP NULL DEFAULT NULL,
    KEY idx_repair_parts_repair (repair_id),
    KEY idx_repair_parts_product (product_id),
    CONSTRAINT fk_repair_parts_repair  FOREIGN KEY (repair_id)  REFERENCES device_repairs(id),
    CONSTRAINT fk_repair_parts_product FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Para bases donde ya se creó repair_parts con una versión anterior de esta migración
ALTER TABLE repair_parts
    ADD COLUMN IF NOT EXISTS removed_by BIGINT UNSIGNED NULL AFTER user_id;
