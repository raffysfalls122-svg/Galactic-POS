<?php
require_once '../auth.php';
requireRole('admin');
require_once '../db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $product_id = $_POST['product_id'];
    $quantity = $_POST['quantity'];
    $notes = trim($_POST['notes']);
    
    if ($quantity <= 0) {
        $_SESSION['error'] = "Invalid quantity";
        header("Location: inventory.php");
        exit;
    }
    
    // Update product stock
    $stmt = $conn->prepare("UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?");
    $stmt->bind_param("ii", $quantity, $product_id);
    $stmt->execute();
    $stmt->close();
    
    // Log the inventory change
    $stmt = $conn->prepare("INSERT INTO inventory_logs (product_id, change_quantity, change_type, user_id, notes) VALUES (?, ?, 'restock', ?, ?)");
    $stmt->bind_param("iiis", $product_id, $quantity, $_SESSION['user_id'], $notes);
    $stmt->execute();
    $stmt->close();
    
    $_SESSION['success'] = "Product restocked successfully";
    header("Location: inventory.php");
    exit;
}

header("Location: inventory.php");
?>
