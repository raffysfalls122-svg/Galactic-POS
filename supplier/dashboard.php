<?php
/**
 * Galactic POS System - Supplier Dashboard
 * Main dashboard for supplier users
 */

require_once '../config.php';
require_once '../db.php';

// Check supplier session
if (!isset($_SESSION['supplier_id'])) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$supplier_id = $_SESSION['supplier_id'];

// Get supplier info
$stmt = $db->prepare("SELECT * FROM suppliers WHERE id = ?");
$stmt->bind_param("i", $supplier_id);
$stmt->execute();
$supplier = $stmt->get_result()->fetch_assoc();

if (!$supplier) {
    session_destroy();
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

// Check if supplier_id column exists in products
$colCheck = $db->query("SHOW COLUMNS FROM products LIKE 'supplier_id'");
$hasSupplierCol = $colCheck && $colCheck->num_rows > 0;

// Get supplier stats
$stats = [
    'total_products' => 0,
    'low_stock_products' => 0,
    'out_of_stock' => 0,
    'total_value' => 0
];

if ($hasSupplierCol) {
    $statsQuery = $db->query("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN stock_quantity <= low_stock_threshold AND stock_quantity > 0 THEN 1 ELSE 0 END) as low_stock,
            SUM(CASE WHEN stock_quantity = 0 THEN 1 ELSE 0 END) as out_of_stock,
            SUM(price * stock_quantity) as total_value
        FROM products WHERE supplier_id = $supplier_id
    ");
    $stats = $statsQuery->fetch_assoc();
}

// Get products supplied by this supplier
$products = [];
if ($hasSupplierCol) {
    $result = $db->query("
        SELECT p.*, c.name as category_name 
        FROM products p 
        LEFT JOIN categories c ON p.category_id = c.id 
        WHERE p.supplier_id = $supplier_id 
        ORDER BY p.name
    ");
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
}

$page_title = 'Supplier Dashboard - ' . SITE_NAME;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
</head>
<body>
    <!-- Supplier Navigation -->
    <?php include '../includes/supplier-nav.php'; ?>

    <div class="container-fluid py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="mb-0"><i class="bi bi-speedometer2 me-2"></i>Supplier Dashboard</h2>
                <p class="text-muted mb-0">Welcome back, <?php echo h($supplier['company_name']); ?>!</p>
            </div>
        </div>
        
        <!-- Stats Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card border-0 shadow-sm bg-primary text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="mb-1 opacity-75">Total Products</h6>
                                <h3 class="mb-0"><?php echo number_format($stats['total'] ?? 0); ?></h3>
                            </div>
                            <i class="bi bi-box-seam fs-1 opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm bg-warning text-dark">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="mb-1 opacity-75">Low Stock</h6>
                                <h3 class="mb-0"><?php echo number_format($stats['low_stock'] ?? 0); ?></h3>
                            </div>
                            <i class="bi bi-exclamation-triangle fs-1 opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm bg-danger text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="mb-1 opacity-75">Out of Stock</h6>
                                <h3 class="mb-0"><?php echo number_format($stats['out_of_stock'] ?? 0); ?></h3>
                            </div>
                            <i class="bi bi-x-circle fs-1 opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm bg-success text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="mb-1 opacity-75">Inventory Value</h6>
                                <h3 class="mb-0"><?php echo formatCurrency($stats['total_value'] ?? 0); ?></h3>
                            </div>
                            <i class="bi bi-currency-exchange fs-1 opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Company Info -->
        <div class="row">
            <div class="col-md-4">
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="bi bi-building me-2"></i>Company Information</h5>
                    </div>
                    <div class="card-body">
                        <table class="table table-borderless mb-0">
                            <tr>
                                <td class="text-muted">Code:</td>
                                <td><strong><?php echo h($supplier['supplier_code']); ?></strong></td>
                            </tr>
                            <tr>
                                <td class="text-muted">Contact:</td>
                                <td><?php echo h($supplier['contact_person'] ?: '—'); ?></td>
                            </tr>
                            <tr>
                                <td class="text-muted">Phone:</td>
                                <td><?php echo h($supplier['phone'] ?: '—'); ?></td>
                            </tr>
                            <tr>
                                <td class="text-muted">Email:</td>
                                <td><?php echo h($supplier['email'] ?: '—'); ?></td>
                            </tr>
                            <tr>
                                <td class="text-muted">Payment:</td>
                                <td><?php echo h($supplier['payment_terms'] ?: '—'); ?></td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
            
            <div class="col-md-8">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="bi bi-box-seam me-2"></i>Products Supplied</h5>
                        <span class="badge bg-primary"><?php echo count($products); ?> products</span>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($products)): ?>
                            <div class="text-center py-5">
                                <i class="bi bi-box-seam fs-1 text-muted d-block mb-2"></i>
                                <span class="text-muted">No products assigned yet</span>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead class="bg-light">
                                        <tr>
                                            <th>Product</th>
                                            <th>Category</th>
                                            <th class="text-end">Price</th>
                                            <th class="text-center">Stock</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach (array_slice($products, 0, 10) as $product): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo h($product['name']); ?></strong>
                                                    <br><small class="text-muted"><?php echo h($product['barcode']); ?></small>
                                                </td>
                                                <td><?php echo h($product['category_name'] ?? 'Uncategorized'); ?></td>
                                                <td class="text-end"><?php echo formatCurrency($product['price']); ?></td>
                                                <td class="text-center"><?php echo number_format($product['stock_quantity']); ?></td>
                                                <td>
                                                    <?php if ($product['stock_quantity'] <= 0): ?>
                                                        <span class="badge bg-danger">Out of Stock</span>
                                                    <?php elseif ($product['stock_quantity'] <= $product['low_stock_threshold']): ?>
                                                        <span class="badge bg-warning text-dark">Low Stock</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-success">In Stock</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php if (count($products) > 10): ?>
                                <div class="card-footer bg-white text-center">
                                    <a href="products.php" class="btn btn-sm btn-outline-primary">View All Products</a>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
