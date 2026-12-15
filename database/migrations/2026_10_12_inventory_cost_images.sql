ALTER TABLE products
    ADD COLUMN IF NOT EXISTS cost_price DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER quantity,
    ADD COLUMN IF NOT EXISTS image_url VARCHAR(500) NULL AFTER sale_price;

ALTER TABLE sale_details
    ADD COLUMN IF NOT EXISTS unit_cost DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER unit_price;

UPDATE products p
SET p.cost_price = COALESCE(
    (
        SELECT pd.unit_price
        FROM purchase_details pd
        INNER JOIN purchases pu
            ON pu.id = pd.purchase_id
        WHERE pd.product_id = p.id
          AND pd.deleted_at IS NULL
          AND pu.deleted_at IS NULL
        ORDER BY
            COALESCE(pd.created_at, pu.created_at) DESC,
            pd.id DESC
        LIMIT 1
    ),
    p.cost_price,
    0
);