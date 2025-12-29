<?php
require_once '../auth.php';
requireRole('admin');
require_once '../db.php';

$id = $_GET['id'] ?? 0;

// Prevent deleting yourself
if ($id == $_SESSION['user_id']) {
    $_SESSION['error'] = "Cannot delete your own account";
    header("Location: users.php");
    exit;
}

$stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    $_SESSION['success'] = "User deleted successfully";
} else {
    $_SESSION['error'] = "Failed to delete user";
}

$stmt->close();
header("Location: users.php");
exit;
?>
