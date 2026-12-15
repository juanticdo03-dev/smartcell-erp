ALTER TABLE device_repairs
    ADD COLUMN IF NOT EXISTS failure_type VARCHAR(80) NULL AFTER device_lock;