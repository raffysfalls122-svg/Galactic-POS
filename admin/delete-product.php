<?php
require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();

$product_id = $_GET['id'] ?? 0;

if ($product_id > 0) {
    $stmt = $db->prepare("DELETE FROM products WHERE id = ?");
    $stmt->bind_param("i", $product_id);
    
    if ($stmt->execute()) {
        $_SESSION['success_message'] = 'Product deleted successfully!';
    } else {
        $_SESSION['error_message'] = 'Failed to delete product.';
    }
}

header("Location: products.php");
exit();
?>
