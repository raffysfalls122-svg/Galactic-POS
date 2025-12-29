<?php
/**
 * Galactic POS System - Cashier Dashboard
 * Overview of cashier's daily performance and quick actions
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';

$auth = new Auth();
$auth->requireLogin();

$db = Database::getInstance()->getConnection();
$user = $auth->getCurrentUser();

// Get cashier statistics for today
$cashier_id = $user['id'];

// Today's stats
$today_stats = $db->query("
    SELECT 
        COALESCE(SUM(total_amount), 0) as total_sales,
        COUNT(*) as transaction_count,
        COALESCE(AVG(total_amount), 0) as avg_sale
    FROM transactions 
    WHERE cashier_id = $cashier_id AND DATE(transaction_date) = CURDATE()
")->fetch_assoc();

// This week's stats
$week_stats = $db->query("
    SELECT 
        COALESCE(SUM(total_amount), 0) as total_sales,
        COUNT(*) as transaction_count
    FROM transactions 
    WHERE cashier_id = $cashier_id AND YEARWEEK(transaction_date, 1) = YEARWEEK(CURDATE(), 1)
")->fetch_assoc();

// Recent transactions
$recent_transactions = $db->query("
    SELECT transaction_id, total_amount, payment_method, transaction_date
    FROM transactions 
    WHERE cashier_id = $cashier_id 
    ORDER BY transaction_date DESC 
    LIMIT 5
");

// Hourly breakdown for today
$hourly_data = $db->query("
    SELECT 
        HOUR(transaction_date) as hour,
        COUNT(*) as count,
        SUM(total_amount) as total
    FROM transactions 
    WHERE cashier_id = $cashier_id AND DATE(transaction_date) = CURDATE()
    GROUP BY HOUR(transaction_date)
    ORDER BY hour
");

$hours = [];
$hourly_sales = [];
while ($row = $hourly_data->fetch_assoc()) {
    $hours[] = $row['hour'] . ':00';
    $hourly_sales[] = floatval($row['total']);
}

$page_title = 'Cashier Dashboard - ' . SITE_NAME;
include '../includes/header.php';
include '../includes/cashier-nav.php';
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-12">
            <h2 class="mb-0">
                <i class="bi bi-speedometer2 me-2"></i>Welcome back, <?php echo h($user['full_name']); ?>!
            </h2>
            <p class="text-muted">Here's your performance overview for today.</p>
        </div>
    </div>
    
    <!-- Statistics Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100 stat-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-2">Today's Sales</h6>
                            <h2 class="mb-0 text-success"><?php echo formatCurrency($today_stats['total_sales']); ?></h2>
                            <small class="text-muted"><?php echo $today_stats['transaction_count']; ?> transactions</small>
                        </div>
                        <div class="bg-success bg-opacity-10 p-3 rounded">
                            <i class="bi bi-currency-exchange text-success fs-2"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100 stat-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-2">Average Sale</h6>
                            <h2 class="mb-0 text-primary"><?php echo formatCurrency($today_stats['avg_sale']); ?></h2>
                            <small class="text-muted">Per transaction</small>
                        </div>
                        <div class="bg-primary bg-opacity-10 p-3 rounded">
                            <i class="bi bi-graph-up text-primary fs-2"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100 stat-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-2">This Week</h6>
                            <h2 class="mb-0 text-info"><?php echo formatCurrency($week_stats['total_sales']); ?></h2>
                            <small class="text-muted"><?php echo $week_stats['transaction_count']; ?> transactions</small>
                        </div>
                        <div class="bg-info bg-opacity-10 p-3 rounded">
                            <i class="bi bi-calendar-week text-info fs-2"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row">
        <!-- Quick Actions -->
        <div class="col-md-6 mb-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-lightning me-2"></i>Quick Actions</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <a href="pos.php" class="btn btn-primary btn-lg w-100 py-4">
                                <i class="bi bi-cart-plus fs-2 d-block mb-2"></i>
                                <span class="fs-5">Start New Sale</span>
                            </a>
                        </div>
                        <div class="col-12">
                            <a href="transactions.php" class="btn btn-outline-primary btn-lg w-100 py-3">
                                <i class="bi bi-receipt-cutoff fs-3 me-2"></i>
                                View My Transactions
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Recent Transactions -->
        <div class="col-md-6 mb-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>Recent Transactions</h5>
                    <a href="transactions.php" class="btn btn-sm btn-outline-primary">View All</a>
                </div>
                <div class="card-body p-0">
                    <?php if ($recent_transactions->num_rows > 0): ?>
                        <ul class="list-group list-group-flush">
                            <?php while ($txn = $recent_transactions->fetch_assoc()): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong class="text-primary"><?php echo h($txn['transaction_id']); ?></strong>
                                        <br><small class="text-muted"><?php echo formatDateTime($txn['transaction_date']); ?></small>
                                    </div>
                                    <div class="text-end">
                                        <strong><?php echo formatCurrency($txn['total_amount']); ?></strong>
                                        <br>
                                        <span class="badge bg-secondary"><?php echo ucfirst($txn['payment_method']); ?></span>
                                    </div>
                                </li>
                            <?php endwhile; ?>
                        </ul>
                    <?php else: ?>
                        <div class="text-center py-5 text-muted">
                            <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                            <p>No transactions today yet.</p>
                            <a href="pos.php" class="btn btn-primary">Start Your First Sale</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <?php if (count($hours) > 0): ?>
    <!-- Hourly Sales Chart -->
    <div class="row">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-bar-chart me-2"></i>Today's Hourly Sales</h5>
                </div>
                <div class="card-body">
                    <canvas id="hourlyChart" height="100"></canvas>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
    const ctx = document.getElementById('hourlyChart').getContext('2d');
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($hours); ?>,
            datasets: [{
                label: 'Sales (₱)',
                data: <?php echo json_encode($hourly_sales); ?>,
                backgroundColor: 'rgba(13, 110, 253, 0.7)',
                borderColor: 'rgba(13, 110, 253, 1)',
                borderWidth: 1,
                borderRadius: 5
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
</div>

<?php include '../includes/footer.php'; ?>
