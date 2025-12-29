<?php
require_once '../auth.php';
requireRole('admin');
require_once '../db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    
    if (empty($name)) {
        $_SESSION['error'] = "Category name is required";
        header("Location: categories.php");
        exit;
    }
    
    $stmt = $conn->prepare("INSERT INTO categories (name, description) VALUES (?, ?)");
    $stmt->bind_param("ss", $name, $description);
    
    if ($stmt->execute()) {
        $_SESSION['success'] = "Category added successfully";
    } else {
        $_SESSION['error'] = "Failed to add category";
    }
    
    $stmt->close();
    header("Location: categories.php");
    exit;
}

header("Location: categories.php");
?>
