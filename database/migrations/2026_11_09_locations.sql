-- Migración: Gestión de ubicaciones (tarea 2.5)
-- Crea el catálogo de ubicaciones y lo relaciona con los movimientos de inventario.
-- Se puede correr varias veces sin error.

-- 1) Catálogo de ubicaciones
CREATE TABLE IF NOT EXISTS locations (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(120) NOT NULL,
    address         VARCHAR(255) NULL,
    reference       VARCHAR(255) NULL,
    contact_name    VARCHAR(120) NULL,
    contact_phone   VARCHAR(30)  NULL,
    contact_email   VARCHAR(150) NULL,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at      TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_locations_name (name),
    KEY idx_locations_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2) Datos de prueba (reemplazar por las ubicaciones reales de la empresa)
INSERT IGNORE INTO locations (name, address, reference, contact_name, contact_phone) VALUES
('Almacén Central', 'Av. Principal 123, Lima', 'Frente al grifo', 'Encargado de almacén', '999111222'),
('Tienda Principal', 'Jr. Comercio 456, Lima', 'Al costado del banco', 'Jefe de tienda', '999333444'),
('Taller Técnico', 'Calle Los Pinos 789, Lima', 'Segundo piso', 'Técnico responsable', '999555666');

-- 3) Relación con inventario y traslados
-- Un traslado se registra como 2 movimientos (salida en origen + entrada en destino)
-- unidos por el mismo transfer_code.
ALTER TABLE inventory_movements
    MODIFY COLUMN reason ENUM('venta','compra','uso_tecnico','stock_inicial','ajuste_positivo','ajuste_negativo','traslado') NOT NULL,
    ADD COLUMN IF NOT EXISTS location_id BIGINT UNSIGNED NULL AFTER reference_id,
    ADD COLUMN IF NOT EXISTS transfer_code VARCHAR(40) NULL AFTER location_id,
    ADD KEY IF NOT EXISTS idx_mov_location (location_id),
    ADD KEY IF NOT EXISTS idx_mov_transfer (transfer_code),
    ADD CONSTRAINT fk_mov_location
        FOREIGN KEY IF NOT EXISTS (location_id) REFERENCES locations(id);