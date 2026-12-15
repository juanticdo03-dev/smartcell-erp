-- =====================================================
-- MIGRACION: Agregar roles a los usuarios
-- Fecha: 2026-11-20
-- =====================================================

-- Comprobar si la columna role ya existe.
SET @role_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'role'
);

-- Agregar role solamente si todavia no existe.
SET @role_sql = IF(
    @role_exists = 0,
    'ALTER TABLE users ADD COLUMN role VARCHAR(30) NOT NULL DEFAULT ''user'' AFTER is_admin',
    'SELECT 1'
);

PREPARE role_stmt FROM @role_sql;
EXECUTE role_stmt;
DEALLOCATE PREPARE role_stmt;

-- Mantener como administradores a los usuarios
-- que ya tenian is_admin = 1.
UPDATE users
SET role = 'admin'
WHERE is_admin = 1;