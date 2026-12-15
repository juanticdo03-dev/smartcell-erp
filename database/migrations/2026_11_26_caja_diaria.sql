-- SmartCell ERP: caja de la sede principal.
-- Importar únicamente después de revisar la migración.
-- Importes expresados en soles.

CREATE TABLE IF NOT EXISTS cash_registers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_date DATE NOT NULL,
    opened_by BIGINT UNSIGNED NOT NULL,
    opened_at DATETIME NOT NULL,
    opening_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    status ENUM('open', 'closed') NOT NULL DEFAULT 'open',

    -- Impide dos turnos abiertos simultáneamente.
    -- Permite conservar varios turnos cerrados.
    active_slot TINYINT
        GENERATED ALWAYS AS (
            CASE WHEN status = 'open' THEN 1 ELSE NULL END
        ) STORED,

    closed_by BIGINT UNSIGNED NULL,
    closed_at DATETIME NULL,
    expected_cash DECIMAL(14,2) NULL,
    expected_yape DECIMAL(14,2) NULL,
    expected_plin DECIMAL(14,2) NULL,
    counted_cash DECIMAL(14,2) NULL,
    counted_yape DECIMAL(14,2) NULL,
    counted_plin DECIMAL(14,2) NULL,
    difference_cash DECIMAL(14,2) NULL,
    difference_yape DECIMAL(14,2) NULL,
    difference_plin DECIMAL(14,2) NULL,
    closing_notes VARCHAR(500) NULL,

    PRIMARY KEY (id),
    UNIQUE KEY uq_cash_register_active (active_slot),
    KEY idx_cash_register_date (business_date, id),
    CONSTRAINT chk_cash_opening CHECK (opening_amount >= 0),
    CONSTRAINT chk_cash_counts CHECK (
        (counted_cash IS NULL OR counted_cash >= 0)
        AND (counted_yape IS NULL OR counted_yape >= 0)
        AND (counted_plin IS NULL OR counted_plin >= 0)
    ),
    CONSTRAINT chk_cash_closure CHECK (
        (
            status = 'open'
            AND closed_at IS NULL
            AND closed_by IS NULL
        )
        OR
        (
            status = 'closed'
            AND closed_at IS NOT NULL
            AND closed_by IS NOT NULL
            AND expected_cash IS NOT NULL
            AND expected_yape IS NOT NULL
            AND expected_plin IS NOT NULL
            AND counted_cash IS NOT NULL
            AND counted_yape IS NOT NULL
            AND counted_plin IS NOT NULL
            AND difference_cash IS NOT NULL
            AND difference_yape IS NOT NULL
            AND difference_plin IS NOT NULL
        )
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cash_movements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    cash_register_id BIGINT UNSIGNED NOT NULL,
    request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    movement_type ENUM('income', 'expense') NOT NULL,
    payment_method ENUM('efectivo', 'yape', 'plin') NOT NULL,
    amount DECIMAL(14,2) NOT NULL,
    description VARCHAR(255) NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,

    PRIMARY KEY (id),
    UNIQUE KEY uq_cash_movement_request (request_key),
    KEY idx_cash_movement_register (cash_register_id, id),
    CONSTRAINT fk_cash_movement_register
        FOREIGN KEY (cash_register_id)
        REFERENCES cash_registers (id),
    CONSTRAINT chk_cash_movement_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
