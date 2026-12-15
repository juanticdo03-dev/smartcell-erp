-- ============================================================================
-- Script idempotente para restaurar y asegurar el Cliente Genérico del sistema
-- ("Público en General", DNI: 00000000)
-- Compatible con llaves foráneas existentes en `sales` y `device_repairs`.
-- ============================================================================

-- 1. Si el cliente genérico fue eliminado lógicamente (deleted_at IS NOT NULL)
--    y no existe otro registro activo con DNI '00000000', restaurarlo
--    conservando su ID original y sus relaciones con ventas/reparaciones.
UPDATE clients
SET deleted_at = NULL,
    first_name = 'Público',
    last_name  = 'en General',
    updated_at = NOW()
WHERE dni = '00000000'
  AND deleted_at IS NOT NULL
  AND NOT EXISTS (
      SELECT 1
      FROM (
          SELECT id
          FROM clients
          WHERE dni = '00000000' AND deleted_at IS NULL
      ) AS cliente_activo
  );

-- 2. Si no existe ningún registro activo con DNI '00000000', insertarlo.
INSERT INTO clients (dni, first_name, last_name, phone, created_at, updated_at, deleted_at)
SELECT '00000000', 'Público', 'en General', NULL, NOW(), NOW(), NULL
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1
    FROM clients
    WHERE dni = '00000000' AND deleted_at IS NULL
);
