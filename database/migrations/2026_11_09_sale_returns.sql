-- Ejecutar en bd_smartcell después de importar la base, o en la base existente.
CREATE TABLE IF NOT EXISTS sale_returns (
    request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    sale_detail_id BIGINT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    amount DECIMAL(14,2) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (request_key),
    KEY idx_sale_returns_detail (sale_detail_id),
    CONSTRAINT fk_sale_returns_detail FOREIGN KEY (sale_detail_id) REFERENCES sale_details (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE inventory_movements
    MODIFY reason ENUM('venta','compra','uso_tecnico','stock_inicial','ajuste_positivo','ajuste_negativo','anulación','devolución') NOT NULL;
