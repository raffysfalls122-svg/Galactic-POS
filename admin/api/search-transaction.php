<?php
/**
 * Galactic POS System - Search Transaction API
 */

require_once '../../config.php';
require_once '../../auth.php';
require_once '../../db.php';

header('Content-Type: application/json');

$auth = new Auth();
$auth->requireLogin();

$db = Database::getInstance()->getConnection();

$query = $_GET['q'] ?? '';

if (empty($query)) {
    echo json_encode(['success' => false, 'message' => 'Search query required']);
    exit;
}

// Search by transaction_id or id
$stmt = $db->prepare("
    SELECT t.*, u.full_name as cashier_name, c.full_name as customer_name
    FROM transactions t
    LEFT JOIN users u ON t.cashier_id = u.id
    LEFT JOIN customers c ON t.customer_id = c.id
    WHERE t.transaction_id LIKE ? OR t.id = ?
    LIMIT 1
");
$searchTerm = "%$query%";
$searchId = intval($query);
$stmt->bind_param("si", $searchTerm, $searchId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Transaction not found']);
    exit;
}

$transaction = $result->fetch_assoc();

// Get transaction items
$items = [];
$itemsQuery = $db->query("
    SELECT ti.*, p.barcode
    FROM transaction_items ti
    LEFT JOIN products p ON ti.product_id = p.id
    WHERE ti.transaction_id = " . $transaction['id']
);

while ($item = $itemsQuery->fetch_assoc()) {
    $items[] = $item;
}

echo json_encode([
    'success' => true,
    'transaction' => $transaction,
    'items' => $items
]);
