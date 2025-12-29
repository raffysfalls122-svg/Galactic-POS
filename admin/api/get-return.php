<?php
/**
 * Galactic POS System - Get Return Details API
 */

require_once '../../config.php';
require_once '../../auth.php';
require_once '../../db.php';

header('Content-Type: application/json');

$auth = new Auth();
$auth->requireLogin();

$db = Database::getInstance()->getConnection();

$return_id = intval($_GET['id'] ?? 0);

if ($return_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid return ID']);
    exit;
}

// Check if returns table exists
$tableCheck = $db->query("SHOW TABLES LIKE 'returns'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Returns table not found']);
    exit;
}

// Get return details with related data
$stmt = $db->prepare("
    SELECT r.*, 
           t.transaction_id as txn_code, 
           u.full_name as processed_by_name, 
           c.full_name as customer_name
    FROM returns r
    JOIN transactions t ON r.transaction_id = t.id
    JOIN users u ON r.processed_by = u.id
    LEFT JOIN customers c ON r.customer_id = c.id
    WHERE r.id = ?
");
$stmt->bind_param("i", $return_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Return not found']);
    exit;
}

$return = $result->fetch_assoc();

// Format date
$return['created_at'] = date('M d, Y h:i A', strtotime($return['created_at']));
if ($return['processed_at']) {
    $return['processed_at'] = date('M d, Y h:i A', strtotime($return['processed_at']));
}

echo json_encode([
    'success' => true,
    'return' => $return
]);
