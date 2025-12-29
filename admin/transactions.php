<?php
/**
 * Galactic POS System - All Transactions
 * Admin view of all system transactions
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';
require_once '../includes/functions.php';

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();

// Pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 20;
$offset = ($page - 1) * $per_page;

// Search and filter
$search = trim($_GET['search'] ?? '');
$filter_date = $_GET['date'] ?? '';
$filter_cashier = (int)($_GET['cashier'] ?? 0);
$filter_payment = $_GET['payment'] ?? '';

// Get cashiers for filter
$cashiers = $db->query("SELECT id, full_name FROM users WHERE role = 'cashier' ORDER BY full_name");

// Build query
$where_conditions = [];
$params = [];
$types = '';

if (!empty($search)) {
    $where_conditions[] = "(t.transaction_id LIKE ? OR u.full_name LIKE ?)";
    $search_term = "%{$search}%";
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= 'ss';
}

if (!empty($filter_date)) {
    $where_conditions[] = "DATE(t.transaction_date) = ?";
    $params[] = $filter_date;
    $types .= 's';
}

if ($filter_cashier > 0) {
    $where_conditions[] = "t.cashier_id = ?";
    $params[] = $filter_cashier;
    $types .= 'i';
}

if (!empty($filter_payment)) {
    $where_conditions[] = "t.payment_method = ?";
    $params[] = $filter_payment;
    $types .= 's';
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get summary stats
$summary_query = "SELECT 
    COUNT(*) as total_count,
    COALESCE(SUM(total_amount), 0) as total_sales
    FROM transactions t 
    JOIN users u ON t.cashier_id = u.id 
    $where_clause";

if (!empty($params)) {
    $summary_stmt = $db->prepare($summary_query);
    $summary_stmt->bind_param($types, ...$params);
    $summary_stmt->execute();
    $summary = $summary_stmt->get_result()->fetch_assoc();
} else {
    $summary = $db->query($summary_query)->fetch_assoc();
}

$total_transactions = $summary['total_count'];
$total_pages = ceil($total_transactions / $per_page);

// Get transactions
$query = "SELECT t.*, u.full_name as cashier_name,
          (SELECT COUNT(*) FROM transaction_items WHERE transaction_id = t.id) as item_count
          FROM transactions t 
          JOIN users u ON t.cashier_id = u.id 
          $where_clause
          ORDER BY t.transaction_date DESC 
          LIMIT ? OFFSET ?";

$all_params = array_merge($params, [$per_page, $offset]);
$all_types = $types . 'ii';

$stmt = $db->prepare($query);
if (!empty($all_params)) {
    $stmt->bind_param($all_types, ...$all_params);
}
$stmt->execute();
$result = $stmt->get_result();

$page_title = 'Transactions - ' . SITE_NAME;
include '../includes/header.php';
include '../includes/admin-nav.php';
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-md-6">
            <h2 class="mb-0"><i class="bi bi-receipt me-2"></i>All Transactions</h2>
            <p class="text-muted">View and manage all sales transactions</p>
        </div>
        <div class="col-md-6 text-end">
            <a href="reports.php" class="btn btn-outline-primary">
                <i class="bi bi-graph-up me-1"></i> View Reports
            </a>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card border-0 shadow-sm stat-card">
                <div class="card-body">
                    <h6 class="text-muted mb-2">Transactions Found</h6>
                    <h3 class="mb-0"><?php echo number_format($total_transactions); ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card border-0 shadow-sm stat-card">
                <div class="card-body">
                    <h6 class="text-muted mb-2">Total Amount</h6>
                    <h3 class="mb-0 text-success"><?php echo formatCurrency($summary['total_sales']); ?></h3>
                </div>
            </div>
        </div>
    </div>

    <!-- Search and Filter -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label">Search</label>
                    <input type="text" name="search" class="form-control" placeholder="Transaction ID or cashier..." value="<?php echo h($search); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Date</label>
                    <input type="date" name="date" class="form-control" value="<?php echo h($filter_date); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Cashier</label>
                    <select name="cashier" class="form-select">
                        <option value="">All Cashiers</option>
                        <?php while ($c = $cashiers->fetch_assoc()): ?>
                            <option value="<?php echo $c['id']; ?>" <?php echo $filter_cashier == $c['id'] ? 'selected' : ''; ?>>
                                <?php echo h($c['full_name']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Payment</label>
                    <select name="payment" class="form-select">
                        <option value="">All Methods</option>
                        <option value="cash" <?php echo $filter_payment === 'cash' ? 'selected' : ''; ?>>Cash</option>
                        <option value="e-wallet" <?php echo $filter_payment === 'e-wallet' ? 'selected' : ''; ?>>E-Wallet</option>
                        <option value="card" <?php echo $filter_payment === 'card' ? 'selected' : ''; ?>>Card</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i>Search</button>
                    <a href="transactions.php" class="btn btn-outline-secondary">Clear</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Transactions Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white">
            <h5 class="mb-0"><i class="bi bi-list-ul me-2"></i>Transaction List</h5>
        </div>
        <div class="card-body p-0">
            <?php if ($result->num_rows > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Transaction ID</th>
                                <th>Date & Time</th>
                                <th>Cashier</th>
                                <th class="text-center">Items</th>
                                <th>Payment</th>
                                <th class="text-end">Amount</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($transaction = $result->fetch_assoc()): 
                                $paymentClass = match($transaction['payment_method']) {
                                    'cash' => 'bg-success',
                                    'e-wallet' => 'bg-info',
                                    'card' => 'bg-primary',
                                    default => 'bg-secondary'
                                };
                            ?>
                                <tr>
                                    <td><code class="fs-6"><?php echo h($transaction['transaction_id']); ?></code></td>
                                    <td><small><?php echo formatDateTime($transaction['transaction_date']); ?></small></td>
                                    <td>
                                        <i class="bi bi-person-circle me-1 text-muted"></i>
                                        <?php echo h($transaction['cashier_name']); ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-secondary"><?php echo (int)$transaction['item_count']; ?></span>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo $paymentClass; ?>"><?php echo ucfirst($transaction['payment_method']); ?></span>
                                    </td>
                                    <td class="text-end fw-semibold"><?php echo formatCurrency($transaction['total_amount']); ?></td>
                                    <td class="text-center">
                                        <a href="view-transaction.php?id=<?php echo $transaction['id']; ?>" class="btn btn-sm btn-outline-primary" title="View Details">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="card-footer bg-white">
                        <nav>
                            <ul class="pagination justify-content-center mb-0">
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&date=<?php echo $filter_date; ?>&cashier=<?php echo $filter_cashier; ?>&payment=<?php echo $filter_payment; ?>">
                                            <i class="bi bi-chevron-left"></i>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                
                                <?php 
                                $start_page = max(1, $page - 2);
                                $end_page = min($total_pages, $page + 2);
                                
                                for ($i = $start_page; $i <= $end_page; $i++): 
                                ?>
                                    <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&date=<?php echo $filter_date; ?>&cashier=<?php echo $filter_cashier; ?>&payment=<?php echo $filter_payment; ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                
                                <?php if ($page < $total_pages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&date=<?php echo $filter_date; ?>&cashier=<?php echo $filter_cashier; ?>&payment=<?php echo $filter_payment; ?>">
                                            <i class="bi bi-chevron-right"></i>
                                        </a>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                        <p class="text-center text-muted small mb-0 mt-2">
                            Showing <?php echo ($offset + 1); ?>-<?php echo min($offset + $per_page, $total_transactions); ?> of <?php echo $total_transactions; ?> transactions
                        </p>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="text-center text-muted py-5">
                    <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
                    <strong>No transactions found</strong><br>
                    <small>Try adjusting your search filters</small>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
