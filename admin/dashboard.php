<?php
/**
 * Galactic POS System - Admin Dashboard
 * Overview of system statistics and recent activities
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();
$user = $auth->getCurrentUser();

// Get dashboard statistics
$stats = [];

// Total products
$stats['total_products'] = $db->query("SELECT COUNT(*) as count FROM products")->fetch_assoc()['count'];

// Low stock products
$stats['low_stock'] = $db->query("SELECT COUNT(*) as count FROM products WHERE stock_quantity <= low_stock_threshold AND stock_quantity > 0")->fetch_assoc()['count'];

// Out of stock products
$stats['out_of_stock'] = $db->query("SELECT COUNT(*) as count FROM products WHERE stock_quantity = 0")->fetch_assoc()['count'];

// Today's sales
$stats['sales_today'] = $db->query("SELECT COALESCE(SUM(total_amount), 0) as total FROM transactions WHERE DATE(transaction_date) = CURDATE()")->fetch_assoc()['total'];

// Today's transactions
$stats['transactions_today'] = $db->query("SELECT COUNT(*) as count FROM transactions WHERE DATE(transaction_date) = CURDATE()")->fetch_assoc()['count'];

// This week's sales
$stats['sales_week'] = $db->query("SELECT COALESCE(SUM(total_amount), 0) as total FROM transactions WHERE YEARWEEK(transaction_date, 1) = YEARWEEK(CURDATE(), 1)")->fetch_assoc()['total'];

// This month's sales
$stats['sales_month'] = $db->query("SELECT COALESCE(SUM(total_amount), 0) as total FROM transactions WHERE MONTH(transaction_date) = MONTH(CURDATE()) AND YEAR(transaction_date) = YEAR(CURDATE())")->fetch_assoc()['total'];

// Total users
$stats['total_users'] = $db->query("SELECT COUNT(*) as count FROM users")->fetch_assoc()['count'];

// Total categories
$stats['total_categories'] = $db->query("SELECT COUNT(*) as count FROM categories")->fetch_assoc()['count'];

// Get recent transactions
$recent_transactions = $db->query("
    SELECT t.*, u.full_name as cashier_name 
    FROM transactions t 
    JOIN users u ON t.cashier_id = u.id 
    ORDER BY t.transaction_date DESC 
    LIMIT 10
");

// Get low stock products
$low_stock_products = $db->query("
    SELECT p.*, c.name as category_name 
    FROM products p 
    LEFT JOIN categories c ON p.category_id = c.id 
    WHERE p.stock_quantity <= p.low_stock_threshold 
    ORDER BY p.stock_quantity ASC 
    LIMIT 5
");

// Get sales data for chart (last 7 days)
$sales_chart_data = $db->query("
    SELECT DATE(transaction_date) as date, 
           COALESCE(SUM(total_amount), 0) as total,
           COUNT(*) as count
    FROM transactions 
    WHERE transaction_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    GROUP BY DATE(transaction_date)
    ORDER BY date ASC
");

$chart_labels = [];
$chart_data = [];
$chart_counts = [];

while ($row = $sales_chart_data->fetch_assoc()) {
    $chart_labels[] = date('M d', strtotime($row['date']));
    $chart_data[] = floatval($row['total']);
    $chart_counts[] = intval($row['count']);
}

// Get top selling products today
$top_products_today = $db->query("
    SELECT p.name, SUM(ti.quantity) as qty_sold, SUM(ti.subtotal) as revenue
    FROM transaction_items ti
    JOIN transactions t ON ti.transaction_id = t.id
    JOIN products p ON ti.product_id = p.id
    WHERE DATE(t.transaction_date) = CURDATE()
    GROUP BY ti.product_id
    ORDER BY qty_sold DESC
    LIMIT 5
");

$page_title = 'Admin Dashboard - ' . SITE_NAME;
include '../includes/header.php';
include '../includes/admin-nav.php';
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-12">
            <h2 class="mb-0">
                <i class="bi bi-speedometer2 me-2"></i>Admin Dashboard
            </h2>
            <p class="text-muted">Welcome back, <?php echo h($user['full_name']); ?>! Here's what's happening today.</p>
        </div>
    </div>
    
    <!-- Statistics Cards - Row 1 -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm h-100 stat-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-2">Today's Sales</h6>
                            <h3 class="mb-0 text-success"><?php echo formatCurrency($stats['sales_today']); ?></h3>
                            <small class="text-muted"><?php echo number_format($stats['transactions_today']); ?> transactions</small>
                        </div>
                        <div class="bg-success bg-opacity-10 p-3 rounded">
                            <i class="bi bi-currency-exchange text-success fs-2"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="card border-0 shadow-sm h-100 stat-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-2">This Week</h6>
                            <h3 class="mb-0 text-primary"><?php echo formatCurrency($stats['sales_week']); ?></h3>
                            <small class="text-muted">Weekly revenue</small>
                        </div>
                        <div class="bg-primary bg-opacity-10 p-3 rounded">
                            <i class="bi bi-graph-up-arrow text-primary fs-2"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="card border-0 shadow-sm h-100 stat-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-2">This Month</h6>
                            <h3 class="mb-0 text-info"><?php echo formatCurrency($stats['sales_month']); ?></h3>
                            <small class="text-muted">Monthly revenue</small>
                        </div>
                        <div class="bg-info bg-opacity-10 p-3 rounded">
                            <i class="bi bi-calendar-check text-info fs-2"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="card border-0 shadow-sm h-100 stat-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-2">Total Products</h6>
                            <h3 class="mb-0"><?php echo number_format($stats['total_products']); ?></h3>
                            <small class="text-muted"><?php echo $stats['total_categories']; ?> categories</small>
                        </div>
                        <div class="bg-secondary bg-opacity-10 p-3 rounded">
                            <i class="bi bi-box-seam text-secondary fs-2"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Alerts Row -->
    <?php if ($stats['low_stock'] > 0 || $stats['out_of_stock'] > 0): ?>
    <div class="row mb-4">
        <div class="col-12">
            <?php if ($stats['out_of_stock'] > 0): ?>
                <div class="alert alert-danger d-flex align-items-center mb-2" role="alert">
                    <i class="bi bi-exclamation-octagon-fill me-2 fs-5"></i>
                    <div>
                        <strong><?php echo $stats['out_of_stock']; ?> product(s) are out of stock!</strong>
                        <a href="inventory.php" class="alert-link ms-2">View Inventory</a>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if ($stats['low_stock'] > 0): ?>
                <div class="alert alert-warning d-flex align-items-center" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                    <div>
                        <strong><?php echo $stats['low_stock']; ?> product(s) are running low on stock.</strong>
                        <a href="inventory.php" class="alert-link ms-2">Restock Now</a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
    
    <div class="row mb-4">
        <!-- Sales Chart -->
        <div class="col-md-8">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="bi bi-bar-chart-line me-2"></i>Sales Overview (Last 7 Days)</h5>
                </div>
                <div class="card-body">
                    <canvas id="salesChart" height="200"></canvas>
                </div>
            </div>
        </div>
        
        <!-- Quick Stats -->
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-lightning me-2"></i>Quick Stats</h5>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom">
                        <span class="text-muted">Total Users</span>
                        <span class="badge bg-primary rounded-pill fs-6"><?php echo $stats['total_users']; ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom">
                        <span class="text-muted">Categories</span>
                        <span class="badge bg-info rounded-pill fs-6"><?php echo $stats['total_categories']; ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom">
                        <span class="text-muted">Low Stock Items</span>
                        <span class="badge bg-warning text-dark rounded-pill fs-6"><?php echo $stats['low_stock']; ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted">Out of Stock</span>
                        <span class="badge bg-danger rounded-pill fs-6"><?php echo $stats['out_of_stock']; ?></span>
                    </div>
                </div>
                <div class="card-footer bg-white border-0">
                    <div class="d-grid gap-2">
                        <a href="products.php" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-box-seam me-1"></i>Manage Products
                        </a>
                        <a href="inventory.php" class="btn btn-outline-warning btn-sm">
                            <i class="bi bi-archive me-1"></i>Manage Inventory
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row">
        <!-- Recent Transactions -->
        <div class="col-md-8 mb-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="bi bi-receipt me-2"></i>Recent Transactions</h5>
                    <a href="transactions.php" class="btn btn-sm btn-outline-primary">View All</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Transaction ID</th>
                                    <th>Cashier</th>
                                    <th>Total</th>
                                    <th>Payment</th>
                                    <th>Date</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($recent_transactions->num_rows > 0): ?>
                                    <?php while ($transaction = $recent_transactions->fetch_assoc()): ?>
                                        <tr>
                                            <td><code class="text-primary"><?php echo h($transaction['transaction_id']); ?></code></td>
                                            <td><?php echo h($transaction['cashier_name']); ?></td>
                                            <td><strong><?php echo formatCurrency($transaction['total_amount']); ?></strong></td>
                                            <td>
                                                <?php 
                                                $badgeClass = match($transaction['payment_method']) {
                                                    'cash' => 'bg-success',
                                                    'e-wallet' => 'bg-info',
                                                    'card' => 'bg-primary',
                                                    default => 'bg-secondary'
                                                };
                                                ?>
                                                <span class="badge <?php echo $badgeClass; ?>"><?php echo ucfirst($transaction['payment_method']); ?></span>
                                            </td>
                                            <td><?php echo formatDateTime($transaction['transaction_date']); ?></td>
                                            <td>
                                                <a href="view-transaction.php?id=<?php echo $transaction['id']; ?>" class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">
                                            <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                                            No transactions yet
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Low Stock Products & Top Products -->
        <div class="col-md-4 mb-4">
            <!-- Low Stock Alert -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-warning bg-opacity-25 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 text-warning"><i class="bi bi-exclamation-triangle me-2"></i>Low Stock Alert</h5>
                </div>
                <div class="card-body p-0">
                    <?php if ($low_stock_products->num_rows > 0): ?>
                        <ul class="list-group list-group-flush">
                            <?php while ($product = $low_stock_products->fetch_assoc()): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong><?php echo h($product['name']); ?></strong>
                                        <br><small class="text-muted"><?php echo h($product['barcode']); ?></small>
                                    </div>
                                    <span class="badge <?php echo $product['stock_quantity'] == 0 ? 'bg-danger' : 'bg-warning text-dark'; ?> rounded-pill">
                                        <?php echo $product['stock_quantity']; ?> left
                                    </span>
                                </li>
                            <?php endwhile; ?>
                        </ul>
                    <?php else: ?>
                        <div class="text-center text-muted py-4">
                            <i class="bi bi-check-circle fs-1 text-success d-block mb-2"></i>
                            All products are well stocked!
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Top Products Today -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-trophy me-2"></i>Top Products Today</h5>
                </div>
                <div class="card-body p-0">
                    <?php if ($top_products_today->num_rows > 0): ?>
                        <ul class="list-group list-group-flush">
                            <?php $rank = 1; while ($product = $top_products_today->fetch_assoc()): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <div>
                                        <span class="badge bg-primary me-2">#<?php echo $rank++; ?></span>
                                        <?php echo h($product['name']); ?>
                                    </div>
                                    <div class="text-end">
                                        <span class="badge bg-success"><?php echo $product['qty_sold']; ?> sold</span>
                                    </div>
                                </li>
                            <?php endwhile; ?>
                        </ul>
                    <?php else: ?>
                        <div class="text-center text-muted py-4">
                            <i class="bi bi-bar-chart fs-1 d-block mb-2"></i>
                            No sales today yet
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const ctx = document.getElementById('salesChart').getContext('2d');
new Chart(ctx, {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($chart_labels); ?>,
        datasets: [{
            label: 'Sales (₱)',
            data: <?php echo json_encode($chart_data); ?>,
            backgroundColor: 'rgba(13, 110, 253, 0.7)',
            borderColor: 'rgba(13, 110, 253, 1)',
            borderWidth: 1,
            borderRadius: 5
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                display: false
            },
            tooltip: {
                callbacks: {
                    label: function(context) {
                        return '₱' + context.parsed.y.toLocaleString(undefined, {minimumFractionDigits: 2});
                    }
                }
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    callback: function(value) {
                        return '₱' + value.toLocaleString();
                    }
                }
            }
        }
    }
});
</script>

<?php include '../includes/footer.php'; ?>
