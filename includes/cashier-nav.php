<?php
/**
 * Galactic POS System - Cashier Navigation
 * Main navigation component for cashier users
 */

$current_page = basename($_SERVER['PHP_SELF']);
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center" href="<?php echo BASE_URL; ?>/cashier/dashboard.php">
            <i class="bi bi-rocket-takeoff me-2"></i>
            <span><?php echo SITE_NAME; ?></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>" href="<?php echo BASE_URL; ?>/cashier/dashboard.php">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'pos.php' ? 'active' : ''; ?>" href="<?php echo BASE_URL; ?>/cashier/pos.php">
                        <i class="bi bi-calculator"></i> Point of Sale
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'transactions.php' ? 'active' : ''; ?>" href="<?php echo BASE_URL; ?>/cashier/transactions.php">
                        <i class="bi bi-receipt"></i> My Transactions
                    </a>
                </li>
            </ul>
            <ul class="navbar-nav align-items-center">
                <li class="nav-item me-3 d-none d-lg-block">
                    <span class="nav-link text-white-50">
                        <i class="bi bi-clock me-1"></i>
                        <span id="currentTime"><?php echo date('h:i A'); ?></span>
                    </span>
                </li>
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
                            <li><a class="dropdown-item text-center text-primary" href="#">View All</a></li>
                        <?php endif; ?>
                    </ul>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-person-circle"></i> <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'User'); ?>
                        <span class="badge bg-light text-primary ms-1">Cashier</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                        <li><span class="dropdown-item-text text-muted small">Logged in as cashier</span></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="<?php echo BASE_URL; ?>/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                    </ul>
                </li>
                <li class="nav-item ms-2">
                    <a class="btn btn-outline-light btn-sm" href="<?php echo BASE_URL; ?>/logout.php" title="Logout">
                        <i class="bi bi-box-arrow-right"></i><span class="d-lg-none ms-1">Logout</span>
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<script>
// Update time every minute
setInterval(function() {
    const now = new Date();
    const timeString = now.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });
    document.getElementById('currentTime').textContent = timeString;
}, 60000);
</script>
