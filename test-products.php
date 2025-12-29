<?php
/**
 * Test script to check database products
 */
require_once 'config.php';
require_once 'db.php';

header('Content-Type: application/json');

try {
    $db = Database::getInstance()->getConnection();
    
    // Check if products table exists and has data
    $result = $db->query("SELECT COUNT(*) as count FROM products");
    $row = $result->fetch_assoc();
    
    // Get all products
    $products = $db->query("SELECT id, barcode, name, price, stock_quantity, category_id FROM products ORDER BY name");
    $productList = [];
    while ($p = $products->fetch_assoc()) {
        $productList[] = $p;
    }
    
    echo json_encode([
        'success' => true,
        'total_products' => (int)$row['count'],
        'products' => $productList,
        'database' => DB_NAME,
        'message' => $row['count'] > 0 ? 'Products found!' : 'No products in database. Run the SQL setup script.'
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'hint' => 'Make sure MySQL is running and the database is set up. Run scripts/database-setup.sql in phpMyAdmin.'
    ], JSON_PRETTY_PRINT);
}
