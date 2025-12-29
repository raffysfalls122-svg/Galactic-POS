<?php
/**
 * Galactic POS System - Admin Navigation
 * Main navigation component for admin users
 */

$current_page = basename($_SERVER['PHP_SELF']);

// Get low stock count for notification badge
$low_stock_count = 0;
if (isset($db)) {
    $result = $db->query("SELECT COUNT(*) as count FROM products WHERE stock_quantity <= low_stock_threshold");
    $low_stock_count = $result->fetch_assoc()['count'];
}
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center" href="<?php echo BASE_URL; ?>/admin/dashboard.php">
            <i class="bi bi-rocket-takeoff me-2"></i>
            <span><?php echo SITE_NAME; ?></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>" href="<?php echo BASE_URL; ?>/admin/dashboard.php">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?php echo in_array($current_page, ['products.php', 'add-product.php', 'edit-product.php', 'categories.php']) ? 'active' : ''; ?>" href="#" data-bs-toggle="dropdown">
                        <i class="bi bi-box-seam"></i> Products
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>/admin/products.php"><i class="bi bi-list-ul me-2"></i>All Products</a></li>
                        <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>/admin/add-product.php"><i class="bi bi-plus-circle me-2"></i>Add Product</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>/admin/categories.php"><i class="bi bi-tags me-2"></i>Categories</a></li>
                    </ul>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'inventory.php' ? 'active' : ''; ?>" href="<?php echo BASE_URL; ?>/admin/inventory.php">
                        <i class="bi bi-archive"></i> Inventory
                        <?php if ($low_stock_count > 0): ?>
                            <span class="badge bg-warning text-dark"><?php echo $low_stock_count; ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'users.php' ? 'active' : ''; ?>" href="<?php echo BASE_URL; ?>/admin/users.php">
                        <i class="bi bi-people"></i> Users
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'reports.php' ? 'active' : ''; ?>" href="<?php echo BASE_URL; ?>/admin/reports.php">
                        <i class="bi bi-graph-up"></i> Reports
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'transactions.php' ? 'active' : ''; ?>" href="<?php echo BASE_URL; ?>/admin/transactions.php">
                        <i class="bi bi-receipt"></i> Transactions
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'suppliers.php' || $current_page === 'purchase-orders.php' ? 'active' : ''; ?>" href="<?php echo BASE_URL; ?>/admin/suppliers.php">
                        <i class="bi bi-building"></i> Suppliers
                    </a>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?php echo in_array($current_page, ['activity-logs.php', 'returns.php', 'backup.php', 'customers.php', 'customer-history.php']) ? 'active' : ''; ?>" href="#" data-bs-toggle="dropdown">
                        <i class="bi bi-gear"></i> Settings
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>/admin/customers.php"><i class="bi bi-people-fill me-2"></i>Customers</a></li>
                        <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>/admin/activity-logs.php"><i class="bi bi-journal-text me-2"></i>Activity Logs</a></li>
                        <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>/admin/returns.php"><i class="bi bi-arrow-return-left me-2"></i>Returns & Refunds</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>/admin/backup.php"><i class="bi bi-database me-2"></i>Backup & Restore</a></li>
                    </ul>
                </li>
            </ul>
            <ul class="navbar-nav">
                <?php 
                $notificationCount = getUnreadNotificationCount($_SESSION['user_id']);
                ?>
                <li class="nav-item dropdown">
                    <a class="nav-link notification-bell" href="#" data-bs-toggle="dropdown">
                        <i class="bi bi-bell"></i>
                        <?php if ($notificationCount > 0): ?>
                        <span class="badge bg-danger"><?php echo $notificationCount > 9 ? '9+' : $notificationCount; ?></span>
                        <?php endif; ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end" style="min-width: 300px;">
                        <li><h6 class="dropdown-header">Notifications</h6></li>
                        <?php 
                        $notifications = getUserNotifications($_SESSION['user_id'], 5);
                        if (empty($notifications)): 
                        ?>
                        <li><span class="dropdown-item-text text-muted text-center py-3">No notifications</span></li>
                        <?php else: ?>
                            <?php foreach ($notifications as $notif): ?>
                            <li>
                                <a class="dropdown-item <?php echo $notif['is_read'] ? '' : 'bg-light'; ?>" href="<?php echo $notif['link'] ?: '#'; ?>">
                                    <strong class="d-block"><?php echo h($notif['title']); ?></strong>
                                    <small class="text-muted"><?php echo h(substr($notif['message'], 0, 50)); ?>...</small>
                                </a>
                            </li>
                            <?php endforeach; ?>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-center text-primary" href="<?php echo BASE_URL; ?>/admin/notifications.php">View All</a></li>
                        <?php endif; ?>
                    </ul>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                        <i class="bi bi-person-circle"></i> <?php echo h($_SESSION['full_name']); ?>
                        <span class="badge bg-primary ms-1">Admin</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><span class="dropdown-item-text text-muted small">Logged in as admin</span></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="<?php echo BASE_URL; ?>/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>
