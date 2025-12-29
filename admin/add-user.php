<?php
require_once '../auth.php';
requireRole('admin');
require_once '../db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $full_name = trim($_POST['full_name']);
    $role = $_POST['role'];
    
    if (empty($username) || empty($password) || empty($full_name)) {
        $_SESSION['error'] = "All fields are required";
        header("Location: users.php");
        exit;
    }
    
    // Check if username exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        $_SESSION['error'] = "Username already exists";
        $stmt->close();
        header("Location: users.php");
        exit;
    }
    $stmt->close();
    
    $stmt = $conn->prepare("INSERT INTO users (username, password, full_name, role) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $username, $password, $full_name, $role);
    
    if ($stmt->execute()) {
        $_SESSION['success'] = "User added successfully";
    } else {
        $_SESSION['error'] = "Failed to add user";
    }
    
    $stmt->close();
    header("Location: users.php");
    exit;
}

header("Location: users.php");
?>
