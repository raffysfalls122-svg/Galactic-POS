<?php
/**
 * Galactic POS System - Edit Product
 * Admin form for editing existing products
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';
require_once '../includes/functions.php';

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();

$product_id = (int)($_GET['id'] ?? 0);

// Get product details
$stmt = $db->prepare("SELECT * FROM products WHERE id = ?");
$stmt->bind_param("i", $product_id);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();

if (!$product) {
    $_SESSION['error_message'] = 'Product not found.';
    header("Location: products.php");
    exit();
}

// Get all categories
$categories = $db->query("SELECT * FROM categories ORDER BY name");

// Get all suppliers (if table exists)
$suppliers = [];
$suppliersCheck = $db->query("SHOW TABLES LIKE 'suppliers'");
if ($suppliersCheck && $suppliersCheck->num_rows > 0) {
    $suppliersResult = $db->query("SELECT * FROM suppliers WHERE status = 'active' ORDER BY company_name");
    while ($row = $suppliersResult->fetch_assoc()) {
        $suppliers[] = $row;
    }
}

// Check if supplier_id column exists
$supplierColCheck = $db->query("SHOW COLUMNS FROM products LIKE 'supplier_id'");
$hasSupplierCol = $supplierColCheck && $supplierColCheck->num_rows > 0;

// Get recent inventory logs for this product
$stmt = $db->prepare("
    SELECT il.*, u.full_name 
    FROM inventory_logs il 
    JOIN users u ON il.user_id = u.id 
    WHERE il.product_id = ? 
    ORDER BY il.created_at DESC 
    LIMIT 5
");
$stmt->bind_param("i", $product_id);
$stmt->execute();
$inventory_logs = $stmt->get_result();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $barcode = trim($_POST['barcode'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $category_id = (int)($_POST['category_id'] ?? 0);
    $supplier_id = (int)($_POST['supplier_id'] ?? 0);
    $price = (float)($_POST['price'] ?? 0);
    $low_stock_threshold = (int)($_POST['low_stock_threshold'] ?? 10);
    
    // Validate
    $errors = [];
    
    if (empty($barcode)) {
        $errors[] = 'Barcode is required';
    }
    
    if (empty($name)) {
        $errors[] = 'Product name is required';
    }
    
    if ($price <= 0) {
        $errors[] = 'Price must be greater than zero';
    }
    
    if (empty($errors)) {
        // Check if barcode exists for other products
        $stmt = $db->prepare("SELECT id FROM products WHERE barcode = ? AND id != ?");
        $stmt->bind_param("si", $barcode, $product_id);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $error = 'Another product with this barcode already exists.';
        } else {
            $category_id_value = $category_id > 0 ? $category_id : null;
            $supplier_id_value = $supplier_id > 0 ? $supplier_id : null;
            
            // Update product (with or without supplier)
            if ($hasSupplierCol) {
                $stmt = $db->prepare("UPDATE products SET barcode = ?, name = ?, description = ?, category_id = ?, supplier_id = ?, price = ?, low_stock_threshold = ? WHERE id = ?");
                $stmt->bind_param("sssiiidii", $barcode, $name, $description, $category_id_value, $supplier_id_value, $price, $low_stock_threshold, $product_id);
            } else {
                $stmt = $db->prepare("UPDATE products SET barcode = ?, name = ?, description = ?, category_id = ?, price = ?, low_stock_threshold = ? WHERE id = ?");
                $stmt->bind_param("sssidii", $barcode, $name, $description, $category_id_value, $price, $low_stock_threshold, $product_id);
            }
            
            if ($stmt->execute()) {
                $success = 'Product updated successfully!';
                
                // Refresh product data
                $stmt = $db->prepare("SELECT * FROM products WHERE id = ?");
                $stmt->bind_param("i", $product_id);
                $stmt->execute();
                $product = $stmt->get_result()->fetch_assoc();
            } else {
                $error = 'Failed to update product.';
            }
        }
    } else {
        $error = implode('<br>', $errors);
    }
}

$page_title = 'Edit Product - ' . h($product['name']);
include '../includes/header.php';
include '../includes/admin-nav.php';
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-md-8">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-2">
                    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                    <li class="breadcrumb-item"><a href="products.php">Products</a></li>
                    <li class="breadcrumb-item active">Edit</li>
                </ol>
            </nav>
            <h2 class="mb-0"><i class="bi bi-pencil-square me-2"></i>Edit Product</h2>
        </div>
        <div class="col-md-4 text-end">
            <a href="products.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back to Products
            </a>
        </div>
    </div>
    
    <div class="row">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-box-seam me-2"></i>Product Information</h5>
                </div>
                <div class="card-body">
                    <?php if ($error): ?>
                        <div class="alert alert-danger alert-dismissible fade show">
                            <i class="bi bi-exclamation-triangle me-2"></i><?php echo $error; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($success): ?>
                        <div class="alert alert-success alert-dismissible fade show">
                            <i class="bi bi-check-circle me-2"></i><?php echo h($success); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="barcode" class="form-label">Barcode <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-upc"></i></span>
                                    <input type="text" class="form-control" id="barcode" name="barcode" 
                                           value="<?php echo h($product['barcode']); ?>" required>
                                </div>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="category_id" class="form-label">Category</label>
                                <select class="form-select" id="category_id" name="category_id">
                                    <option value="">-- Select Category --</option>
                                    <?php while ($cat = $categories->fetch_assoc()): ?>
                                        <option value="<?php echo $cat['id']; ?>" <?php echo $product['category_id'] == $cat['id'] ? 'selected' : ''; ?>>
                                            <?php echo h($cat['name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                        </div>
                        
                        <?php if (!empty($suppliers)): ?>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="supplier_id" class="form-label">Supplier</label>
                                <select class="form-select" id="supplier_id" name="supplier_id">
                                    <option value="">-- Select Supplier --</option>
                                    <?php foreach ($suppliers as $sup): ?>
                                        <option value="<?php echo $sup['id']; ?>" <?php echo ($product['supplier_id'] ?? 0) == $sup['id'] ? 'selected' : ''; ?>>
                                            <?php echo h($sup['company_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <div class="mb-3">
                            <label for="name" class="form-label">Product Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="name" name="name" 
                                   value="<?php echo h($product['name']); ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3"><?php echo h($product['description']); ?></textarea>
                        </div>
                        
                        <hr class="my-4">
                        
                        <h6 class="mb-3"><i class="bi bi-currency-dollar me-2"></i>Pricing & Stock</h6>
                        
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label for="price" class="form-label">Selling Price <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text">₱</span>
                                    <input type="number" class="form-control" id="price" name="price" 
                                           step="0.01" min="0.01" value="<?php echo $product['price']; ?>" required>
                                </div>
                            </div>
                            
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Current Stock</label>
                                <?php $status = getStockStatus($product['stock_quantity'], $product['low_stock_threshold']); ?>
                                <div class="input-group">
                                    <input type="number" class="form-control" value="<?php echo $product['stock_quantity']; ?>" disabled>
                                    <span class="input-group-text <?php echo str_replace('bg-', 'text-', $status['class']); ?>">
                                        <i class="bi <?php echo $status['icon']; ?>"></i>
                                    </span>
                                </div>
                                <small class="text-muted">
                                    <a href="restock-product.php?id=<?php echo $product_id; ?>">Manage stock via inventory</a>
                                </small>
                            </div>
                            
                            <div class="col-md-4 mb-3">
                                <label for="low_stock_threshold" class="form-label">Low Stock Alert</label>
                                <div class="input-group">
                                    <input type="number" class="form-control" id="low_stock_threshold" name="low_stock_threshold" 
                                           value="<?php echo $product['low_stock_threshold']; ?>" min="0">
                                    <span class="input-group-text"><i class="bi bi-bell"></i></span>
                                </div>
                            </div>
                        </div>
                        
                        <hr class="my-4">
                        
                        <div class="d-flex justify-content-between">
                            <a href="products.php" class="btn btn-outline-secondary">
                                <i class="bi bi-x-circle me-1"></i> Cancel
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-circle me-1"></i> Update Product
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <div class="col-lg-4">
            <!-- Quick Actions -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white">
                    <h6 class="mb-0"><i class="bi bi-lightning me-2"></i>Quick Actions</h6>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <a href="restock-product.php?id=<?php echo $product_id; ?>" class="btn btn-outline-success">
                            <i class="bi bi-plus-circle me-1"></i> Add Stock
                        </a>
                        <a href="inventory.php" class="btn btn-outline-primary">
                            <i class="bi bi-boxes me-1"></i> Inventory Management
                        </a>
                        <a href="delete-product.php?id=<?php echo $product_id; ?>" class="btn btn-outline-danger" 
                           onclick="return confirm('Are you sure you want to delete this product? This cannot be undone.')">
                            <i class="bi bi-trash me-1"></i> Delete Product
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Recent Inventory Activity -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <h6 class="mb-0"><i class="bi bi-clock-history me-2"></i>Recent Stock Changes</h6>
                </div>
                <div class="card-body p-0">
                    <?php if ($inventory_logs->num_rows > 0): ?>
                        <ul class="list-group list-group-flush">
                            <?php while ($log = $inventory_logs->fetch_assoc()): ?>
                                <li class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <span class="badge <?php echo $log['action'] === 'stock_in' ? 'bg-success' : 'bg-warning'; ?> me-1">
                                                <?php echo $log['action'] === 'stock_in' ? '+' : '-'; ?><?php echo $log['quantity']; ?>
                                            </span>
                                            <small><?php echo ucfirst(str_replace('_', ' ', $log['action'])); ?></small>
                                        </div>
                                        <small class="text-muted"><?php echo date('M d', strtotime($log['created_at'])); ?></small>
                                    </div>
                                    <?php if ($log['notes']): ?>
                                        <small class="text-muted d-block"><?php echo h($log['notes']); ?></small>
                                    <?php endif; ?>
                                </li>
                            <?php endwhile; ?>
                        </ul>
                    <?php else: ?>
                        <div class="p-3 text-center text-muted">
                            <small>No recent stock changes</small>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
