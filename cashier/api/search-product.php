<?php
/**
 * Galactic POS System - Search Product API
 * Searches for a product by barcode or name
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

$barcode = trim($_GET['barcode'] ?? '');

if (empty($barcode)) {
    echo json_encode(['success' => false, 'message' => 'Search term required']);
    exit();
}

try {
    $db = Database::getInstance()->getConnection();
    
    // First try exact barcode match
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
        WHERE p.barcode = ?
    ");
    $stmt->bind_param("s", $barcode);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        // Try name search if barcode not found
        $searchTerm = "%{$barcode}%";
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
            WHERE p.name LIKE ?
            ORDER BY p.name ASC
            LIMIT 1
        ");
        $stmt->bind_param("s", $searchTerm);
        $stmt->execute();
        $result = $stmt->get_result();
    }

    if ($result->num_rows > 0) {
        $product = $result->fetch_assoc();
        
        // Ensure proper types
        $product['id'] = (int)$product['id'];
        $product['price'] = (float)$product['price'];
        $product['stock_quantity'] = (int)$product['stock_quantity'];
        $product['category_id'] = $product['category_id'] ? (int)$product['category_id'] : null;
        
        if ($product['stock_quantity'] <= 0) {
            echo json_encode([
                'success' => false, 
                'message' => "'{$product['name']}' is out of stock",
                'product' => $product
            ]);
        } else {
            echo json_encode([
                'success' => true, 
                'product' => $product
            ]);
        }
    } else {
        echo json_encode([
            'success' => false, 
            'message' => 'Product not found'
        ]);
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'message' => 'Error searching product'
    ]);
}
?>
