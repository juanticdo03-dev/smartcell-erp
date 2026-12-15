-- Insertar cliente comodín solo si no existe por DNI '00000000'
INSERT INTO clients (dni, first_name, last_name, phone, created_at, updated_at)
SELECT '00000000', 'Público', 'en General', NULL, NOW(), NOW()
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM clients WHERE dni = '00000000' AND deleted_at IS NULL
);