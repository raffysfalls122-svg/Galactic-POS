<?php
/**
 * Galactic POS System - Admin View Transaction
 * Displays detailed transaction information for administrators
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';
require_once '../includes/functions.php';

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();
$transaction_id = (int)($_GET['id'] ?? 0);

// Get transaction details
$stmt = $db->prepare("
    SELECT t.*, u.full_name as cashier_name, u.username as cashier_username
    FROM transactions t 
    JOIN users u ON t.cashier_id = u.id 
    WHERE t.id = ?
");
$stmt->bind_param("i", $transaction_id);
$stmt->execute();
$transaction = $stmt->get_result()->fetch_assoc();

if (!$transaction) {
    header("Location: transactions.php?error=Transaction not found");
    exit();
}

// Get transaction items
$stmt = $db->prepare("
    SELECT ti.*, p.barcode 
    FROM transaction_items ti
    LEFT JOIN products p ON ti.product_id = p.id
    WHERE ti.transaction_id = ?
");
$stmt->bind_param("i", $transaction_id);
$stmt->execute();
$items = $stmt->get_result();

$page_title = 'Transaction Details - ' . $transaction['transaction_id'];
include '../includes/header.php';
include '../includes/admin-nav.php';
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-md-8">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-2">
                    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                    <li class="breadcrumb-item"><a href="transactions.php">Transactions</a></li>
                    <li class="breadcrumb-item active"><?php echo h($transaction['transaction_id']); ?></li>
                </ol>
            </nav>
            <h2 class="mb-0"><i class="bi bi-receipt me-2"></i>Transaction Details</h2>
        </div>
        <div class="col-md-4 text-end">
            <button class="btn btn-primary" onclick="window.print()">
                <i class="bi bi-printer me-1"></i> Print
            </button>
            <a href="transactions.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>
    </div>
    
    <div class="row">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="bi bi-bag me-2"></i>Items Purchased</h5>
                    <span class="badge bg-primary"><?php echo $items->num_rows; ?> item(s)</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Product</th>
                                    <th class="text-center">Qty</th>
                                    <th class="text-end">Unit Price</th>
                                    <th class="text-end">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($item = $items->fetch_assoc()): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo h($item['product_name']); ?></strong>
                                            <?php if ($item['barcode']): ?>
                                                <br><small class="text-muted"><?php echo h($item['barcode']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center"><?php echo (int)$item['quantity']; ?></td>
                                        <td class="text-end"><?php echo formatCurrency($item['unit_price']); ?></td>
                                        <td class="text-end fw-semibold"><?php echo formatCurrency($item['subtotal']); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer bg-light">
                    <div class="row">
                        <div class="col-md-6"></div>
                        <div class="col-md-6">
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
                            <div class="d-flex justify-content-between">
                                <h5 class="mb-0">Total:</h5>
                                <h5 class="mb-0 text-primary"><?php echo formatCurrency($transaction['total_amount']); ?></h5>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-info-circle me-2"></i>Transaction Info</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="text-muted small d-block">Transaction ID</label>
                        <code class="fs-6"><?php echo h($transaction['transaction_id']); ?></code>
                    </div>
                    
                    <div class="mb-3">
                        <label class="text-muted small d-block">Date & Time</label>
                        <i class="bi bi-calendar3 me-1 text-muted"></i>
                        <?php echo formatDateTime($transaction['transaction_date']); ?>
                    </div>
                    
                    <div class="mb-3">
                        <label class="text-muted small d-block">Cashier</label>
                        <i class="bi bi-person me-1 text-muted"></i>
                        <?php echo h($transaction['cashier_name']); ?>
                        <br><small class="text-muted">@<?php echo h($transaction['cashier_username']); ?></small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="text-muted small d-block">Payment Method</label>
                        <?php
                        $paymentClass = match($transaction['payment_method']) {
                            'cash' => 'bg-success',
                            'e-wallet' => 'bg-info',
                            'card' => 'bg-primary',
                            default => 'bg-secondary'
                        };
                        $paymentIcon = match($transaction['payment_method']) {
                            'cash' => 'bi-cash',
                            'e-wallet' => 'bi-phone',
                            'card' => 'bi-credit-card',
                            default => 'bi-wallet'
                        };
                        ?>
                        <span class="badge <?php echo $paymentClass; ?>">
                            <i class="bi <?php echo $paymentIcon; ?> me-1"></i>
                            <?php echo ucfirst($transaction['payment_method']); ?>
                        </span>
                    </div>
                    
                    <?php if ($transaction['payment_method'] === 'cash'): ?>
                        <hr>
                        <div class="mb-3">
                            <label class="text-muted small d-block">Amount Received</label>
                            <span class="fs-5"><?php echo formatCurrency($transaction['amount_paid']); ?></span>
                        </div>
                        
                        <div class="mb-0">
                            <label class="text-muted small d-block">Change Given</label>
                            <span class="fs-5 text-success"><?php echo formatCurrency($transaction['change_amount']); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-lightning me-2"></i>Quick Actions</h5>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <button class="btn btn-outline-primary" onclick="window.print()">
                            <i class="bi bi-printer me-1"></i> Print Receipt
                        </button>
                        <a href="../cashier/view-receipt.php?id=<?php echo $transaction_id; ?>" class="btn btn-outline-secondary" target="_blank">
                            <i class="bi bi-receipt me-1"></i> Customer Receipt
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
@media print {
    .btn, .card-header h5 i, nav, .navbar {
        display: none !important;
    }
}
</style>

<?php include '../includes/footer.php'; ?>
