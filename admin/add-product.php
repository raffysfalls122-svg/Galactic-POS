<?php
/**
 * Galactic POS System - Add Product
 * Admin form for adding new products
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';
require_once '../includes/functions.php';

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();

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

$error = '';
$success = '';
$form_data = [
    'barcode' => '',
    'name' => '',
    'description' => '',
    'category_id' => '',
    'supplier_id' => '',
    'price' => '',
    'stock_quantity' => '',
    'low_stock_threshold' => '10'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize inputs
    $form_data['barcode'] = trim($_POST['barcode'] ?? '');
    $form_data['name'] = trim($_POST['name'] ?? '');
    $form_data['description'] = trim($_POST['description'] ?? '');
    $form_data['category_id'] = (int)($_POST['category_id'] ?? 0);
    $form_data['supplier_id'] = (int)($_POST['supplier_id'] ?? 0);
    $form_data['price'] = (float)($_POST['price'] ?? 0);
    $form_data['stock_quantity'] = (int)($_POST['stock_quantity'] ?? 0);
    $form_data['low_stock_threshold'] = (int)($_POST['low_stock_threshold'] ?? 10);
    
    // Validate
    $errors = [];
    
    if (empty($form_data['barcode'])) {
        $errors[] = 'Barcode is required';
    } elseif (strlen($form_data['barcode']) < 3) {
        $errors[] = 'Barcode must be at least 3 characters';
    }
    
    if (empty($form_data['name'])) {
        $errors[] = 'Product name is required';
    } elseif (strlen($form_data['name']) < 2) {
        $errors[] = 'Product name must be at least 2 characters';
    }
    
    if ($form_data['price'] <= 0) {
        $errors[] = 'Price must be greater than zero';
    }
    
    if ($form_data['stock_quantity'] < 0) {
        $errors[] = 'Stock quantity cannot be negative';
    }
    
    if (empty($errors)) {
        // Check if barcode exists
        $stmt = $db->prepare("SELECT id FROM products WHERE barcode = ?");
        $stmt->bind_param("s", $form_data['barcode']);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $error = 'A product with this barcode already exists.';
        } else {
            // Begin transaction
            $db->begin_transaction();
            
            try {
                // Insert product
                $category_id = $form_data['category_id'] > 0 ? $form_data['category_id'] : null;
                $supplier_id = $form_data['supplier_id'] > 0 ? $form_data['supplier_id'] : null;
                
                if ($hasSupplierCol && $supplier_id) {
                    $stmt = $db->prepare("INSERT INTO products (barcode, name, description, category_id, supplier_id, price, stock_quantity, low_stock_threshold) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("sssiidii", 
                        $form_data['barcode'], 
                        $form_data['name'], 
                        $form_data['description'], 
                        $category_id, 
                        $supplier_id,
                        $form_data['price'], 
                        $form_data['stock_quantity'], 
                        $form_data['low_stock_threshold']
                    );
                } else {
                    $stmt = $db->prepare("INSERT INTO products (barcode, name, description, category_id, price, stock_quantity, low_stock_threshold) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("sssidii", 
                        $form_data['barcode'], 
                        $form_data['name'], 
                        $form_data['description'], 
                        $category_id, 
                        $form_data['price'], 
                        $form_data['stock_quantity'], 
                        $form_data['low_stock_threshold']
                    );
                }
                $stmt->execute();
                
                $product_id = $db->insert_id;
                
                // Log initial inventory if stock > 0
                if ($form_data['stock_quantity'] > 0) {
                    $user_id = $_SESSION['user_id'];
                    $stmt = $db->prepare("INSERT INTO inventory_logs (product_id, user_id, action, quantity, notes) VALUES (?, ?, 'stock_in', ?, 'Initial stock on product creation')");
                    $stmt->bind_param("iii", $product_id, $user_id, $form_data['stock_quantity']);
                    $stmt->execute();
                }
                
                $db->commit();
                
                $_SESSION['success_message'] = "Product '{$form_data['name']}' added successfully!";
                header("Location: products.php");
                exit();
                
            } catch (Exception $e) {
                $db->rollback();
                $error = 'Failed to add product. Please try again.';
            }
        }
    } else {
        $error = implode('<br>', $errors);
    }
}

$page_title = 'Add Product - ' . SITE_NAME;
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
                    <li class="breadcrumb-item active">Add Product</li>
                </ol>
            </nav>
            <h2 class="mb-0"><i class="bi bi-plus-circle me-2"></i>Add New Product</h2>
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
                    
                    <form method="POST" id="addProductForm">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="barcode" class="form-label">Barcode <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-upc"></i></span>
                                    <input type="text" class="form-control" id="barcode" name="barcode" 
                                           value="<?php echo h($form_data['barcode']); ?>" required 
                                           placeholder="Enter or scan barcode">
                                </div>
                                <small class="text-muted">Unique identifier for the product</small>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="category_id" class="form-label">Category</label>
                                <select class="form-select" id="category_id" name="category_id">
                                    <option value="">-- Select Category --</option>
                                    <?php while ($cat = $categories->fetch_assoc()): ?>
                                        <option value="<?php echo $cat['id']; ?>" <?php echo $form_data['category_id'] == $cat['id'] ? 'selected' : ''; ?>>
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
                                        <option value="<?php echo $sup['id']; ?>" <?php echo $form_data['supplier_id'] == $sup['id'] ? 'selected' : ''; ?>>
                                            <?php echo h($sup['company_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Associate this product with a supplier</small>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <div class="mb-3">
                            <label for="name" class="form-label">Product Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="name" name="name" 
                                   value="<?php echo h($form_data['name']); ?>" required 
                                   placeholder="Enter product name">
                        </div>
                        
                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3" 
                                      placeholder="Optional product description"><?php echo h($form_data['description']); ?></textarea>
                        </div>
                        
                        <hr class="my-4">
                        
                        <h6 class="mb-3"><i class="bi bi-currency-dollar me-2"></i>Pricing & Stock</h6>
                        
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label for="price" class="form-label">Selling Price <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text">₱</span>
                                    <input type="number" class="form-control" id="price" name="price" 
                                           step="0.01" min="0.01" value="<?php echo h($form_data['price']); ?>" required 
                                           placeholder="0.00">
                                </div>
                            </div>
                            
                            <div class="col-md-4 mb-3">
                                <label for="stock_quantity" class="form-label">Initial Stock <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="stock_quantity" name="stock_quantity" 
                                       min="0" value="<?php echo h($form_data['stock_quantity']); ?>" required 
                                       placeholder="0">
                            </div>
                            
                            <div class="col-md-4 mb-3">
                                <label for="low_stock_threshold" class="form-label">Low Stock Alert</label>
                                <div class="input-group">
                                    <input type="number" class="form-control" id="low_stock_threshold" name="low_stock_threshold" 
                                           value="<?php echo h($form_data['low_stock_threshold']); ?>" min="0" placeholder="10">
                                    <span class="input-group-text"><i class="bi bi-bell"></i></span>
                                </div>
                                <small class="text-muted">Alert when stock falls below this level</small>
                            </div>
                        </div>
                        
                        <hr class="my-4">
                        
                        <div class="d-flex justify-content-between">
                            <a href="products.php" class="btn btn-outline-secondary">
                                <i class="bi bi-x-circle me-1"></i> Cancel
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-circle me-1"></i> Add Product
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <!-- Tips sidebar -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm bg-light">
                <div class="card-header bg-transparent">
                    <h6 class="mb-0"><i class="bi bi-lightbulb me-2"></i>Tips</h6>
                </div>
                <div class="card-body">
                    <ul class="list-unstyled mb-0">
                        <li class="mb-2">
                            <i class="bi bi-check-circle text-success me-2"></i>
                            Use unique barcodes for each product
                        </li>
                        <li class="mb-2">
                            <i class="bi bi-check-circle text-success me-2"></i>
                            Set appropriate low stock alerts to avoid running out
                        </li>
                        <li class="mb-2">
                            <i class="bi bi-check-circle text-success me-2"></i>
                            Categorize products for easier management
                        </li>
                        <li class="mb-0">
                            <i class="bi bi-info-circle text-info me-2"></i>
                            Initial stock will be logged in inventory history
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
