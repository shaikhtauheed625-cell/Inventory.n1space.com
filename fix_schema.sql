USE n1_shopping;

-- 1. Sales table: add type and gst_rate
ALTER TABLE sales 
  ADD COLUMN IF NOT EXISTS type VARCHAR(20) DEFAULT 'Sale' AFTER due_date,
  ADD COLUMN IF NOT EXISTS gst_rate DECIMAL(5,2) DEFAULT 0 AFTER payment_method;

-- Update existing rows if type is NULL or empty
UPDATE sales SET type = 'Sale' WHERE type IS NULL OR type = '';

-- 2. Users table: add role and permissions
ALTER TABLE users 
  ADD COLUMN IF NOT EXISTS role VARCHAR(20) DEFAULT 'admin',
  ADD COLUMN IF NOT EXISTS permissions TEXT DEFAULT NULL;

-- 3. Settings table
CREATE TABLE IF NOT EXISTS settings (
    setting_key VARCHAR(191) PRIMARY KEY,
    setting_value LONGTEXT
);

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES 
('staff_permissions', '{"can_view_reports": false, "can_delete_sales": false, "can_manage_products": false, "can_manage_stock": true}');
