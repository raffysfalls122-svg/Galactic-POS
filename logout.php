<?php
/**
 * Galactic POS System - Logout
 * Handles user logout and session destruction
 */

require_once 'config.php';
require_once 'auth.php';

// Handle supplier logout
if (isset($_SESSION['supplier_id'])) {
    unset($_SESSION['supplier_id']);
    unset($_SESSION['supplier_code']);
    unset($_SESSION['supplier_name']);
    session_destroy();
    header('Location: ' . BASE_URL . '/index.php?logout=1');
    exit();
}

// Handle regular user logout
$auth = new Auth();
$auth->logout();

// Redirect to login with success message
header('Location: ' . BASE_URL . '/index.php?logout=1');
exit();
?>
