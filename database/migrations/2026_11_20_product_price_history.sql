-- Migración: historial de cambios de precio de productos (feature/productos-editar-precio)
-- Guarda el costo y el precio de venta anteriores y nuevos, quién los cambió y cuándo.
-- Se puede correr varias veces sin error. No incluye datos de prueba.

CREATE TABLE IF NOT EXISTS product_price_history (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    product_id  BIGINT UNSIGNED NOT NULL,
    old_cost    DECIMAL(14,2) NOT NULL DEFAULT 0,
    new_cost    DECIMAL(14,2) NOT NULL DEFAULT 0,
    old_sale    DECIMAL(14,2) NOT NULL DEFAULT 0,
    new_sale    DECIMAL(14,2) NOT NULL DEFAULT 0,
    user_id     BIGINT UNSIGNED NULL,
    created_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_price_history_product (product_id, created_at),
    CONSTRAINT fk_price_history_product FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
