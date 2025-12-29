<?php
/**
 * Galactic POS System - Get Products API
 * Returns all available products for the POS interface
 */

require_once '../../config.php';
require_once '../../auth.php';
require_once '../../db.php';

header('Content-Type: application/json');

$auth = new Auth();
if (!$auth->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

try {
    $db = Database::getInstance()->getConnection();
    
    // Get all products including out of stock (so UI can show them as unavailable)
    $stmt = $db->prepare("
        SELECT 
            p.id,
            p.barcode,
            p.name,
            p.price,
            p.stock_quantity,
            p.category_id,
            c.name as category_name
        FROM products p 
        LEFT JOIN categories c ON p.category_id = c.id 
        ORDER BY p.name ASC
    ");
    $stmt->execute();
    $result = $stmt->get_result();

    $products = [];
    while ($row = $result->fetch_assoc()) {
        // Ensure numeric values are proper types
        $row['id'] = (int)$row['id'];
        $row['price'] = (float)$row['price'];
        $row['stock_quantity'] = (int)$row['stock_quantity'];
        $row['category_id'] = $row['category_id'] ? (int)$row['category_id'] : null;
        $products[] = $row;
    }

    echo json_encode([
        'success' => true, 
        'products' => $products,
        'count' => count($products)
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'message' => 'Error loading products'
    ]);
}
?>
