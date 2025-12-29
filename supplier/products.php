<?php
/**
 * Galactic POS System - Supplier Products
 * View products supplied by this supplier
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

// Get products
$products = [];
$search = trim($_GET['search'] ?? '');
$stock_filter = $_GET['stock'] ?? '';

if ($hasSupplierCol) {
    $where = "p.supplier_id = $supplier_id";
    
    if ($search) {
        $searchEsc = $db->real_escape_string($search);
        $where .= " AND (p.name LIKE '%$searchEsc%' OR p.barcode LIKE '%$searchEsc%')";
    }
    
    if ($stock_filter === 'low') {
        $where .= " AND p.stock_quantity > 0 AND p.stock_quantity <= p.low_stock_threshold";
    } elseif ($stock_filter === 'out') {
        $where .= " AND p.stock_quantity = 0";
    } elseif ($stock_filter === 'in') {
        $where .= " AND p.stock_quantity > p.low_stock_threshold";
    }
    
    $result = $db->query("
        SELECT p.*, c.name as category_name 
        FROM products p 
        LEFT JOIN categories c ON p.category_id = c.id 
        WHERE $where 
        ORDER BY p.name
    ");
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
}

$page_title = 'My Products - ' . SITE_NAME;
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
                <h2 class="mb-0"><i class="bi bi-box-seam me-2"></i>My Products</h2>
                <p class="text-muted mb-0">Products supplied by your company</p>
            </div>
        </div>
        
        <!-- Search and Filter -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label">Search</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control" name="search" placeholder="Product name or barcode..." value="<?php echo h($search); ?>">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Stock Status</label>
                        <select class="form-select" name="stock">
                            <option value="">All Status</option>
                            <option value="in" <?php echo $stock_filter === 'in' ? 'selected' : ''; ?>>In Stock</option>
                            <option value="low" <?php echo $stock_filter === 'low' ? 'selected' : ''; ?>>Low Stock</option>
                            <option value="out" <?php echo $stock_filter === 'out' ? 'selected' : ''; ?>>Out of Stock</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-info me-2"><i class="bi bi-funnel me-1"></i>Filter</button>
                        <a href="products.php" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Products Table -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-list-ul me-2"></i>Products (<?php echo count($products); ?>)</h5>
            </div>
            <div class="card-body p-0">
                <?php if (empty($products)): ?>
                    <div class="text-center py-5">
                        <i class="bi bi-box-seam fs-1 text-muted d-block mb-2"></i>
                        <span class="text-muted">No products found</span>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th>Barcode</th>
                                    <th>Product Name</th>
                                    <th>Category</th>
                                    <th class="text-end">Price</th>
                                    <th class="text-center">Stock</th>
                                    <th class="text-center">Low Stock Alert</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($products as $product): ?>
                                    <tr>
                                        <td><code><?php echo h($product['barcode']); ?></code></td>
                                        <td><strong><?php echo h($product['name']); ?></strong></td>
                                        <td><?php echo h($product['category_name'] ?? 'Uncategorized'); ?></td>
                                        <td class="text-end"><?php echo formatCurrency($product['price']); ?></td>
                                        <td class="text-center">
                                            <strong><?php echo number_format($product['stock_quantity']); ?></strong>
                                        </td>
                                        <td class="text-center"><?php echo number_format($product['low_stock_threshold']); ?></td>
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
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
