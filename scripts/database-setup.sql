-- Create database
CREATE DATABASE IF NOT EXISTS pos_system;
USE pos_system;

-- Users table (Admin and Cashier accounts)
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin', 'cashier') NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Categories table
CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Products table
CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    barcode VARCHAR(100) UNIQUE NOT NULL,
    name VARCHAR(200) NOT NULL,
    description TEXT,
    image_url VARCHAR(500) NULL,
    category_id INT,
    price DECIMAL(10, 2) NOT NULL,
    stock_quantity INT NOT NULL DEFAULT 0,
    low_stock_threshold INT DEFAULT 10,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
);

-- Transactions table
CREATE TABLE IF NOT EXISTS transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_id VARCHAR(50) UNIQUE NOT NULL,
    cashier_id INT NOT NULL,
    subtotal DECIMAL(10, 2) NOT NULL,
    tax DECIMAL(10, 2) DEFAULT 0,
    discount DECIMAL(10, 2) DEFAULT 0,
    total_amount DECIMAL(10, 2) NOT NULL,
    payment_method ENUM('cash', 'e-wallet', 'card') NOT NULL,
    amount_paid DECIMAL(10, 2) NOT NULL,
    change_amount DECIMAL(10, 2) DEFAULT 0,
    transaction_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (cashier_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Transaction items table
CREATE TABLE IF NOT EXISTS transaction_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_id INT NOT NULL,
    product_id INT NOT NULL,
    product_name VARCHAR(200) NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10, 2) NOT NULL,
    subtotal DECIMAL(10, 2) NOT NULL,
    FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);

-- Inventory logs table
CREATE TABLE IF NOT EXISTS inventory_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    user_id INT NOT NULL,
    action ENUM('stock_in', 'stock_out', 'sale') NOT NULL,
    quantity INT NOT NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Activity logs table for tracking all system activities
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

-- Customers table for customer management (Shopee-style)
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

-- Held orders table for order queue (like Shopee cart)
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

-- Returns/Refunds table for after-sales support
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

-- Add customer_id to transactions table
ALTER TABLE transactions ADD COLUMN customer_id INT NULL AFTER cashier_id;
ALTER TABLE transactions ADD COLUMN status ENUM('completed', 'refunded', 'partial_refund') DEFAULT 'completed' AFTER change_amount;
ALTER TABLE transactions ADD FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL;

-- Insert sample customers
INSERT INTO customers (customer_code, full_name, phone, email, loyalty_points) VALUES
('CUST001', 'Walk-in Customer', NULL, NULL, 0),
('CUST002', 'Maria Santos', '09171234567', 'maria.santos@email.com', 150),
('CUST003', 'Juan Dela Cruz', '09181234567', 'juan.delacruz@email.com', 280),
('CUST004', 'Anna Reyes', '09191234567', 'anna.reyes@email.com', 75);

-- Insert default admin and cashier accounts with plain text passwords
INSERT INTO users (username, password, full_name, role) VALUES 
('admin', 'admin123', 'System Administrator', 'admin'),
('cashier', 'cashier123', 'John Cashier', 'cashier');

-- Insert sample categories
INSERT INTO categories (name, description) VALUES 
('Electronics', 'Electronic devices and accessories'),
('Food & Beverages', 'Food and drink items'),
('Clothing', 'Apparel and fashion items'),
('Home & Garden', 'Home improvement and garden supplies');

-- Insert sample products with images
INSERT INTO products (barcode, name, description, image_url, category_id, price, stock_quantity, low_stock_threshold) VALUES 
('8901234567890', 'Wireless Mouse', 'Ergonomic wireless mouse with USB receiver', 'https://images.unsplash.com/photo-1527864550417-7fd91fc51a46?w=200&h=200&fit=crop', 1, 299.99, 50, 10),
('8901234567891', 'USB Keyboard', 'Mechanical keyboard with RGB lighting', 'https://images.unsplash.com/photo-1587829741301-dc798b83add3?w=200&h=200&fit=crop', 1, 599.99, 30, 5),
('8901234567892', 'Bottled Water 500ml', 'Purified drinking water', 'https://images.unsplash.com/photo-1548839140-29a749e1cf4d?w=200&h=200&fit=crop', 2, 15.00, 200, 50),
('8901234567893', 'Coffee Beans 250g', 'Premium Arabica coffee beans', 'https://images.unsplash.com/photo-1559056199-641a0ac8b55e?w=200&h=200&fit=crop', 2, 250.00, 45, 10),
('8901234567894', 'T-Shirt Medium', 'Cotton t-shirt in various colors', 'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?w=200&h=200&fit=crop', 3, 199.99, 100, 20),
('8901234567895', 'HDMI Cable 2m', 'High-speed HDMI cable 4K support', 'https://images.unsplash.com/photo-1558618666-fcd25c85cd64?w=200&h=200&fit=crop', 1, 149.99, 75, 15),
('8901234567896', 'USB Flash Drive 32GB', 'High-speed USB 3.0 flash drive', 'https://images.unsplash.com/photo-1597872200969-2b65d56bd16b?w=200&h=200&fit=crop', 1, 199.00, 120, 20),
('8901234567897', 'Bluetooth Earbuds', 'Wireless earbuds with charging case', 'https://images.unsplash.com/photo-1590658268037-6bf12165a8df?w=200&h=200&fit=crop', 1, 899.00, 25, 5),
('8901234567898', 'Instant Noodles Pack', 'Assorted instant noodles', 'https://images.unsplash.com/photo-1612929633738-8fe44f7ec841?w=200&h=200&fit=crop', 2, 12.50, 300, 50),
('8901234567899', 'Chocolate Bar', 'Premium milk chocolate 100g', 'https://images.unsplash.com/photo-1548907040-4baa42d10919?w=200&h=200&fit=crop', 2, 45.00, 150, 30),
('8901234567900', 'Energy Drink 250ml', 'Caffeinated energy drink', 'https://images.unsplash.com/photo-1622543925917-763c34d1a86e?w=200&h=200&fit=crop', 2, 35.00, 180, 40),
('8901234567901', 'Potato Chips 150g', 'Crispy salted potato chips', 'https://images.unsplash.com/photo-1566478989037-eec170784d0b?w=200&h=200&fit=crop', 2, 55.00, 200, 30),
('8901234567902', 'Jeans Blue 32', 'Classic blue denim jeans', 'https://images.unsplash.com/photo-1542272604-787c3835535d?w=200&h=200&fit=crop', 3, 799.00, 40, 10),
('8901234567903', 'Polo Shirt Large', 'Cotton polo shirt', 'https://images.unsplash.com/photo-1625910513413-5fc45b7e02f0?w=200&h=200&fit=crop', 3, 349.00, 60, 15),
('8901234567904', 'Cap Black', 'Adjustable baseball cap', 'https://images.unsplash.com/photo-1588850561407-ed78c282e89b?w=200&h=200&fit=crop', 3, 149.00, 80, 20),
('8901234567905', 'Garden Hose 10m', 'Flexible garden hose with nozzle', 'https://images.unsplash.com/photo-1416879595882-3373a0480b5b?w=200&h=200&fit=crop', 4, 450.00, 25, 5),
('8901234567906', 'Plant Pot Medium', 'Ceramic plant pot', 'https://images.unsplash.com/photo-1485955900006-10f4d324d411?w=200&h=200&fit=crop', 4, 120.00, 50, 10),
('8901234567907', 'LED Bulb 9W', 'Energy-efficient LED light bulb', 'https://images.unsplash.com/photo-1565814329452-e1efa11c5b89?w=200&h=200&fit=crop', 4, 85.00, 100, 20),
('8901234567908', 'Phone Charger', 'Fast charging USB-C charger', 'https://images.unsplash.com/photo-1583394838336-acd977736f90?w=200&h=200&fit=crop', 1, 249.00, 90, 15),
('8901234567909', 'Screen Protector', 'Tempered glass screen protector', 'https://images.unsplash.com/photo-1588872657578-7efd1f1555ed?w=200&h=200&fit=crop', 1, 99.00, 150, 25);
