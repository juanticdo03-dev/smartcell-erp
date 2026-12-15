-- Seed OPCIONAL: modelos comunes para arrancar el catálogo.
-- Requiere haber corrido antes database/migrations/2026_11_17_catalogo_equipos.sql
-- Idempotente (INSERT IGNORE). No se incluye en las migraciones para no subir datos de prueba activos.

INSERT IGNORE INTO equipment_models (category_id, brand_id, name)
SELECT c.id, b.id, v.model
FROM (
  SELECT 'Celular' AS cat, 'Samsung' AS brand, 'Galaxy A12' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Samsung' AS brand, 'Galaxy A14' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Samsung' AS brand, 'Galaxy A34' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Samsung' AS brand, 'Galaxy S23' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Samsung' AS brand, 'Galaxy S23 Ultra' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Apple' AS brand, 'iPhone 11' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Apple' AS brand, 'iPhone 12' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Apple' AS brand, 'iPhone 13' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Apple' AS brand, 'iPhone 14' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Apple' AS brand, 'iPhone 15' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Xiaomi' AS brand, 'Redmi Note 11' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Xiaomi' AS brand, 'Redmi Note 12' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Xiaomi' AS brand, 'Redmi 12' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Xiaomi' AS brand, 'Poco X5 Pro' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Motorola' AS brand, 'Moto G23' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Motorola' AS brand, 'Moto G54' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Motorola' AS brand, 'Moto E13' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Huawei' AS brand, 'Y9 Prime' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Huawei' AS brand, 'P30 Lite' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Huawei' AS brand, 'Nova 9' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Honor' AS brand, 'X7' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Honor' AS brand, 'X8a' AS model
  UNION ALL SELECT 'Celular' AS cat, 'Honor' AS brand, 'Magic5 Lite' AS model
  UNION ALL SELECT 'Tablet' AS cat, 'Samsung' AS brand, 'Galaxy Tab A8' AS model
  UNION ALL SELECT 'Tablet' AS cat, 'Samsung' AS brand, 'Galaxy Tab S6 Lite' AS model
  UNION ALL SELECT 'Tablet' AS cat, 'Apple' AS brand, 'iPad 9' AS model
  UNION ALL SELECT 'Tablet' AS cat, 'Apple' AS brand, 'iPad Air 5' AS model
  UNION ALL SELECT 'Tablet' AS cat, 'Lenovo' AS brand, 'Tab M10' AS model
  UNION ALL SELECT 'Tablet' AS cat, 'Xiaomi' AS brand, 'Redmi Pad' AS model
  UNION ALL SELECT 'Laptop' AS cat, 'HP' AS brand, 'Pavilion 15' AS model
  UNION ALL SELECT 'Laptop' AS cat, 'HP' AS brand, '250 G8' AS model
  UNION ALL SELECT 'Laptop' AS cat, 'Dell' AS brand, 'Inspiron 15 3520' AS model
  UNION ALL SELECT 'Laptop' AS cat, 'Dell' AS brand, 'Latitude 3420' AS model
  UNION ALL SELECT 'Laptop' AS cat, 'Lenovo' AS brand, 'IdeaPad 3' AS model
  UNION ALL SELECT 'Laptop' AS cat, 'Lenovo' AS brand, 'ThinkPad E14' AS model
  UNION ALL SELECT 'Laptop' AS cat, 'Asus' AS brand, 'TUF Gaming F15' AS model
  UNION ALL SELECT 'Laptop' AS cat, 'Asus' AS brand, 'VivoBook 15' AS model
  UNION ALL SELECT 'Laptop' AS cat, 'Acer' AS brand, 'Aspire 5' AS model
  UNION ALL SELECT 'Laptop' AS cat, 'Acer' AS brand, 'Nitro 5' AS model
  UNION ALL SELECT 'Laptop' AS cat, 'Apple' AS brand, 'MacBook Air M1' AS model
  UNION ALL SELECT 'Laptop' AS cat, 'Apple' AS brand, 'MacBook Pro 14' AS model
  UNION ALL SELECT 'Computadora' AS cat, 'HP' AS brand, 'ProDesk 400 G7' AS model
  UNION ALL SELECT 'Computadora' AS cat, 'Dell' AS brand, 'OptiPlex 3080' AS model
  UNION ALL SELECT 'Computadora' AS cat, 'Lenovo' AS brand, 'ThinkCentre M70s' AS model
  UNION ALL SELECT 'Computadora' AS cat, 'Asus' AS brand, 'ROG Strix G10' AS model
) v
JOIN equipment_categories c ON c.name = v.cat   AND c.deleted_at IS NULL
JOIN equipment_brands     b ON b.name = v.brand AND b.deleted_at IS NULL;
