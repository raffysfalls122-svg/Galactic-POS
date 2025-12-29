<?php
require_once '../auth.php';
requireRole('admin');
require_once '../db.php';

$id = $_GET['id'] ?? 0;

// Check if category has products
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM products WHERE category_id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();

if ($row['count'] > 0) {
    $_SESSION['error'] = "Cannot delete category with existing products";
} else {
    $stmt = $conn->prepare("DELETE FROM categories WHERE id = ?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        $_SESSION['success'] = "Category deleted successfully";
    } else {
        $_SESSION['error'] = "Failed to delete category";
    }
}

$stmt->close();
header("Location: categories.php");
exit;
?>
