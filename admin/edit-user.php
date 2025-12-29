<?php
require_once '../auth.php';
requireRole('admin');
require_once '../db.php';

$id = $_GET['id'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $full_name = trim($_POST['full_name']);
    $role = $_POST['role'];
    $password = $_POST['password'];
    
    if (empty($username) || empty($full_name)) {
        $_SESSION['error'] = "Username and full name are required";
        header("Location: users.php");
        exit;
    }
    
    if (!empty($password)) {
        $stmt = $conn->prepare("UPDATE users SET username = ?, password = ?, full_name = ?, role = ? WHERE id = ?");
        $stmt->bind_param("ssssi", $username, $password, $full_name, $role, $id);
    } else {
        $stmt = $conn->prepare("UPDATE users SET username = ?, full_name = ?, role = ? WHERE id = ?");
        $stmt->bind_param("sssi", $username, $full_name, $role, $id);
    }
    
    if ($stmt->execute()) {
        $_SESSION['success'] = "User updated successfully";
    } else {
        $_SESSION['error'] = "Failed to update user";
    }
    
    $stmt->close();
    header("Location: users.php");
    exit;
}

header("Location: users.php");
?>
