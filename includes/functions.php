<?php
/**
 * Galactic POS System - Helper Functions
 * Common utility functions used throughout the application
 */

/**
 * Sanitize output to prevent XSS attacks
 */
function h($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Format currency with Philippine Peso symbol
 */
function formatCurrency($amount) {
    return '₱' . number_format($amount, 2);
}

/**
 * Format date in readable format
 */
function formatDate($date, $format = 'M d, Y') {
    return date($format, strtotime($date));
}

/**
 * Format datetime in readable format
 */
function formatDateTime($date, $format = 'M d, Y h:i A') {
    return date($format, strtotime($date));
}

/**
 * Generate unique transaction ID
 */
function generateTransactionId() {
    return 'TXN' . date('Ymd') . strtoupper(substr(uniqid(), -6));
}

/**
 * Generate unique barcode
 */
function generateBarcode($prefix = '890') {
    return $prefix . str_pad(rand(1, 9999999), 10, '0', STR_PAD_LEFT);
}

/**
 * Generate CSRF token
 */
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF token
 */
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Get CSRF token input field
 */
function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . generateCSRFToken() . '">';
}

/**
 * Hash password using bcrypt
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

/**
 * Verify password against hash
 */
function verifyPassword($password, $hash) {
    // Support both legacy plain text and new hashed passwords
    if (password_verify($password, $hash)) {
        return true;
    }
    // Fallback for legacy plain text passwords (for migration)
    if ($password === $hash) {
        return 'needs_rehash';
    }
    return false;
}

/**
 * Display alert messages
 */
function displayAlerts() {
    $output = '';
    
    if (isset($_SESSION['success_message'])) {
        $output .= '<div class="alert alert-success alert-dismissible fade show" role="alert">';
        $output .= h($_SESSION['success_message']);
        $output .= '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
        $output .= '</div>';
        unset($_SESSION['success_message']);
    }
    
    if (isset($_SESSION['error_message'])) {
        $output .= '<div class="alert alert-danger alert-dismissible fade show" role="alert">';
        $output .= h($_SESSION['error_message']);
        $output .= '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
        $output .= '</div>';
        unset($_SESSION['error_message']);
    }
    
    if (isset($_SESSION['warning_message'])) {
        $output .= '<div class="alert alert-warning alert-dismissible fade show" role="alert">';
        $output .= h($_SESSION['warning_message']);
        $output .= '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
        $output .= '</div>';
        unset($_SESSION['warning_message']);
    }
    
    return $output;
}

/**
 * Validate required fields
 */
function validateRequired($fields, $data) {
    $errors = [];
    foreach ($fields as $field => $label) {
        if (empty(trim($data[$field] ?? ''))) {
            $errors[$field] = "$label is required.";
        }
    }
    return $errors;
}

/**
 * Check if request is AJAX
 */
function isAjax() {
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

/**
 * Send JSON response
 */
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit();
}

/**
 * Redirect with message
 */
function redirect($url, $message = null, $type = 'success') {
    if ($message) {
        $_SESSION[$type . '_message'] = $message;
    }
    header("Location: $url");
    exit();
}

/**
 * Get low stock products count
 */
function getLowStockCount($db) {
    $result = $db->query("SELECT COUNT(*) as count FROM products WHERE stock_quantity <= low_stock_threshold AND stock_quantity > 0");
    return $result->fetch_assoc()['count'];
}

/**
 * Get out of stock products count
 */
function getOutOfStockCount($db) {
    $result = $db->query("SELECT COUNT(*) as count FROM products WHERE stock_quantity = 0");
    return $result->fetch_assoc()['count'];
}

/**
 * Get low stock products
 */
function getLowStockProducts($db, $limit = 10) {
    $stmt = $db->prepare("
        SELECT p.*, c.name as category_name 
        FROM products p 
        LEFT JOIN categories c ON p.category_id = c.id 
        WHERE p.stock_quantity <= p.low_stock_threshold 
        ORDER BY p.stock_quantity ASC 
        LIMIT ?
    ");
    $stmt->bind_param("i", $limit);
    $stmt->execute();
    return $stmt->get_result();
}

/**
 * Calculate stock status
 */
function getStockStatus($quantity, $threshold) {
    if ($quantity == 0) {
        return ['class' => 'bg-danger', 'text' => 'Out of Stock', 'icon' => 'bi-x-circle'];
    } elseif ($quantity <= $threshold) {
        return ['class' => 'bg-warning text-dark', 'text' => 'Low Stock', 'icon' => 'bi-exclamation-triangle'];
    }
    return ['class' => 'bg-success', 'text' => 'In Stock', 'icon' => 'bi-check-circle'];
}

/**
 * Log activity to database (optional - can create activity_logs table later)
 */
function logActivity($db, $userId, $action, $description, $tableName = null, $recordId = null) {
    // This can be expanded with an activity_logs table
    error_log("[POS Activity] User: $userId, Action: $action, Desc: $description");
}

/**
 * Get pagination info
 */
function getPagination($total, $perPage, $currentPage) {
    $totalPages = ceil($total / $perPage);
    $offset = ($currentPage - 1) * $perPage;
    
    return [
        'total' => $total,
        'per_page' => $perPage,
        'current_page' => $currentPage,
        'total_pages' => $totalPages,
        'offset' => $offset,
        'has_prev' => $currentPage > 1,
        'has_next' => $currentPage < $totalPages
    ];
}

/**
 * Render pagination HTML
 */
function renderPagination($pagination, $baseUrl = '?') {
    if ($pagination['total_pages'] <= 1) return '';
    
    $html = '<nav><ul class="pagination justify-content-center">';
    
    // Previous
    if ($pagination['has_prev']) {
        $html .= '<li class="page-item"><a class="page-link" href="' . $baseUrl . 'page=' . ($pagination['current_page'] - 1) . '">&laquo;</a></li>';
    }
    
    // Page numbers
    $start = max(1, $pagination['current_page'] - 2);
    $end = min($pagination['total_pages'], $pagination['current_page'] + 2);
    
    for ($i = $start; $i <= $end; $i++) {
        $active = $i === $pagination['current_page'] ? 'active' : '';
        $html .= '<li class="page-item ' . $active . '"><a class="page-link" href="' . $baseUrl . 'page=' . $i . '">' . $i . '</a></li>';
    }
    
    // Next
    if ($pagination['has_next']) {
        $html .= '<li class="page-item"><a class="page-link" href="' . $baseUrl . 'page=' . ($pagination['current_page'] + 1) . '">&raquo;</a></li>';
    }
    
    $html .= '</ul></nav>';
    
    return $html;
}

/**
 * Sanitize filename
 */
function sanitizeFilename($filename) {
    $filename = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $filename);
    return preg_replace('/_+/', '_', $filename);
}

/**
 * Get user's IP address
 */
function getUserIP() {
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        return $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        return $_SERVER['HTTP_X_FORWARDED_FOR'];
    }
    return $_SERVER['REMOTE_ADDR'];
}

/**
 * Create a notification
 */
function createNotification($userId, $type, $title, $message, $link = null) {
    try {
        $db = Database::getInstance()->getConnection();
        
        // Check if notifications table exists
        $tableCheck = $db->query("SHOW TABLES LIKE 'notifications'");
        if (!$tableCheck || $tableCheck->num_rows === 0) {
            return false;
        }
        
        $stmt = $db->prepare("INSERT INTO notifications (user_id, type, title, message, link) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("issss", $userId, $type, $title, $message, $link);
        return $stmt->execute();
    } catch (Exception $e) {
        error_log("Notification creation failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Get unread notification count for a user
 */
function getUnreadNotificationCount($userId) {
    try {
        $db = Database::getInstance()->getConnection();
        
        $tableCheck = $db->query("SHOW TABLES LIKE 'notifications'");
        if (!$tableCheck || $tableCheck->num_rows === 0) {
            return 0;
        }
        
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc()['count'];
    } catch (Exception $e) {
        return 0;
    }
}

/**
 * Get notifications for a user
 */
function getUserNotifications($userId, $limit = 10) {
    try {
        $db = Database::getInstance()->getConnection();
        
        $tableCheck = $db->query("SHOW TABLES LIKE 'notifications'");
        if (!$tableCheck || $tableCheck->num_rows === 0) {
            return [];
        }
        
        $stmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT ?");
        $stmt->bind_param("ii", $userId, $limit);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $notifications = [];
        while ($row = $result->fetch_assoc()) {
            $notifications[] = $row;
        }
        return $notifications;
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Mark notification as read
 */
function markNotificationRead($notificationId, $userId) {
    try {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
        $stmt->bind_param("ii", $notificationId, $userId);
        return $stmt->execute();
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Generate customer code
 */
function generateCustomerCode() {
    try {
        $db = Database::getInstance()->getConnection();
        $result = $db->query("SELECT customer_code FROM customers ORDER BY id DESC LIMIT 1");
        
        if ($result->num_rows > 0) {
            $lastCode = $result->fetch_assoc()['customer_code'];
            $lastNum = intval(substr($lastCode, 4));
            return 'CUST' . str_pad($lastNum + 1, 3, '0', STR_PAD_LEFT);
        }
        return 'CUST001';
    } catch (Exception $e) {
        return 'CUST' . date('His');
    }
}

/**
 * Generate return code
 */
function generateReturnCode() {
    return 'RET-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -4));
}

/**
 * Generate held order code
 */
function generateHeldOrderCode() {
    return 'HOLD-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -4));
}

/**
 * Check if low stock notification should be sent
 */
function checkLowStockNotifications() {
    try {
        $db = Database::getInstance()->getConnection();
        
        // Get products below threshold
        $products = $db->query("
            SELECT p.id, p.name, p.stock_quantity, p.low_stock_threshold 
            FROM products p 
            WHERE p.stock_quantity <= p.low_stock_threshold 
            AND p.stock_quantity > 0
        ");
        
        // Get admin users
        $admins = $db->query("SELECT id FROM users WHERE role = 'admin'");
        $adminIds = [];
        while ($admin = $admins->fetch_assoc()) {
            $adminIds[] = $admin['id'];
        }
        
        while ($product = $products->fetch_assoc()) {
            $title = "Low Stock Alert";
            $message = "{$product['name']} is running low ({$product['stock_quantity']} remaining)";
            
            foreach ($adminIds as $adminId) {
                createNotification($adminId, 'low_stock', $title, $message, BASE_URL . '/admin/inventory.php');
            }
        }
        
        return true;
    } catch (Exception $e) {
        error_log("Low stock notification check failed: " . $e->getMessage());
        return false;
    }
}
?>
