-- Before running, inspect INFORMATION_SCHEMA.COLUMNS for the target database.
-- Skip if the existing column is ENUM('normal','advance') NOT NULL DEFAULT 'normal'.
-- Stop and review a conflicting definition. Apply manually only when absent.
ALTER TABLE gas_slips
    ADD COLUMN transaction_type ENUM('normal', 'advance') NOT NULL DEFAULT 'normal' AFTER purpose;
