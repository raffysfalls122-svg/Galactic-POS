-- =====================================================
-- Galactic POS System - Shopee-Style Features Update
-- Run this script on existing databases to add new features
-- =====================================================

USE pos_system;

-- Customers table for customer management
CREATE TABLE IF NOT EXISTS customers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_code VARCHAR(20) UNIQUE NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NULL,
    email VARCHAR(100) NULL,
    address TEXT NULL,
    loyalty_points INT DEFAULT 0,
    total_spent DECIMAL(12, 2) DEFAULT 0,
    total_orders INT DEFAULT 0,
    notes TEXT NULL,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Held orders table for order queue
CREATE TABLE IF NOT EXISTS held_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_code VARCHAR(20) UNIQUE NOT NULL,
    cashier_id INT NOT NULL,
    customer_id INT NULL,
    items_json TEXT NOT NULL,
    subtotal DECIMAL(10, 2) NOT NULL,
    notes TEXT NULL,
    status ENUM('held', 'resumed', 'cancelled', 'expired') DEFAULT 'held',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NULL,
    FOREIGN KEY (cashier_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
);

-- Returns/Refunds table
CREATE TABLE IF NOT EXISTS returns (
    id INT AUTO_INCREMENT PRIMARY KEY,
    return_code VARCHAR(20) UNIQUE NOT NULL,
    transaction_id INT NOT NULL,
    customer_id INT NULL,
    processed_by INT NOT NULL,
    return_type ENUM('refund', 'exchange', 'store_credit') NOT NULL,
    reason TEXT NOT NULL,
    items_json TEXT NOT NULL,
    total_amount DECIMAL(10, 2) NOT NULL,
    status ENUM('pending', 'approved', 'rejected', 'completed') DEFAULT 'pending',
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    processed_at TIMESTAMP NULL,
    FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE CASCADE
);

-- Product reviews table
CREATE TABLE IF NOT EXISTS product_reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    customer_id INT NULL,
    transaction_id INT NULL,
    rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
    review_text TEXT NULL,
    status ENUM('pending', 'approved', 'hidden') DEFAULT 'approved',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE SET NULL
);

-- Notifications table
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    type VARCHAR(50) NOT NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    link VARCHAR(255) NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Activity logs table
CREATE TABLE IF NOT EXISTS activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    action VARCHAR(50) NOT NULL,
    description TEXT NOT NULL,
    table_name VARCHAR(50) NULL,
    record_id INT NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Add customer_id and status to transactions table (if not exists)
-- Check if column exists before adding
SET @exist := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
               WHERE TABLE_SCHEMA = 'pos_system' 
               AND TABLE_NAME = 'transactions' 
               AND COLUMN_NAME = 'customer_id');
SET @sql := IF(@exist = 0, 
    'ALTER TABLE transactions ADD COLUMN customer_id INT NULL AFTER cashier_id', 
    'SELECT "customer_id column already exists"');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @exist := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
               WHERE TABLE_SCHEMA = 'pos_system' 
               AND TABLE_NAME = 'transactions' 
               AND COLUMN_NAME = 'status');
SET @sql := IF(@exist = 0, 
    'ALTER TABLE transactions ADD COLUMN status ENUM("completed", "refunded", "partial_refund") DEFAULT "completed" AFTER change_amount', 
    'SELECT "status column already exists"');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add image_url to products (if not exists)
SET @exist := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
               WHERE TABLE_SCHEMA = 'pos_system' 
               AND TABLE_NAME = 'products' 
               AND COLUMN_NAME = 'image_url');
SET @sql := IF(@exist = 0, 
    'ALTER TABLE products ADD COLUMN image_url VARCHAR(500) NULL AFTER description', 
    'SELECT "image_url column already exists"');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Insert default walk-in customer if not exists
INSERT IGNORE INTO customers (customer_code, full_name, phone, email, loyalty_points) VALUES
('CUST001', 'Walk-in Customer', NULL, NULL, 0);

-- Insert sample customers if needed
INSERT IGNORE INTO customers (customer_code, full_name, phone, email, loyalty_points) VALUES
('CUST002', 'Maria Santos', '09171234567', 'maria.santos@email.com', 150),
('CUST003', 'Juan Dela Cruz', '09181234567', 'juan.delacruz@email.com', 280),
('CUST004', 'Anna Reyes', '09191234567', 'anna.reyes@email.com', 75);

SELECT 'Shopee-style features update completed successfully!' AS Result;
