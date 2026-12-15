ALTER TABLE device_repairs
    ADD COLUMN IF NOT EXISTS work_type VARCHAR(80) NULL AFTER fault_description,
    ADD COLUMN IF NOT EXISTS repair_notes LONGTEXT NULL;