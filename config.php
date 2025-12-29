<?php
// Database Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'pos_system');

// Application Settings
define('SITE_NAME', 'Galactic POS');
define('APP_VERSION', '1.0.0');

// Base URL - Update this if your folder name is different
define('BASE_URL', '/Galactic_POS_System');

// Session Settings
define('SESSION_LIFETIME', 3600); // 1 hour in seconds

// Tax rate (10% by default, adjust as needed)
define('TAX_RATE', 0.10);

// Low stock threshold for notifications
define('LOW_STOCK_THRESHOLD', 10);

// Timezone
date_default_timezone_set('Asia/Manila');

// Error reporting (set to 0 in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Create a Point of Sale (POS) System with Inventory Management using PHP as the backend programming language.
// The system will be developed and run using XAMPP, with MySQL (phpMyAdmin) as the database.

// The system should be designed for a small to medium-sized retail business and must be easy to use, secure, and efficient.

// User Roles and Access Levels

// Admin / Manager

// Full access to the system

// Manage products (add, edit, delete items)

// Manage inventory (stock in, stock out, automatic stock deduction)

// Receive low-stock notifications

// Set product prices, categories, and barcodes

// View and generate sales reports (daily, weekly, monthly)

// Manage system users (create, update, delete cashier accounts)

// View all transaction history and receipt records

// Backup and manage the database

// Cashier

// Secure login using username and password

// Process sales transactions

// Select or scan products from the inventory

// Automatically calculate total amount, taxes, and discounts

// Accept multiple payment methods (cash, e-wallet, etc.)

// Generate and print sales receipts

// View only their own transaction history

// Core System Features

// Real-time inventory updates connected to MySQL database

// Automatic stock deduction after each successful transaction

// Receipt generation with transaction ID, date, cashier name, item list, and total amount

// Secure authentication and session management in PHP

// Error handling and input validation

// Responsive web-based interface compatible with desktop systems

// Technology Requirements

// Backend: PHP

// Database: MySQL (phpMyAdmin)

// Server Environment: XAMPP

// Frontend: HTML, CSS, JavaScript (Bootstrap for layout)

// The system should be structured, well-documented, and suitable for academic or real-world implementation.
?>
