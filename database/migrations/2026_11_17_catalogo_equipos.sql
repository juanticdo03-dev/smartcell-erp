-- Migración: Catálogo de equipos (categorías, marcas y modelos).
-- Módulo: Jhuliet Quinto Gómez  |  Rama: feature/jhulietcatalogo-equipos
-- Idempotente: se puede correr varias veces sin error.
-- No contiene datos de prueba. Solo datos de referencia (categorías y marcas comunes).
-- Los modelos de ejemplo están aparte, en database/seeds/catalogo_equipos_modelos.sql (opcional).

-- 1) Categorías (coinciden con los valores de device_repairs.device_type)
CREATE TABLE IF NOT EXISTS equipment_categories (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(80) NOT NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at  TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_equipment_categories_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2) Marcas
CREATE TABLE IF NOT EXISTS equipment_brands (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(80) NOT NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at  TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_equipment_brands_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3) Modelos (cada modelo pertenece a una categoría y a una marca)
CREATE TABLE IF NOT EXISTS equipment_models (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    category_id BIGINT UNSIGNED NOT NULL,
    brand_id    BIGINT UNSIGNED NOT NULL,
    name        VARCHAR(120) NOT NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at  TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_equipment_models (category_id, brand_id, name),
    KEY idx_equipment_models_brand (brand_id),
    CONSTRAINT fk_equipment_models_category FOREIGN KEY (category_id) REFERENCES equipment_categories(id),
    CONSTRAINT fk_equipment_models_brand    FOREIGN KEY (brand_id)    REFERENCES equipment_brands(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4) Datos de referencia: categorías
INSERT IGNORE INTO equipment_categories (name) VALUES
('Celular'), ('Tablet'), ('Laptop'), ('Computadora'), ('Otros');

-- 5) Datos de referencia: marcas comunes
INSERT IGNORE INTO equipment_brands (name) VALUES
('Samsung'), ('Apple'), ('Xiaomi'), ('Huawei'), ('Motorola'), ('Oppo'), ('Realme'),
('Honor'), ('ZTE'), ('Tecno'), ('Infinix'), ('Vivo'), ('Nokia'), ('LG'),
('HP'), ('Dell'), ('Lenovo'), ('Asus'), ('Acer'), ('MSI'), ('Microsoft'),
('Toshiba'), ('Gigabyte'), ('Sony');
