<?php
/**
 * Galactic POS System - Save Customer API
 * Add, edit, or delete customers
 */

require_once '../../config.php';
require_once '../../auth.php';
require_once '../../db.php';

header('Content-Type: application/json');

$auth = new Auth();
$auth->requireLogin();

$db = Database::getInstance()->getConnection();
$user = $auth->getCurrentUser();

$action = $_POST['action'] ?? '';

// Verify CSRF token
if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid security token']);
    exit;
}

try {
    switch ($action) {
        case 'add':
            $full_name = trim($_POST['full_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '') ?: null;
            $email = trim($_POST['email'] ?? '') ?: null;
            $address = trim($_POST['address'] ?? '') ?: null;
            $notes = trim($_POST['notes'] ?? '') ?: null;
            
            if (empty($full_name)) {
                throw new Exception('Full name is required');
            }
            
            // Generate customer code
            $lastCustomer = $db->query("SELECT customer_code FROM customers ORDER BY id DESC LIMIT 1");
            if ($lastCustomer->num_rows > 0) {
                $lastCode = $lastCustomer->fetch_assoc()['customer_code'];
                $lastNum = intval(substr($lastCode, 4));
                $newCode = 'CUST' . str_pad($lastNum + 1, 3, '0', STR_PAD_LEFT);
            } else {
                $newCode = 'CUST001';
            }
            
            $stmt = $db->prepare("INSERT INTO customers (customer_code, full_name, phone, email, address, notes) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssss", $newCode, $full_name, $phone, $email, $address, $notes);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Customer added successfully', 'customer_code' => $newCode]);
            } else {
                throw new Exception('Failed to add customer');
            }
            break;
            
        case 'edit':
            $id = intval($_POST['id'] ?? 0);
            $full_name = trim($_POST['full_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '') ?: null;
            $email = trim($_POST['email'] ?? '') ?: null;
            $address = trim($_POST['address'] ?? '') ?: null;
            $loyalty_points = intval($_POST['loyalty_points'] ?? 0);
            $status = in_array($_POST['status'] ?? '', ['active', 'inactive']) ? $_POST['status'] : 'active';
            $notes = trim($_POST['notes'] ?? '') ?: null;
            
            if ($id <= 0) {
                throw new Exception('Invalid customer ID');
            }
            
            if (empty($full_name)) {
                throw new Exception('Full name is required');
            }
            
            $stmt = $db->prepare("UPDATE customers SET full_name = ?, phone = ?, email = ?, address = ?, loyalty_points = ?, status = ?, notes = ? WHERE id = ?");
            $stmt->bind_param("ssssissi", $full_name, $phone, $email, $address, $loyalty_points, $status, $notes, $id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Customer updated successfully']);
            } else {
                throw new Exception('Failed to update customer');
            }
            break;
            
        case 'delete':
            $id = intval($_POST['id'] ?? 0);
            
            if ($id <= 0) {
                throw new Exception('Invalid customer ID');
            }
            
            // Check if it's the default walk-in customer
            $check = $db->query("SELECT customer_code FROM customers WHERE id = $id");
            if ($check->num_rows > 0) {
                $customerCode = $check->fetch_assoc()['customer_code'];
                if ($customerCode === 'CUST001') {
                    throw new Exception('Cannot delete the default Walk-in Customer');
                }
            }
            
            $stmt = $db->prepare("DELETE FROM customers WHERE id = ?");
            $stmt->bind_param("i", $id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Customer deleted successfully']);
            } else {
                throw new Exception('Failed to delete customer');
            }
            break;
            
        default:
            throw new Exception('Invalid action');
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
