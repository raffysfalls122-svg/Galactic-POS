<?php
/**
 * Galactic POS System - Customer Transaction History
 * View customer's purchase history and details
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';

$auth = new Auth();
$auth->requireLogin();

$db = Database::getInstance()->getConnection();
$user = $auth->getCurrentUser();

$customer_id = intval($_GET['id'] ?? 0);

if ($customer_id <= 0) {
    header('Location: customers.php');
    exit;
}

// Check if customers table exists
$tableCheck = $db->query("SHOW TABLES LIKE 'customers'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    header('Location: customers.php');
    exit;
}

// Get customer details
$stmt = $db->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->bind_param("i", $customer_id);
$stmt->execute();
$customer = $stmt->get_result()->fetch_assoc();

if (!$customer) {
    header('Location: customers.php');
    exit;
}

// Check if customer_id column exists in transactions
$colCheck = $db->query("SHOW COLUMNS FROM transactions LIKE 'customer_id'");
$hasCustomerId = $colCheck && $colCheck->num_rows > 0;

// Get customer transactions
$transactions = [];
if ($hasCustomerId) {
    $result = $db->query("
        SELECT t.*, u.full_name as cashier_name,
               (SELECT COUNT(*) FROM transaction_items ti WHERE ti.transaction_id = t.id) as item_count
        FROM transactions t
        JOIN users u ON t.cashier_id = u.id
        WHERE t.customer_id = $customer_id
        ORDER BY t.created_at DESC
        LIMIT 50
    ");
    while ($row = $result->fetch_assoc()) {
        $transactions[] = $row;
    }
}

// Get customer returns
$returns = [];
$returnsCheck = $db->query("SHOW TABLES LIKE 'returns'");
if ($returnsCheck && $returnsCheck->num_rows > 0) {
    $result = $db->query("
        SELECT r.*, t.transaction_id as txn_code
        FROM returns r
        JOIN transactions t ON r.transaction_id = t.id
        WHERE r.customer_id = $customer_id
        ORDER BY r.created_at DESC
        LIMIT 20
    ");
    while ($row = $result->fetch_assoc()) {
        $returns[] = $row;
    }
}

// Calculate stats
$stats = [
    'total_transactions' => count($transactions),
    'total_spent' => $customer['total_spent'],
    'avg_order' => $customer['total_orders'] > 0 ? $customer['total_spent'] / $customer['total_orders'] : 0,
    'loyalty_points' => $customer['loyalty_points'],
    'total_returns' => count($returns)
];

$page_title = 'Customer History - ' . h($customer['full_name']) . ' - ' . SITE_NAME;
include '../includes/header.php';
if ($auth->isAdmin()) {
    include '../includes/admin-nav.php';
} else {
    include '../includes/cashier-nav.php';
}
?>

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div class="d-flex align-items-center">
            <a href="customers.php" class="btn btn-outline-secondary me-3">
                <i class="bi bi-arrow-left"></i>
            </a>
            <div class="avatar-circle-lg bg-primary text-white me-3">
                <?php echo strtoupper(substr($customer['full_name'], 0, 1)); ?>
            </div>
            <div>
                <h2 class="mb-0"><?php echo h($customer['full_name']); ?></h2>
                <span class="text-muted"><?php echo h($customer['customer_code']); ?></span>
                <span class="badge bg-<?php echo $customer['status'] === 'active' ? 'success' : 'secondary'; ?> ms-2">
                    <?php echo ucfirst($customer['status']); ?>
                </span>
            </div>
        </div>
        <button class="btn btn-primary" onclick="editCustomer(<?php echo $customer['id']; ?>)">
            <i class="bi bi-pencil me-1"></i> Edit Customer
        </button>
    </div>
    
    <!-- Customer Info Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Total Spent</h6>
                            <h4 class="mb-0 text-success"><?php echo formatCurrency($stats['total_spent']); ?></h4>
                        </div>
                        <i class="bi bi-cash-stack fs-1 text-success opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Total Orders</h6>
                            <h4 class="mb-0 text-primary"><?php echo number_format($customer['total_orders']); ?></h4>
                        </div>
                        <i class="bi bi-bag-check fs-1 text-primary opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Avg Order Value</h6>
                            <h4 class="mb-0 text-info"><?php echo formatCurrency($stats['avg_order']); ?></h4>
                        </div>
                        <i class="bi bi-graph-up fs-1 text-info opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Loyalty Points</h6>
                            <h4 class="mb-0 text-warning"><?php echo number_format($stats['loyalty_points']); ?></h4>
                        </div>
                        <i class="bi bi-star-fill fs-1 text-warning opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row">
        <!-- Customer Details -->
        <div class="col-md-4">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-person-vcard me-2"></i>Contact Information</h5>
                </div>
                <div class="card-body">
                    <table class="table table-borderless mb-0">
                        <tr>
                            <td class="text-muted" width="100"><i class="bi bi-telephone me-2"></i>Phone</td>
                            <td><?php echo $customer['phone'] ? h($customer['phone']) : '<span class="text-muted">—</span>'; ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted"><i class="bi bi-envelope me-2"></i>Email</td>
                            <td><?php echo $customer['email'] ? h($customer['email']) : '<span class="text-muted">—</span>'; ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted"><i class="bi bi-geo-alt me-2"></i>Address</td>
                            <td><?php echo $customer['address'] ? h($customer['address']) : '<span class="text-muted">—</span>'; ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted"><i class="bi bi-calendar me-2"></i>Member Since</td>
                            <td><?php echo date('M d, Y', strtotime($customer['created_at'])); ?></td>
                        </tr>
                    </table>
                </div>
            </div>
            
            <?php if ($customer['notes']): ?>
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-sticky me-2"></i>Notes</h5>
                </div>
                <div class="card-body">
                    <p class="mb-0"><?php echo nl2br(h($customer['notes'])); ?></p>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Loyalty Program -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-warning bg-opacity-10">
                    <h5 class="mb-0 text-warning"><i class="bi bi-star-fill me-2"></i>Loyalty Program</h5>
                </div>
                <div class="card-body text-center">
                    <h1 class="text-warning mb-2"><?php echo number_format($customer['loyalty_points']); ?></h1>
                    <p class="text-muted mb-3">Available Points</p>
                    <div class="progress mb-3" style="height: 10px;">
                        <?php 
                        $nextTier = 500;
                        $progress = min(100, ($customer['loyalty_points'] / $nextTier) * 100);
                        ?>
                        <div class="progress-bar bg-warning" style="width: <?php echo $progress; ?>%"></div>
                    </div>
                    <small class="text-muted"><?php echo number_format($nextTier - $customer['loyalty_points']); ?> points to next tier</small>
                </div>
            </div>
        </div>
        
        <!-- Transaction History -->
        <div class="col-md-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="bi bi-receipt me-2"></i>Transaction History</h5>
                    <span class="badge bg-primary"><?php echo count($transactions); ?> transactions</span>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($transactions)): ?>
                        <div class="text-center py-5">
                            <i class="bi bi-receipt fs-1 text-muted d-block mb-2"></i>
                            <span class="text-muted">No transactions found</span>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="bg-light">
                                    <tr>
                                        <th>Transaction ID</th>
                                        <th>Date</th>
                                        <th>Items</th>
                                        <th>Total</th>
                                        <th>Cashier</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($transactions as $txn): ?>
                                        <tr>
                                            <td><code><?php echo h($txn['transaction_id']); ?></code></td>
                                            <td><?php echo date('M d, Y h:i A', strtotime($txn['created_at'])); ?></td>
                                            <td><?php echo $txn['item_count']; ?> items</td>
                                            <td><strong><?php echo formatCurrency($txn['total_amount']); ?></strong></td>
                                            <td><?php echo h($txn['cashier_name']); ?></td>
                                            <td>
                                                <a href="view-transaction.php?id=<?php echo $txn['id']; ?>" class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Returns History -->
            <?php if (!empty($returns)): ?>
            <div class="card border-0 shadow-sm mt-4">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="bi bi-arrow-return-left me-2"></i>Returns History</h5>
                    <span class="badge bg-warning"><?php echo count($returns); ?> returns</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th>Return Code</th>
                                    <th>Transaction</th>
                                    <th>Date</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($returns as $ret): ?>
                                    <tr>
                                        <td><code><?php echo h($ret['return_code']); ?></code></td>
                                        <td><code><?php echo h($ret['txn_code']); ?></code></td>
                                        <td><?php echo date('M d, Y', strtotime($ret['created_at'])); ?></td>
                                        <td><strong><?php echo formatCurrency($ret['total_amount']); ?></strong></td>
                                        <td>
                                            <?php
                                            $statusClass = [
                                                'pending' => 'warning',
                                                'approved' => 'info',
                                                'completed' => 'success',
                                                'rejected' => 'danger'
                                            ];
                                            ?>
                                            <span class="badge bg-<?php echo $statusClass[$ret['status']] ?? 'secondary'; ?>">
                                                <?php echo ucfirst($ret['status']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>

<style>
.avatar-circle-lg {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 24px;
}
</style>

<script>
function editCustomer(id) {
    window.location.href = 'customers.php?edit=' + id;
}
</script>
