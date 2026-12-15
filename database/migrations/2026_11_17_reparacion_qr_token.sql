-- Migración: token público para el QR de cada reparación (feature/jose-qrreparaciones)
-- Una orden tiene como máximo un token activo. El token se crea bajo demanda
-- desde api/reparacion_qr.php, por eso esta migración no inserta datos.
-- Se puede correr varias veces sin error.
--
-- Compatibilidad: bd_smartcell.sql define device_repairs.id como BIGINT UNSIGNED y la tabla como InnoDB.
-- Algunas bases locales pueden diferir (error 150 al crear la llave foránea), así que la llave se agrega
-- al final SOLO si se comprueba que device_repairs.id es BIGINT UNSIGNED y la tabla es InnoDB.
-- El último SELECT informa qué ocurrió.

CREATE TABLE IF NOT EXISTS repair_public_tokens (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    repair_id       BIGINT UNSIGNED NOT NULL,
    token           CHAR(48) NOT NULL,
    created_at      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    regenerated_at  TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_repair_public_tokens_repair (repair_id),
    UNIQUE KEY uq_repair_public_tokens_token (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ¿device_repairs.id es BIGINT UNSIGNED y la tabla es InnoDB? (1 = compatible)
SET @qr_fk_compatible := (
    SELECT COUNT(*)
      FROM information_schema.COLUMNS c
      JOIN information_schema.TABLES t
        ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
     WHERE c.TABLE_SCHEMA = DATABASE()
       AND c.TABLE_NAME = 'device_repairs'
       AND c.COLUMN_NAME = 'id'
       AND c.DATA_TYPE = 'bigint'
       AND c.COLUMN_TYPE LIKE '%unsigned%'
       AND t.ENGINE = 'InnoDB'
);

-- ¿La llave foránea ya existe? (1 = ya existe)
SET @qr_fk_existe := (
    SELECT COUNT(*)
      FROM information_schema.TABLE_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE()
       AND TABLE_NAME = 'repair_public_tokens'
       AND CONSTRAINT_NAME = 'fk_repair_public_tokens_repair'
       AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);

SET @qr_sql := IF(@qr_fk_compatible = 1 AND @qr_fk_existe = 0,
    'ALTER TABLE repair_public_tokens ADD CONSTRAINT fk_repair_public_tokens_repair FOREIGN KEY (repair_id) REFERENCES device_repairs(id) ON DELETE CASCADE',
    'SELECT 1');
PREPARE qr_stmt FROM @qr_sql;
EXECUTE qr_stmt;
DEALLOCATE PREPARE qr_stmt;

SELECT CASE
    WHEN @qr_fk_existe = 1     THEN 'OK: la llave foránea ya existía.'
    WHEN @qr_fk_compatible = 1 THEN 'OK: llave foránea creada.'
    ELSE 'AVISO: device_repairs.id no es BIGINT UNSIGNED InnoDB; se omitió la llave foránea (la integridad se valida en la aplicación).'
END AS resultado_llave_foranea;
