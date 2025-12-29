-- =====================================================
-- Galactic POS System - Supplier Login Update
-- Adds login credentials to suppliers table
-- =====================================================

USE pos_system;

-- Add username and password columns to suppliers table
SET @exist := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
               WHERE TABLE_SCHEMA = 'pos_system' 
               AND TABLE_NAME = 'suppliers' 
               AND COLUMN_NAME = 'username');
SET @sql := IF(@exist = 0, 
    'ALTER TABLE suppliers ADD COLUMN username VARCHAR(50) UNIQUE NULL AFTER supplier_code', 
    'SELECT "username column already exists"');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @exist := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
               WHERE TABLE_SCHEMA = 'pos_system' 
               AND TABLE_NAME = 'suppliers' 
               AND COLUMN_NAME = 'password');
SET @sql := IF(@exist = 0, 
    'ALTER TABLE suppliers ADD COLUMN password VARCHAR(255) NULL AFTER username', 
    'SELECT "password column already exists"');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Update sample suppliers with login credentials (password: supplier123)
UPDATE suppliers SET 
    username = 'galactic_beverages', 
    password = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'
WHERE supplier_code = 'SUP001' AND username IS NULL;

UPDATE suppliers SET 
    username = 'star_snacks', 
    password = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'
WHERE supplier_code = 'SUP002' AND username IS NULL;

UPDATE suppliers SET 
    username = 'cosmic_groceries', 
    password = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'
WHERE supplier_code = 'SUP003' AND username IS NULL;

SELECT 'Supplier login credentials added successfully! Default password: supplier123' AS Result;
