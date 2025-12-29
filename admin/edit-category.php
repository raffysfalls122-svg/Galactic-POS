<?php
require_once '../auth.php';
requireRole('admin');
require_once '../db.php';

$id = $_GET['id'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    
    if (empty($name)) {
        $_SESSION['error'] = "Category name is required";
        header("Location: categories.php");
        exit;
    }
    
    $stmt = $conn->prepare("UPDATE categories SET name = ?, description = ? WHERE id = ?");
    $stmt->bind_param("ssi", $name, $description, $id);
    
    if ($stmt->execute()) {
        $_SESSION['success'] = "Category updated successfully";
    } else {
        $_SESSION['error'] = "Failed to update category";
    }
    
    $stmt->close();
    header("Location: categories.php");
    exit;
}

header("Location: categories.php");
?>
