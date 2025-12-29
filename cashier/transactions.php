<?php
/**
 * Galactic POS System - Cashier Transactions
 * Displays transaction history for the current cashier
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';
require_once '../includes/functions.php';

$auth = new Auth();
$auth->requireLogin();

$db = Database::getInstance()->getConnection();
$cashier_id = (int)$_SESSION['user_id'];

// Date filter
$date_from = $_GET['date_from'] ?? date('Y-m-d');
$date_to = $_GET['date_to'] ?? date('Y-m-d');

// Summary for the period
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_transactions,
        COALESCE(SUM(total_amount), 0) as total_sales,
        COALESCE(AVG(total_amount), 0) as avg_sale
    FROM transactions 
    WHERE cashier_id = ? 
    AND DATE(transaction_date) BETWEEN ? AND ?
");
$stmt->bind_param("iss", $cashier_id, $date_from, $date_to);
$stmt->execute();
$summary = $stmt->get_result()->fetch_assoc();

// Check if customer_id column exists
$hasCustomerColumn = false;
$checkColumn = $db->query("SHOW COLUMNS FROM transactions LIKE 'customer_id'");
if ($checkColumn && $checkColumn->num_rows > 0) {
    $hasCustomerColumn = true;
}

// Get transactions for this cashier with prepared statement
$query = "
    SELECT t.*, 
           (SELECT COUNT(*) FROM transaction_items WHERE transaction_id = t.id) as item_count
           " . ($hasCustomerColumn ? ", c.full_name as customer_name" : "") . "
    FROM transactions t 
    " . ($hasCustomerColumn ? "LEFT JOIN customers c ON t.customer_id = c.id" : "") . "
    WHERE t.cashier_id = ?
    AND DATE(t.transaction_date) BETWEEN ? AND ?
    ORDER BY t.transaction_date DESC 
    LIMIT 100
";
$stmt = $db->prepare($query);
$stmt->bind_param("iss", $cashier_id, $date_from, $date_to);
$stmt->execute();
$transactions = $stmt->get_result();

$page_title = 'My Transactions - ' . SITE_NAME;
include '../includes/header.php';
include '../includes/cashier-nav.php';
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-md-6">
            <h2 class="mb-0"><i class="bi bi-clock-history me-2"></i>My Transactions</h2>
            <p class="text-muted">Your sales history and transaction records</p>
        </div>
        <div class="col-md-6 text-end">
            <a href="pos.php" class="btn btn-success">
                <i class="bi bi-plus-circle me-1"></i> New Sale
            </a>
        </div>
    </div>
    
    <!-- Date Filter -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label">Date From</label>
                    <input type="date" class="form-control" name="date_from" value="<?php echo $date_from; ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Date To</label>
                    <input type="date" class="form-control" name="date_to" value="<?php echo $date_to; ?>">
                </div>
                <div class="col-md-4">
                    <div class="btn-group" role="group">
                        <a href="?date_from=<?php echo date('Y-m-d'); ?>&date_to=<?php echo date('Y-m-d'); ?>" class="btn btn-outline-secondary">Today</a>
                        <a href="?date_from=<?php echo date('Y-m-d', strtotime('-7 days')); ?>&date_to=<?php echo date('Y-m-d'); ?>" class="btn btn-outline-secondary">Last 7 Days</a>
                        <a href="?date_from=<?php echo date('Y-m-01'); ?>&date_to=<?php echo date('Y-m-t'); ?>" class="btn btn-outline-secondary">This Month</a>
                    </div>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Filter</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card border-0 shadow-sm stat-card">
                <div class="card-body">
                    <h6 class="text-muted mb-2">Total Transactions</h6>
                    <h3 class="mb-0"><?php echo number_format($summary['total_transactions']); ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm stat-card">
                <div class="card-body">
                    <h6 class="text-muted mb-2">Total Sales</h6>
                    <h3 class="mb-0 text-success"><?php echo formatCurrency($summary['total_sales']); ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm stat-card">
                <div class="card-body">
                    <h6 class="text-muted mb-2">Average Sale</h6>
                    <h3 class="mb-0 text-primary"><?php echo formatCurrency($summary['avg_sale']); ?></h3>
                </div>
            </div>
        </div>
    </div>
    
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white">
            <h5 class="mb-0"><i class="bi bi-list-ul me-2"></i>Transaction List</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Transaction ID</th>
                            <th>Items</th>
                            <th class="text-end">Amount</th>
                            <th>Payment</th>
                            <th>Date & Time</th>
                            <th class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($transactions->num_rows > 0): ?>
                            <?php while ($transaction = $transactions->fetch_assoc()): 
                                $paymentClass = match($transaction['payment_method']) {
                                    'cash' => 'bg-success',
                                    'e-wallet' => 'bg-info',
                                    'card' => 'bg-primary',
                                    default => 'bg-secondary'
                                };
                            ?>
                                <tr>
                                    <td>
                                        <code class="fs-6"><?php echo h($transaction['transaction_id']); ?></code>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary"><?php echo (int)$transaction['item_count']; ?> item(s)</span>
                                    </td>
                                    <td class="text-end fw-semibold">
                                        <?php echo formatCurrency($transaction['total_amount']); ?>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo $paymentClass; ?>">
                                            <?php echo ucfirst($transaction['payment_method']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <small><?php echo formatDateTime($transaction['transaction_date']); ?></small>
                                    </td>
                                    <td class="text-center">
                                        <a href="view-receipt.php?id=<?php echo $transaction['id']; ?>" class="btn btn-sm btn-outline-primary" title="View Receipt">
                                            <i class="bi bi-receipt"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-5">
                                    <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
                                    <strong>No transactions found</strong><br>
                                    <small>Try adjusting the date filter or make a new sale</small>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
