<?php
/**
 * Galactic POS System - Product Management
 * Admin interface for managing products
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';
require_once '../includes/functions.php';

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();

// Get all categories for filter
$categories = $db->query("SELECT * FROM categories ORDER BY name");

// Check if suppliers table exists and get suppliers
$suppliers = [];
$suppliersCheck = $db->query("SHOW TABLES LIKE 'suppliers'");
$hasSuppliers = $suppliersCheck && $suppliersCheck->num_rows > 0;
if ($hasSuppliers) {
    $suppliersResult = $db->query("SELECT * FROM suppliers ORDER BY company_name");
    while ($row = $suppliersResult->fetch_assoc()) {
        $suppliers[$row['id']] = $row;
    }
}

// Check if supplier_id column exists
$supplierColCheck = $db->query("SHOW COLUMNS FROM products LIKE 'supplier_id'");
$hasSupplierCol = $supplierColCheck && $supplierColCheck->num_rows > 0;

// Get search and filter parameters
$search = trim($_GET['search'] ?? '');
$category_filter = (int)($_GET['category'] ?? 0);
$supplier_filter = (int)($_GET['supplier_id'] ?? 0);

// Count products with different statuses
$counts = $db->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN stock_quantity = 0 THEN 1 ELSE 0 END) as out_of_stock,
        SUM(CASE WHEN stock_quantity > 0 AND stock_quantity <= low_stock_threshold THEN 1 ELSE 0 END) as low_stock,
        SUM(CASE WHEN stock_quantity > low_stock_threshold THEN 1 ELSE 0 END) as in_stock
    FROM products
")->fetch_assoc();

// Build query with prepared statements
$where_conditions = ["1=1"];
$bind_params = [];
$bind_types = '';

if (!empty($search)) {
    $where_conditions[] = "(p.name LIKE ? OR p.barcode LIKE ?)";
    $search_param = "%{$search}%";
    $bind_params[] = $search_param;
    $bind_params[] = $search_param;
    $bind_types .= 'ss';
}

if ($category_filter > 0) {
    $where_conditions[] = "p.category_id = ?";
    $bind_params[] = $category_filter;
    $bind_types .= 'i';
}

if ($supplier_filter > 0 && $hasSupplierCol) {
    $where_conditions[] = "p.supplier_id = ?";
    $bind_params[] = $supplier_filter;
    $bind_types .= 'i';
}

$supplierJoin = $hasSupplierCol ? "LEFT JOIN suppliers s ON p.supplier_id = s.id" : "";
$supplierSelect = $hasSupplierCol ? ", s.company_name as supplier_name" : "";

$query = "SELECT p.*, c.name as category_name $supplierSelect
          FROM products p 
          LEFT JOIN categories c ON p.category_id = c.id 
          $supplierJoin
          WHERE " . implode(" AND ", $where_conditions) . " 
          ORDER BY p.name ASC";

$stmt = $db->prepare($query);
if (!empty($bind_params)) {
    $stmt->bind_param($bind_types, ...$bind_params);
}
$stmt->execute();
$products = $stmt->get_result();

$page_title = 'Products - ' . SITE_NAME;
include '../includes/header.php';
include '../includes/admin-nav.php';
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-md-6">
            <h2 class="mb-0"><i class="bi bi-box-seam me-2"></i>Product Management</h2>
            <p class="text-muted">Manage your inventory products</p>
        </div>
        <div class="col-md-6 text-end">
            <a href="add-product.php" class="btn btn-primary">
                <i class="bi bi-plus-circle me-1"></i> Add Product
            </a>
            <a href="inventory.php" class="btn btn-outline-success">
                <i class="bi bi-boxes me-1"></i> Manage Stock
            </a>
        </div>
    </div>
    
    <!-- Stats -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body d-flex align-items-center">
                    <div class="rounded-circle bg-primary bg-opacity-10 p-3 me-3">
                        <i class="bi bi-box-seam text-primary fs-4"></i>
                    </div>
                    <div>
                        <h6 class="text-muted mb-0">Total Products</h6>
                        <h4 class="mb-0"><?php echo number_format($counts['total']); ?></h4>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body d-flex align-items-center">
                    <div class="rounded-circle bg-success bg-opacity-10 p-3 me-3">
                        <i class="bi bi-check-circle text-success fs-4"></i>
                    </div>
                    <div>
                        <h6 class="text-muted mb-0">In Stock</h6>
                        <h4 class="mb-0 text-success"><?php echo number_format($counts['in_stock']); ?></h4>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body d-flex align-items-center">
                    <div class="rounded-circle bg-warning bg-opacity-10 p-3 me-3">
                        <i class="bi bi-exclamation-triangle text-warning fs-4"></i>
                    </div>
                    <div>
                        <h6 class="text-muted mb-0">Low Stock</h6>
                        <h4 class="mb-0 text-warning"><?php echo number_format($counts['low_stock']); ?></h4>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body d-flex align-items-center">
                    <div class="rounded-circle bg-danger bg-opacity-10 p-3 me-3">
                        <i class="bi bi-x-circle text-danger fs-4"></i>
                    </div>
                    <div>
                        <h6 class="text-muted mb-0">Out of Stock</h6>
                        <h4 class="mb-0 text-danger"><?php echo number_format($counts['out_of_stock']); ?></h4>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Search and Filter -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Search</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control" name="search" placeholder="Name or barcode..." value="<?php echo h($search); ?>">
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Category</label>
                    <select class="form-select" name="category">
                        <option value="">All Categories</option>
                        <?php while ($cat = $categories->fetch_assoc()): ?>
                            <option value="<?php echo $cat['id']; ?>" <?php echo $category_filter == $cat['id'] ? 'selected' : ''; ?>>
                                <?php echo h($cat['name']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <?php if (!empty($suppliers)): ?>
                <div class="col-md-3">
                    <label class="form-label">Supplier</label>
                    <select class="form-select" name="supplier_id">
                        <option value="">All Suppliers</option>
                        <?php foreach ($suppliers as $sup): ?>
                            <option value="<?php echo $sup['id']; ?>" <?php echo $supplier_filter == $sup['id'] ? 'selected' : ''; ?>>
                                <?php echo h($sup['company_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                <?php else: ?>
                <div class="col-md-5">
                <?php endif; ?>
                    <button type="submit" class="btn btn-primary me-2"><i class="bi bi-funnel me-1"></i>Filter</button>
                    <a href="products.php" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Products Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="bi bi-list-ul me-2"></i>Products (<?php echo $products->num_rows; ?>)</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Barcode</th>
                            <th>Product Name</th>
                            <th>Category</th>
                            <?php if ($hasSupplierCol): ?><th>Supplier</th><?php endif; ?>
                            <th class="text-end">Price</th>
                            <th class="text-center">Stock</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($products->num_rows > 0): ?>
                            <?php while ($product = $products->fetch_assoc()): 
                                $status = getStockStatus($product['stock_quantity'], $product['low_stock_threshold']);
                            ?>
                                <tr>
                                    <td><code><?php echo h($product['barcode']); ?></code></td>
                                    <td><strong><?php echo h($product['name']); ?></strong></td>
                                    <td><?php echo h($product['category_name'] ?? 'Uncategorized'); ?></td>
                                    <?php if ($hasSupplierCol): ?>
                                    <td><?php echo h($product['supplier_name'] ?? '—'); ?></td>
                                    <?php endif; ?>
                                    <td class="text-end"><?php echo formatCurrency($product['price']); ?></td>
                                    <td class="text-center">
                                        <strong><?php echo number_format($product['stock_quantity']); ?></strong>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge <?php echo $status['class']; ?>"><?php echo $status['text']; ?></span>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm">
                                            <a href="restock-product.php?id=<?php echo $product['id']; ?>" class="btn btn-outline-success" title="Restock">
                                                <i class="bi bi-plus-lg"></i>
                                            </a>
                                            <a href="edit-product.php?id=<?php echo $product['id']; ?>" class="btn btn-outline-primary" title="Edit">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <a href="delete-product.php?id=<?php echo $product['id']; ?>" class="btn btn-outline-danger" title="Delete" onclick="return confirm('Are you sure you want to delete this product? This action cannot be undone.')">
                                                <i class="bi bi-trash"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-5">
                                    <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
                                    <strong>No products found</strong><br>
                                    <small>Try adjusting your search or <a href="add-product.php">add a new product</a></small>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
