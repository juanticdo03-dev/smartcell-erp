-- Migración: varios técnicos por orden de reparación (feature/matias-tecnicosrep)
-- Cada fila de repair_technicians es un técnico asignado a una orden; uno de ellos es el principal.
-- device_repairs.technician_id se mantiene y siempre refleja al técnico principal, para no romper
-- los módulos que ya lo leen (lista, ticket, reportes). Se puede correr varias veces sin error.
--
-- Compatibilidad: las llaves foráneas se agregan al final SOLO si device_repairs.id y technicians.id
-- son BIGINT UNSIGNED y ambas tablas son InnoDB. El último SELECT informa qué ocurrió.

CREATE TABLE IF NOT EXISTS repair_technicians (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    repair_id      BIGINT UNSIGNED NOT NULL,
    technician_id  BIGINT UNSIGNED NOT NULL,
    is_primary     TINYINT(1) NOT NULL DEFAULT 0,
    assigned_by    BIGINT UNSIGNED NULL,
    assigned_at    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_repair_technicians_pair (repair_id, technician_id),
    KEY idx_repair_technicians_technician (technician_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Copia los técnicos que ya estaban asignados (uno por orden) como técnico principal.
-- Solo copia órdenes que todavía no tienen filas, así que repetir la migración no duplica nada.
INSERT INTO repair_technicians (repair_id, technician_id, is_primary)
SELECT r.id, r.technician_id, 1
  FROM device_repairs r
 WHERE r.technician_id IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM repair_technicians x WHERE x.repair_id = r.id);

-- Llave foránea hacia device_repairs
SET @rt_ok_rep := (
    SELECT COUNT(*)
      FROM information_schema.COLUMNS c
      JOIN information_schema.TABLES t
        ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
     WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = 'device_repairs' AND c.COLUMN_NAME = 'id'
       AND c.DATA_TYPE = 'bigint' AND c.COLUMN_TYPE LIKE '%unsigned%' AND t.ENGINE = 'InnoDB'
);
SET @rt_fk_rep := (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'repair_technicians'
       AND CONSTRAINT_NAME = 'fk_repair_technicians_repair' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @rt_sql := IF(@rt_ok_rep = 1 AND @rt_fk_rep = 0,
    'ALTER TABLE repair_technicians ADD CONSTRAINT fk_repair_technicians_repair FOREIGN KEY (repair_id) REFERENCES device_repairs(id) ON DELETE CASCADE',
    'SELECT 1');
PREPARE rt_stmt FROM @rt_sql;
EXECUTE rt_stmt;
DEALLOCATE PREPARE rt_stmt;

-- Llave foránea hacia technicians
SET @rt_ok_tec := (
    SELECT COUNT(*)
      FROM information_schema.COLUMNS c
      JOIN information_schema.TABLES t
        ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
     WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = 'technicians' AND c.COLUMN_NAME = 'id'
       AND c.DATA_TYPE = 'bigint' AND c.COLUMN_TYPE LIKE '%unsigned%' AND t.ENGINE = 'InnoDB'
);
SET @rt_fk_tec := (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'repair_technicians'
       AND CONSTRAINT_NAME = 'fk_repair_technicians_technician' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @rt_sql := IF(@rt_ok_tec = 1 AND @rt_fk_tec = 0,
    'ALTER TABLE repair_technicians ADD CONSTRAINT fk_repair_technicians_technician FOREIGN KEY (technician_id) REFERENCES technicians(id) ON DELETE CASCADE',
    'SELECT 1');
PREPARE rt_stmt FROM @rt_sql;
EXECUTE rt_stmt;
DEALLOCATE PREPARE rt_stmt;

SELECT
    CASE WHEN @rt_fk_rep = 1 THEN 'ya existía' WHEN @rt_ok_rep = 1 THEN 'creada'
         ELSE 'OMITIDA (device_repairs.id no es BIGINT UNSIGNED InnoDB)' END AS llave_hacia_device_repairs,
    CASE WHEN @rt_fk_tec = 1 THEN 'ya existía' WHEN @rt_ok_tec = 1 THEN 'creada'
         ELSE 'OMITIDA (technicians.id no es BIGINT UNSIGNED InnoDB)' END AS llave_hacia_technicians;
