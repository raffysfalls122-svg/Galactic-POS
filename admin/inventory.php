<?php
/**
 * Galactic POS System - Inventory Management
 * Stock management and inventory tracking
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();

$product_filter = $_GET['product_id'] ?? '';

// Get all products for dropdown
$products = $db->query("SELECT id, name, barcode, stock_quantity FROM products ORDER BY name");

// Handle stock adjustment
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $product_id = intval($_POST['product_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $quantity = intval($_POST['quantity'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');
    $user_id = $_SESSION['user_id'];
    
    // Validate input
    $errors = [];
    
    if ($product_id <= 0) {
        $errors[] = 'Please select a valid product.';
    }
    
    if (!in_array($action, ['stock_in', 'stock_out'])) {
        $errors[] = 'Invalid action selected.';
    }
    
    if ($quantity <= 0) {
        $errors[] = 'Quantity must be greater than zero.';
    }
    
    // For stock out, verify sufficient stock
    if ($action === 'stock_out' && $product_id > 0) {
        $stmt = $db->prepare("SELECT stock_quantity, name FROM products WHERE id = ?");
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $product = $stmt->get_result()->fetch_assoc();
        
        if ($product && $product['stock_quantity'] < $quantity) {
            $errors[] = "Insufficient stock for {$product['name']}. Current stock: {$product['stock_quantity']}";
        }
    }
    
    if (empty($errors)) {
        $db->begin_transaction();
        
        try {
            // Update stock
            if ($action === 'stock_in') {
                $stmt = $db->prepare("UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?");
            } else {
                $stmt = $db->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= ?");
            }
            
            if ($action === 'stock_in') {
                $stmt->bind_param("ii", $quantity, $product_id);
            } else {
                $stmt->bind_param("iii", $quantity, $product_id, $quantity);
            }
            
            if (!$stmt->execute() || ($action === 'stock_out' && $stmt->affected_rows === 0)) {
                throw new Exception("Failed to update stock. Please check available quantity.");
            }
            
            // Log inventory change
            $stmt = $db->prepare("INSERT INTO inventory_logs (product_id, user_id, action, quantity, notes) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("iisis", $product_id, $user_id, $action, $quantity, $notes);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to log inventory change.");
            }
            
            $db->commit();
            $_SESSION['success_message'] = 'Inventory updated successfully!';
            
        } catch (Exception $e) {
            $db->rollback();
            $_SESSION['error_message'] = $e->getMessage();
        }
        
        header("Location: inventory.php" . ($product_filter ? "?product_id=$product_filter" : ""));
        exit();
    } else {
        $_SESSION['error_message'] = implode('<br>', $errors);
    }
}

// Get inventory logs
$query = "SELECT il.*, p.name as product_name, p.barcode, u.full_name as user_name 
          FROM inventory_logs il 
          JOIN products p ON il.product_id = p.id 
          JOIN users u ON il.user_id = u.id 
          WHERE 1=1";

if (!empty($product_filter)) {
    $query .= " AND il.product_id = " . intval($product_filter);
}

$query .= " ORDER BY il.created_at DESC LIMIT 100";
$logs = $db->query($query);

include '../includes/header.php';
include '../includes/admin-nav.php';
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-md-6">
            <h2 class="mb-0">Inventory Management</h2>
        </div>
        <div class="col-md-6 text-end">
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#adjustStockModal">
                <i class="bi bi-plus-circle"></i> Adjust Stock
            </button>
        </div>
    </div>
    
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <!-- Filter -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-8">
                    <select class="form-select" name="product_id">
                        <option value="">All Products</option>
                        <?php while ($prod = $products->fetch_assoc()): ?>
                            <option value="<?php echo $prod['id']; ?>" <?php echo $product_filter == $prod['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($prod['name'] . ' (' . $prod['barcode'] . ')'); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-primary me-2">Filter</button>
                    <a href="inventory.php" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Inventory Logs -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white">
            <h5 class="mb-0">Inventory Logs</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Product</th>
                            <th>Action</th>
                            <th>Quantity</th>
                            <th>User</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($logs->num_rows > 0): ?>
                            <?php while ($log = $logs->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo date('M d, Y h:i A', strtotime($log['created_at'])); ?></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($log['product_name']); ?></strong><br>
                                        <small class="text-muted"><?php echo htmlspecialchars($log['barcode']); ?></small>
                                    </td>
                                    <td>
                                        <?php if ($log['action'] === 'stock_in'): ?>
                                            <span class="badge bg-success">Stock In</span>
                                        <?php elseif ($log['action'] === 'stock_out'): ?>
                                            <span class="badge bg-warning">Stock Out</span>
                                        <?php else: ?>
                                            <span class="badge bg-info">Sale</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?php echo $log['quantity']; ?></strong></td>
                                    <td><?php echo htmlspecialchars($log['user_name']); ?></td>
                                    <td><?php echo htmlspecialchars($log['notes']); ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted">No inventory logs found</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Adjust Stock Modal -->
<div class="modal fade" id="adjustStockModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Adjust Stock</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Product <span class="text-danger">*</span></label>
                        <select class="form-select" name="product_id" required>
                            <option value="">Select Product</option>
                            <?php 
                            $products->data_seek(0);
                            while ($prod = $products->fetch_assoc()): 
                            ?>
                                <option value="<?php echo $prod['id']; ?>">
                                    <?php echo htmlspecialchars($prod['name'] . ' (' . $prod['barcode'] . ')'); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Action <span class="text-danger">*</span></label>
                        <select class="form-select" name="action" required>
                            <option value="stock_in">Stock In</option>
                            <option value="stock_out">Stock Out</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Quantity <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" name="quantity" min="1" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" name="notes" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
