<?php
/**
 * Galactic POS System - View Receipt
 * Displays a printable receipt for a transaction
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';
require_once '../includes/functions.php';

$auth = new Auth();
$auth->requireLogin();

$db = Database::getInstance()->getConnection();
$transaction_id = (int)($_GET['id'] ?? 0);
$cashier_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Build query based on role
$sql = "SELECT t.*, u.full_name as cashier_name 
        FROM transactions t 
        JOIN users u ON t.cashier_id = u.id 
        WHERE t.id = ?";

// Cashiers can only view their own transactions
if ($user_role === 'cashier') {
    $sql .= " AND t.cashier_id = ?";
    $stmt = $db->prepare($sql);
    $stmt->bind_param("ii", $transaction_id, $cashier_id);
} else {
    $stmt = $db->prepare($sql);
    $stmt->bind_param("i", $transaction_id);
}

$stmt->execute();
$transaction = $stmt->get_result()->fetch_assoc();

if (!$transaction) {
    header("Location: transactions.php?error=Transaction not found");
    exit();
}

// Get transaction items
$stmt = $db->prepare("SELECT * FROM transaction_items WHERE transaction_id = ?");
$stmt->bind_param("i", $transaction_id);
$stmt->execute();
$items = $stmt->get_result();

$page_title = 'Receipt - ' . $transaction['transaction_id'];
include '../includes/header.php';
if ($user_role === 'admin') {
    include '../includes/admin-nav.php';
} else {
    include '../includes/cashier-nav.php';
}
?>

<div class="container-fluid py-4">
    <div class="row justify-content-center">
        <div class="col-lg-6 col-md-8">
            <div class="card border-0 shadow-sm receipt-card">
                <div class="card-body p-4 p-md-5">
                    <!-- Receipt Header -->
                    <div class="text-center mb-4">
                        <div class="mb-3">
                            <i class="bi bi-rocket-takeoff-fill text-primary" style="font-size: 2.5rem;"></i>
                        </div>
                        <h2 class="fw-bold mb-1"><?php echo SITE_NAME; ?></h2>
                        <p class="text-muted mb-0 small">Point of Sale System</p>
                        <span class="badge bg-success mt-2">
                            <i class="bi bi-check-circle me-1"></i>Sale Complete
                        </span>
                    </div>
                    
                    <hr class="my-4">
                    
                    <!-- Transaction Details -->
                    <div class="row mb-3 small">
                        <div class="col-6">
                            <p class="mb-0 text-muted">Transaction ID</p>
                            <p class="fw-semibold mb-2"><?php echo h($transaction['transaction_id']); ?></p>
                        </div>
                        <div class="col-6 text-end">
                            <p class="mb-0 text-muted">Date & Time</p>
                            <p class="fw-semibold mb-2"><?php echo formatDateTime($transaction['transaction_date']); ?></p>
                        </div>
                    </div>
                    
                    <div class="bg-light rounded p-2 mb-4 small">
                        <div class="row">
                            <div class="col-6">
                                <span class="text-muted">Cashier:</span>
                                <strong class="ms-1"><?php echo h($transaction['cashier_name']); ?></strong>
                            </div>
                            <div class="col-6 text-end">
                                <span class="text-muted">Payment:</span>
                                <strong class="ms-1">
                                    <?php
                                    $paymentIcon = match($transaction['payment_method']) {
                                        'cash' => 'bi-cash',
                                        'e-wallet' => 'bi-phone',
                                        'card' => 'bi-credit-card',
                                        default => 'bi-wallet'
                                    };
                                    ?>
                                    <i class="bi <?php echo $paymentIcon; ?> me-1"></i><?php echo ucfirst($transaction['payment_method']); ?>
                                </strong>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Items Table -->
                    <div class="table-responsive mb-4">
                        <table class="table table-sm mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Item</th>
                                    <th class="text-center" style="width: 60px;">Qty</th>
                                    <th class="text-end" style="width: 90px;">Price</th>
                                    <th class="text-end" style="width: 100px;">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($item = $items->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo h($item['product_name']); ?></td>
                                        <td class="text-center"><?php echo (int)$item['quantity']; ?></td>
                                        <td class="text-end"><?php echo formatCurrency($item['unit_price']); ?></td>
                                        <td class="text-end"><?php echo formatCurrency($item['subtotal']); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Totals -->
                    <div class="bg-light rounded p-3">
                        <div class="d-flex justify-content-between mb-2">
                            <span>Subtotal:</span>
                            <span><?php echo formatCurrency($transaction['subtotal']); ?></span>
                        </div>
                        <div class="d-flex justify-content-between mb-2 text-muted">
                            <span>Tax (<?php echo (TAX_RATE * 100); ?>%):</span>
                            <span><?php echo formatCurrency($transaction['tax']); ?></span>
                        </div>
                        <?php if ($transaction['discount'] > 0): ?>
                            <div class="d-flex justify-content-between mb-2 text-success">
                                <span>Discount:</span>
                                <span>-<?php echo formatCurrency($transaction['discount']); ?></span>
                            </div>
                        <?php endif; ?>
                        <hr class="my-2">
                        <div class="d-flex justify-content-between mb-0">
                            <h5 class="mb-0">Total:</h5>
                            <h5 class="mb-0 text-primary"><?php echo formatCurrency($transaction['total_amount']); ?></h5>
                        </div>
                    </div>
                    
                    <?php if ($transaction['payment_method'] === 'cash'): ?>
                        <div class="mt-3 p-3 border rounded">
                            <div class="d-flex justify-content-between mb-2">
                                <span>Amount Received:</span>
                                <strong><?php echo formatCurrency($transaction['amount_paid']); ?></strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Change:</span>
                                <strong class="text-success"><?php echo formatCurrency($transaction['change_amount']); ?></strong>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <hr class="my-4">
                    
                    <div class="text-center">
                        <p class="text-muted mb-1"><i class="bi bi-stars me-1"></i>Thank you for your purchase!</p>
                        <p class="text-muted small mb-4">Please come again</p>
                        
                        <div class="d-flex gap-2 justify-content-center no-print">
                            <button class="btn btn-primary" onclick="window.print()">
                                <i class="bi bi-printer me-1"></i> Print
                            </button>
                            <a href="pos.php" class="btn btn-success">
                                <i class="bi bi-plus-circle me-1"></i> New Sale
                            </a>
                            <a href="transactions.php" class="btn btn-outline-secondary">
                                <i class="bi bi-arrow-left me-1"></i> Back
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
@media print {
    .no-print, .navbar, .sidebar {
        display: none !important;
    }
    .receipt-card {
        border: none !important;
        box-shadow: none !important;
    }
    body {
        background: white !important;
    }
}
.receipt-card {
    background: linear-gradient(145deg, #ffffff, #f8f9fa);
}
</style>

<?php include '../includes/footer.php'; ?>
