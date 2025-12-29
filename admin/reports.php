<?php
/**
 * Galactic POS System - Sales Reports
 * Comprehensive sales analysis and reporting
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();

$date_from = $_GET['date_from'] ?? date('Y-m-d');
$date_to = $_GET['date_to'] ?? date('Y-m-d');

// Get sales summary
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_transactions,
        COALESCE(SUM(total_amount), 0) as total_sales,
        COALESCE(SUM(tax), 0) as total_tax,
        COALESCE(SUM(discount), 0) as total_discount,
        COALESCE(AVG(total_amount), 0) as average_sale,
        COALESCE(MAX(total_amount), 0) as max_sale,
        COALESCE(MIN(total_amount), 0) as min_sale
    FROM transactions 
    WHERE DATE(transaction_date) BETWEEN ? AND ?
");
$stmt->bind_param("ss", $date_from, $date_to);
$stmt->execute();
$summary = $stmt->get_result()->fetch_assoc();

// Get top selling products
$stmt = $db->prepare("
    SELECT 
        p.id,
        p.name,
        p.barcode,
        SUM(ti.quantity) as total_quantity,
        SUM(ti.subtotal) as total_sales,
        AVG(ti.unit_price) as avg_price
    FROM transaction_items ti
    JOIN transactions t ON ti.transaction_id = t.id
    JOIN products p ON ti.product_id = p.id
    WHERE DATE(t.transaction_date) BETWEEN ? AND ?
    GROUP BY p.id
    ORDER BY total_quantity DESC
    LIMIT 10
");
$stmt->bind_param("ss", $date_from, $date_to);
$stmt->execute();
$top_products = $stmt->get_result();

// Get payment method breakdown
$stmt = $db->prepare("
    SELECT 
        payment_method,
        COUNT(*) as count,
        SUM(total_amount) as total
    FROM transactions
    WHERE DATE(transaction_date) BETWEEN ? AND ?
    GROUP BY payment_method
");
$stmt->bind_param("ss", $date_from, $date_to);
$stmt->execute();
$payment_methods = $stmt->get_result();

// Payment methods data for chart
$payment_data = [];
while ($method = $payment_methods->fetch_assoc()) {
    $payment_data[] = $method;
}
$payment_methods->data_seek(0);

// Get cashier performance
$stmt = $db->prepare("
    SELECT 
        u.id,
        u.full_name,
        COUNT(t.id) as transaction_count,
        SUM(t.total_amount) as total_sales,
        AVG(t.total_amount) as avg_sale
    FROM transactions t
    JOIN users u ON t.cashier_id = u.id
    WHERE DATE(t.transaction_date) BETWEEN ? AND ?
    GROUP BY u.id
    ORDER BY total_sales DESC
");
$stmt->bind_param("ss", $date_from, $date_to);
$stmt->execute();
$cashier_performance = $stmt->get_result();

// Get daily sales trend
$stmt = $db->prepare("
    SELECT 
        DATE(transaction_date) as date,
        COUNT(*) as transactions,
        SUM(total_amount) as total
    FROM transactions
    WHERE DATE(transaction_date) BETWEEN ? AND ?
    GROUP BY DATE(transaction_date)
    ORDER BY date ASC
");
$stmt->bind_param("ss", $date_from, $date_to);
$stmt->execute();
$daily_trend = $stmt->get_result();

$trend_labels = [];
$trend_data = [];
while ($row = $daily_trend->fetch_assoc()) {
    $trend_labels[] = formatDate($row['date']);
    $trend_data[] = floatval($row['total']);
}

// Get category breakdown
$stmt = $db->prepare("
    SELECT 
        COALESCE(c.name, 'Uncategorized') as category,
        SUM(ti.quantity) as qty_sold,
        SUM(ti.subtotal) as revenue
    FROM transaction_items ti
    JOIN transactions t ON ti.transaction_id = t.id
    JOIN products p ON ti.product_id = p.id
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE DATE(t.transaction_date) BETWEEN ? AND ?
    GROUP BY c.id
    ORDER BY revenue DESC
");
$stmt->bind_param("ss", $date_from, $date_to);
$stmt->execute();
$category_breakdown = $stmt->get_result();

$page_title = 'Sales Reports - ' . SITE_NAME;
include '../includes/header.php';
include '../includes/admin-nav.php';
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-md-8">
            <h2 class="mb-0"><i class="bi bi-graph-up me-2"></i>Sales Reports</h2>
            <p class="text-muted">Comprehensive sales analysis and performance metrics</p>
        </div>
        <div class="col-md-4 text-end">
            <div class="dropdown d-inline-block me-2">
                <button class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown">
                    <i class="bi bi-download me-1"></i>Export
                </button>
                <ul class="dropdown-menu">
                    <li><a class="dropdown-item" href="api/export-report.php?type=transactions&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&format=csv"><i class="bi bi-file-earmark-spreadsheet me-2"></i>Transactions (CSV)</a></li>
                    <li><a class="dropdown-item" href="api/export-report.php?type=products&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&format=csv"><i class="bi bi-file-earmark-spreadsheet me-2"></i>Products Report (CSV)</a></li>
                    <li><a class="dropdown-item" href="api/export-report.php?type=summary&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&format=csv"><i class="bi bi-file-earmark-spreadsheet me-2"></i>Daily Summary (CSV)</a></li>
                </ul>
            </div>
            <button class="btn btn-success" onclick="window.print()">
                <i class="bi bi-printer me-1"></i>Print
            </button>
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
                    <button type="submit" class="btn btn-primary w-100">Apply Filter</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Sales Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm stat-card">
                <div class="card-body">
                    <h6 class="text-muted mb-2">Total Sales</h6>
                    <h3 class="mb-0 text-success"><?php echo formatCurrency($summary['total_sales']); ?></h3>
                    <small class="text-muted"><?php echo number_format($summary['total_transactions']); ?> transactions</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm stat-card">
                <div class="card-body">
                    <h6 class="text-muted mb-2">Average Sale</h6>
                    <h3 class="mb-0 text-primary"><?php echo formatCurrency($summary['average_sale']); ?></h3>
                    <small class="text-muted">Per transaction</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm stat-card">
                <div class="card-body">
                    <h6 class="text-muted mb-2">Total Tax</h6>
                    <h3 class="mb-0 text-info"><?php echo formatCurrency($summary['total_tax']); ?></h3>
                    <small class="text-muted">Collected</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm stat-card">
                <div class="card-body">
                    <h6 class="text-muted mb-2">Total Discounts</h6>
                    <h3 class="mb-0 text-warning"><?php echo formatCurrency($summary['total_discount']); ?></h3>
                    <small class="text-muted">Applied</small>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Sales Trend Chart -->
    <?php if (count($trend_labels) > 1): ?>
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-graph-up me-2"></i>Sales Trend</h5>
                </div>
                <div class="card-body">
                    <canvas id="salesTrendChart" height="100"></canvas>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <div class="row">
        <!-- Top Selling Products -->
        <div class="col-md-6 mb-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-trophy me-2"></i>Top Selling Products</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Product</th>
                                    <th class="text-center">Qty Sold</th>
                                    <th class="text-end">Revenue</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $rank = 1; while ($product = $top_products->fetch_assoc()): ?>
                                    <tr>
                                        <td><span class="badge bg-primary"><?php echo $rank++; ?></span></td>
                                        <td>
                                            <strong><?php echo h($product['name']); ?></strong>
                                            <br><small class="text-muted"><?php echo h($product['barcode']); ?></small>
                                        </td>
                                        <td class="text-center"><?php echo number_format($product['total_quantity']); ?></td>
                                        <td class="text-end"><?php echo formatCurrency($product['total_sales']); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                                <?php if ($rank === 1): ?>
                                    <tr><td colspan="4" class="text-center text-muted py-4">No sales data available</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Payment Methods & Category Breakdown -->
        <div class="col-md-6 mb-4">
            <!-- Payment Methods -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-credit-card me-2"></i>Payment Methods</h5>
                </div>
                <div class="card-body">
                    <?php if (count($payment_data) > 0): ?>
                        <?php foreach ($payment_data as $method): 
                            $percentage = $summary['total_sales'] > 0 ? ($method['total'] / $summary['total_sales']) * 100 : 0;
                            $colorClass = match($method['payment_method']) {
                                'cash' => 'bg-success',
                                'e-wallet' => 'bg-info',
                                'card' => 'bg-primary',
                                default => 'bg-secondary'
                            };
                        ?>
                            <div class="mb-3">
                                <div class="d-flex justify-content-between mb-1">
                                    <span><?php echo ucfirst($method['payment_method']); ?></span>
                                    <span><?php echo formatCurrency($method['total']); ?> (<?php echo $method['count']; ?>)</span>
                                </div>
                                <div class="progress" style="height: 8px;">
                                    <div class="progress-bar <?php echo $colorClass; ?>" style="width: <?php echo $percentage; ?>%"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="text-muted text-center py-4">No payment data available</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Category Breakdown -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-tags me-2"></i>Sales by Category</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Category</th>
                                    <th class="text-center">Items Sold</th>
                                    <th class="text-end">Revenue</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $hasCategories = false; while ($cat = $category_breakdown->fetch_assoc()): $hasCategories = true; ?>
                                    <tr>
                                        <td><?php echo h($cat['category']); ?></td>
                                        <td class="text-center"><?php echo number_format($cat['qty_sold']); ?></td>
                                        <td class="text-end"><?php echo formatCurrency($cat['revenue']); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                                <?php if (!$hasCategories): ?>
                                    <tr><td colspan="3" class="text-center text-muted py-4">No category data available</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Cashier Performance -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white">
            <h5 class="mb-0"><i class="bi bi-people me-2"></i>Cashier Performance</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Cashier</th>
                            <th class="text-center">Transactions</th>
                            <th class="text-end">Total Sales</th>
                            <th class="text-end">Average Sale</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $hasCashiers = false; while ($cashier = $cashier_performance->fetch_assoc()): $hasCashiers = true; ?>
                            <tr>
                                <td>
                                    <i class="bi bi-person-circle me-2 text-muted"></i>
                                    <strong><?php echo h($cashier['full_name']); ?></strong>
                                </td>
                                <td class="text-center"><?php echo number_format($cashier['transaction_count']); ?></td>
                                <td class="text-end"><?php echo formatCurrency($cashier['total_sales']); ?></td>
                                <td class="text-end"><?php echo formatCurrency($cashier['avg_sale']); ?></td>
                            </tr>
                        <?php endwhile; ?>
                        <?php if (!$hasCashiers): ?>
                            <tr><td colspan="4" class="text-center text-muted py-4">No cashier data available</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if (count($trend_labels) > 1): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const ctx = document.getElementById('salesTrendChart').getContext('2d');
new Chart(ctx, {
    type: 'line',
    data: {
        labels: <?php echo json_encode($trend_labels); ?>,
        datasets: [{
            label: 'Daily Sales',
            data: <?php echo json_encode($trend_data); ?>,
            borderColor: 'rgba(13, 110, 253, 1)',
            backgroundColor: 'rgba(13, 110, 253, 0.1)',
            tension: 0.3,
            fill: true
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { display: false }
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
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
