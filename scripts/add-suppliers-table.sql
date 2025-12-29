-- =====================================================
-- Galactic POS System - Suppliers Table
-- Run this script to add supplier management
-- =====================================================

USE pos_system;

-- Suppliers table for supplier/vendor management
CREATE TABLE IF NOT EXISTS suppliers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    supplier_code VARCHAR(20) UNIQUE NOT NULL,
    company_name VARCHAR(100) NOT NULL,
    contact_person VARCHAR(100) NULL,
    phone VARCHAR(20) NULL,
    email VARCHAR(100) NULL,
    address TEXT NULL,
    city VARCHAR(50) NULL,
    payment_terms VARCHAR(100) NULL,
    notes TEXT NULL,
    total_orders INT DEFAULT 0,
    total_amount DECIMAL(12, 2) DEFAULT 0,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Purchase orders table for supplier orders
CREATE TABLE IF NOT EXISTS purchase_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    po_number VARCHAR(20) UNIQUE NOT NULL,
    supplier_id INT NOT NULL,
    created_by INT NOT NULL,
    items_json TEXT NOT NULL,
    subtotal DECIMAL(12, 2) NOT NULL,
    tax_amount DECIMAL(10, 2) DEFAULT 0,
    total_amount DECIMAL(12, 2) NOT NULL,
    notes TEXT NULL,
    status ENUM('draft', 'pending', 'ordered', 'received', 'cancelled') DEFAULT 'draft',
    expected_date DATE NULL,
    received_date DATE NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
);

-- Add supplier_id to products table (if not exists)
SET @exist := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
               WHERE TABLE_SCHEMA = 'pos_system' 
               AND TABLE_NAME = 'products' 
               AND COLUMN_NAME = 'supplier_id');
SET @sql := IF(@exist = 0, 
    'ALTER TABLE products ADD COLUMN supplier_id INT NULL AFTER category_id', 
    'SELECT "supplier_id column already exists"');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Insert sample suppliers
INSERT IGNORE INTO suppliers (supplier_code, company_name, contact_person, phone, email, address, city, payment_terms, status) VALUES
('SUP001', 'Galactic Beverages Inc.', 'Pedro Garcia', '09171111111', 'sales@galacticbeverages.com', '123 Space Station Blvd', 'Manila', 'Net 30', 'active'),
('SUP002', 'Star Snacks Corp.', 'Maria Luna', '09172222222', 'orders@starsnacks.ph', '456 Nebula Street', 'Quezon City', 'Net 15', 'active'),
('SUP003', 'Cosmic Groceries Ltd.', 'Juan Santos', '09173333333', 'supply@cosmicgroceries.com', '789 Galaxy Avenue', 'Makati', 'COD', 'active');

SELECT 'Suppliers table created successfully!' AS Result;
