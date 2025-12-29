<?php
/**
 * Galactic POS System - Complete Sale API
 * Processes and records sales transactions
 */

require_once '../../config.php';
require_once '../../auth.php';
require_once '../../db.php';

header('Content-Type: application/json');

$auth = new Auth();
if (!$auth->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid JSON input']);
    exit();
}

// Validate required fields
$items = $input['items'] ?? [];
$customer_id = intval($input['customer_id'] ?? 1);
$subtotal = floatval($input['subtotal'] ?? 0);
$tax = floatval($input['tax'] ?? 0);
$discount = floatval($input['discount'] ?? 0);
$total = floatval($input['total'] ?? 0);
$payment_method = $input['payment_method'] ?? 'cash';
$amount_paid = floatval($input['amount_paid'] ?? 0);
$change = floatval($input['change'] ?? 0);

// Validate cart
if (empty($items)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Cart is empty']);
    exit();
}

// Validate payment method
$valid_methods = ['cash', 'e-wallet', 'card'];
if (!in_array($payment_method, $valid_methods)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid payment method']);
    exit();
}

// Validate amount paid for cash payments
if ($payment_method === 'cash' && $amount_paid < $total) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Insufficient payment amount']);
    exit();
}

$db = Database::getInstance()->getConnection();

// Verify stock availability before transaction
$stock_errors = [];
foreach ($items as $item) {
    $stmt = $db->prepare("SELECT id, name, stock_quantity FROM products WHERE id = ?");
    $stmt->bind_param("i", $item['id']);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
    
    if (!$product) {
        $stock_errors[] = "Product not found: " . ($item['name'] ?? 'Unknown');
    } elseif ($product['stock_quantity'] < $item['quantity']) {
        $stock_errors[] = "{$product['name']} - Only {$product['stock_quantity']} available, requested {$item['quantity']}";
    }
}

if (!empty($stock_errors)) {
    http_response_code(400);
    echo json_encode([
        'success' => false, 
        'message' => 'Stock validation failed',
        'errors' => $stock_errors
    ]);
    exit();
}

// Begin transaction
$db->begin_transaction();

try {
    // Generate unique transaction ID
    $transaction_id = generateTransactionId();
    $cashier_id = $_SESSION['user_id'];
    
    // Check if customer_id column exists in transactions table
    $hasCustomerColumn = false;
    $checkColumn = $db->query("SHOW COLUMNS FROM transactions LIKE 'customer_id'");
    if ($checkColumn && $checkColumn->num_rows > 0) {
        $hasCustomerColumn = true;
    }
    
    // Insert transaction
    if ($hasCustomerColumn) {
        $stmt = $db->prepare("
            INSERT INTO transactions (
                transaction_id, cashier_id, customer_id, subtotal, tax, discount, 
                total_amount, payment_method, amount_paid, change_amount
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param(
            "siiddddsdd", 
            $transaction_id, $cashier_id, $customer_id, $subtotal, $tax, $discount, 
            $total, $payment_method, $amount_paid, $change
        );
    } else {
        $stmt = $db->prepare("
            INSERT INTO transactions (
                transaction_id, cashier_id, subtotal, tax, discount, 
                total_amount, payment_method, amount_paid, change_amount
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param(
            "siddddsdd", 
            $transaction_id, $cashier_id, $subtotal, $tax, $discount, 
            $total, $payment_method, $amount_paid, $change
        );
    }
    
    if (!$stmt->execute()) {
        throw new Exception("Failed to create transaction: " . $stmt->error);
    }
    
    $transaction_db_id = $db->insert_id;
    
    // Insert transaction items and update stock
    foreach ($items as $item) {
        $item_id = intval($item['id']);
        $item_name = $item['name'];
        $item_quantity = intval($item['quantity']);
        $item_price = floatval($item['price']);
        $item_subtotal = $item_price * $item_quantity;
        
        // Insert transaction item
        $stmt = $db->prepare("
            INSERT INTO transaction_items (
                transaction_id, product_id, product_name, quantity, unit_price, subtotal
            ) VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("iisidd", $transaction_db_id, $item_id, $item_name, $item_quantity, $item_price, $item_subtotal);
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to add item: " . $stmt->error);
        }
        
        // Update product stock
        $stmt = $db->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= ?");
        $stmt->bind_param("iii", $item_quantity, $item_id, $item_quantity);
        
        if (!$stmt->execute() || $stmt->affected_rows === 0) {
            throw new Exception("Failed to update stock for: " . $item_name);
        }
        
        // Log inventory change
        $notes = "Sale - Transaction: $transaction_id";
        $stmt = $db->prepare("
            INSERT INTO inventory_logs (product_id, user_id, action, quantity, notes) 
            VALUES (?, ?, 'sale', ?, ?)
        ");
        $stmt->bind_param("iiis", $item_id, $cashier_id, $item_quantity, $notes);
        $stmt->execute();
    }
    
    // Log the sale activity (optional - table may not exist)
    try {
        $item_count = count($items);
        $total_qty = array_sum(array_column($items, 'quantity'));
        $log_description = "Completed sale #{$transaction_id} - {$item_count} product(s), {$total_qty} item(s), Total: ₱" . number_format($total, 2) . " ({$payment_method})";
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? null;
        
        $stmt = $db->prepare("
            INSERT INTO activity_logs (user_id, action, description, table_name, record_id, ip_address) 
            VALUES (?, 'sale_complete', ?, 'transactions', ?, ?)
        ");
        if ($stmt) {
            $stmt->bind_param("isis", $cashier_id, $log_description, $transaction_db_id, $ip_address);
            $stmt->execute();
        }
    } catch (Exception $logError) {
        // Activity logging is optional, don't fail the transaction
        error_log("Activity log failed: " . $logError->getMessage());
    }
    
    // Update customer loyalty points and stats (1 point per 100 pesos spent)
    if ($customer_id > 0) {
        try {
            $checkCustomers = $db->query("SHOW TABLES LIKE 'customers'");
            if ($checkCustomers && $checkCustomers->num_rows > 0) {
                $points_earned = floor($total / 100); // 1 point per 100 pesos
                $stmt = $db->prepare("
                    UPDATE customers 
                    SET loyalty_points = loyalty_points + ?,
                        total_spent = total_spent + ?,
                        total_orders = total_orders + 1
                    WHERE id = ?
                ");
                $stmt->bind_param("idi", $points_earned, $total, $customer_id);
                $stmt->execute();
            }
        } catch (Exception $e) {
            // Customer update is optional
            error_log("Customer loyalty update failed: " . $e->getMessage());
        }
    }
    
    // Commit transaction
    $db->commit();
    
    echo json_encode([
        'success' => true, 
        'message' => 'Sale completed successfully',
        'transaction_id' => $transaction_id, 
        'transaction_db_id' => $transaction_db_id,
        'total' => $total,
        'change' => $change
    ]);
    
} catch (Exception $e) {
    // Rollback on error
    $db->rollback();
    
    error_log("Sale transaction failed: " . $e->getMessage());
    
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'message' => 'Transaction failed: ' . $e->getMessage()
    ]);
}
?>
