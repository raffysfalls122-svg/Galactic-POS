<?php
/**
 * Supplier Navigation Component
 * Navigation bar for supplier portal
 */

// Check if supplier is logged in
if (!isset($_SESSION['supplier_id'])) {
    header('Location: ../index.php');
    exit;
}

$currentPage = basename($_SERVER['PHP_SELF']);
?>

<nav class="navbar navbar-expand-lg navbar-dark bg-success shadow-sm sticky-top">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center" href="dashboard.php">
            <i class="bi bi-rocket-takeoff-fill fs-4 me-2"></i>
            <span class="fw-bold">Galactic POS</span>
            <span class="badge bg-light text-success ms-2 small">Supplier</span>
        </a>
        
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#supplierNavbar">
            <span class="navbar-toggler-icon"></span>
        </button>
        
        <div class="collapse navbar-collapse" id="supplierNavbar">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>" href="dashboard.php">
                        <i class="bi bi-speedometer2 me-1"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'products.php' ? 'active' : '' ?>" href="products.php">
                        <i class="bi bi-box-seam me-1"></i> My Products
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'orders.php' ? 'active' : '' ?>" href="orders.php">
                        <i class="bi bi-cart3 me-1"></i> Purchase Orders
                    </a>
                </li>
            </ul>
            
            <ul class="navbar-nav">
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" id="supplierDropdown" role="button" data-bs-toggle="dropdown">
                        <i class="bi bi-building me-1"></i>
                        <?= htmlspecialchars($_SESSION['supplier_name'] ?? 'Supplier') ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <span class="dropdown-item-text text-muted small">
                                <i class="bi bi-upc me-1"></i>
                                <?= htmlspecialchars($_SESSION['supplier_code'] ?? '') ?>
                            </span>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="profile.php">
                                <i class="bi bi-person-gear me-1"></i> Profile Settings
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item text-danger" href="../logout.php">
                                <i class="bi bi-box-arrow-right me-1"></i> Logout
                            </a>
                        </li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>
