<?php
/**
 * Galactic POS System - Held Orders API
 * Manage held/parked orders
 */

require_once '../../config.php';
require_once '../../auth.php';
require_once '../../db.php';

header('Content-Type: application/json');

$auth = new Auth();
$auth->requireLogin();

$db = Database::getInstance()->getConnection();
$user = $auth->getCurrentUser();

// Check if held_orders table exists
$tableCheck = $db->query("SHOW TABLES LIKE 'held_orders'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Held orders feature not available. Please run the update SQL script.']);
    exit;
}

// Handle GET requests
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? '';
    
    if ($action === 'list') {
        $result = $db->query("
            SELECT 
                ho.*,
                c.full_name as customer_name,
                JSON_LENGTH(ho.items_json) as item_count
            FROM held_orders ho
            LEFT JOIN customers c ON ho.customer_id = c.id
            WHERE ho.cashier_id = " . $user['id'] . " 
            AND ho.status = 'held'
            ORDER BY ho.created_at DESC
        ");
        
        $orders = [];
        while ($row = $result->fetch_assoc()) {
            // Count actual items
            $items = json_decode($row['items_json'], true);
            $row['item_count'] = count($items);
            $row['created_at'] = date('M d, Y h:i A', strtotime($row['created_at']));
            $orders[] = $row;
        }
        
        echo json_encode(['success' => true, 'orders' => $orders]);
        exit;
    }
    
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
    exit;
}

// Handle POST requests
$data = json_decode(file_get_contents('php://input'), true);
$action = $data['action'] ?? '';

try {
    switch ($action) {
        case 'hold':
            $items = $data['items'] ?? [];
            $customer_id = intval($data['customer_id'] ?? 1);
            $subtotal = floatval($data['subtotal'] ?? 0);
            $notes = trim($data['notes'] ?? '');
            
            if (empty($items)) {
                throw new Exception('No items to hold');
            }
            
            // Generate order code
            $orderCode = 'HOLD-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -4));
            
            // Set expiry (24 hours from now)
            $expiresAt = date('Y-m-d H:i:s', strtotime('+24 hours'));
            
            $stmt = $db->prepare("
                INSERT INTO held_orders (order_code, cashier_id, customer_id, items_json, subtotal, notes, expires_at)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            
            $itemsJson = json_encode($items);
            $stmt->bind_param("siisdss", $orderCode, $user['id'], $customer_id, $itemsJson, $subtotal, $notes, $expiresAt);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Order held successfully', 'order_code' => $orderCode]);
            } else {
                throw new Exception('Failed to hold order');
            }
            break;
            
        case 'resume':
            $orderId = intval($data['order_id'] ?? 0);
            
            if ($orderId <= 0) {
                throw new Exception('Invalid order ID');
            }
            
            // Get the held order
            $stmt = $db->prepare("SELECT * FROM held_orders WHERE id = ? AND cashier_id = ? AND status = 'held'");
            $stmt->bind_param("ii", $orderId, $user['id']);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                throw new Exception('Held order not found');
            }
            
            $order = $result->fetch_assoc();
            $items = json_decode($order['items_json'], true);
            
            // Mark as resumed
            $db->query("UPDATE held_orders SET status = 'resumed' WHERE id = $orderId");
            
            echo json_encode([
                'success' => true, 
                'items' => $items,
                'customer_id' => $order['customer_id']
            ]);
            break;
            
        case 'cancel':
            $orderId = intval($data['order_id'] ?? 0);
            
            if ($orderId <= 0) {
                throw new Exception('Invalid order ID');
            }
            
            $stmt = $db->prepare("UPDATE held_orders SET status = 'cancelled' WHERE id = ? AND cashier_id = ?");
            $stmt->bind_param("ii", $orderId, $user['id']);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Order cancelled']);
            } else {
                throw new Exception('Failed to cancel order');
            }
            break;
            
        default:
            throw new Exception('Invalid action');
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
