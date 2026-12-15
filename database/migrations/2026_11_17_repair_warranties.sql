
-- ================================================
-- SMARTCELL ERP
-- Modulo: Garantias de Reparaciones
-- Responsable: Josshua Parian Bueno
-- Migracion: 2026_11_17_repair_warranties
-- ================================================

CREATE TABLE IF NOT EXISTS repair_warranties (

    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    repair_id BIGINT UNSIGNED NOT NULL,

    source_repair_id BIGINT UNSIGNED NULL,

    warranty_type ENUM(
        'reparacion',
        'fabrica',
        'tienda'
    ) NOT NULL DEFAULT 'reparacion',

    starts_on DATE NOT NULL,

    ends_on DATE NOT NULL,

    coverage_notes VARCHAR(500) NULL,

    is_void TINYINT(1) NOT NULL DEFAULT 0,

    manual_status ENUM(
        'vigente',
        'pendiente',
        'vencida'
    ) NULL DEFAULT NULL,

    created_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    updated_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uq_repair_warranty (repair_id),

    KEY idx_warranty_dates (
        is_void,
        starts_on,
        ends_on
    ),

    KEY idx_warranty_source (source_repair_id),

    CONSTRAINT fk_warranty_repair
        FOREIGN KEY (repair_id)
        REFERENCES device_repairs (id),

    CONSTRAINT fk_warranty_source
        FOREIGN KEY (source_repair_id)
        REFERENCES device_repairs (id)
        ON DELETE SET NULL,

    CONSTRAINT chk_warranty_dates
        CHECK (ends_on >= starts_on)

) ENGINE = InnoDB
DEFAULT CHARSET = utf8mb4
COLLATE = utf8mb4_unicode_ci;


-- ================================================
-- Actualizar instalaciones anteriores
-- Agrega manual_status solamente si no existe
-- ================================================

SET @rw_sql = IF(
    EXISTS (
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'repair_warranties'
          AND COLUMN_NAME = 'manual_status'
    ),
    'SELECT 1',
    'ALTER TABLE repair_warranties ADD COLUMN manual_status ENUM(''vigente'',''pendiente'',''vencida'') NULL DEFAULT NULL AFTER is_void'
);

PREPARE rw_stmt FROM @rw_sql;

EXECUTE rw_stmt;

DEALLOCATE PREPARE rw_stmt;
