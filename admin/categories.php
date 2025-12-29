<?php
/**
 * Galactic POS System - Category Management
 * Admin interface for managing product categories
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';
require_once '../includes/functions.php';

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();

// Handle add/edit category
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $category_id = (int)($_POST['category_id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    
    if (!empty($name)) {
        // Check for duplicate name
        $stmt = $db->prepare("SELECT id FROM categories WHERE name = ? AND id != ?");
        $stmt->bind_param("si", $name, $category_id);
        $stmt->execute();
        
        if ($stmt->get_result()->num_rows > 0) {
            $_SESSION['error_message'] = 'A category with this name already exists.';
        } else {
            if ($category_id > 0) {
                // Update
                $stmt = $db->prepare("UPDATE categories SET name = ?, description = ? WHERE id = ?");
                $stmt->bind_param("ssi", $name, $description, $category_id);
                $_SESSION['success_message'] = 'Category updated successfully!';
            } else {
                // Insert
                $stmt = $db->prepare("INSERT INTO categories (name, description) VALUES (?, ?)");
                $stmt->bind_param("ss", $name, $description);
                $_SESSION['success_message'] = 'Category added successfully!';
            }
            $stmt->execute();
        }
    } else {
        $_SESSION['error_message'] = 'Category name is required.';
    }
    
    header("Location: categories.php");
    exit();
}

// Handle delete
if (isset($_GET['delete'])) {
    $category_id = (int)$_GET['delete'];
    
    // Check if category has products
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM products WHERE category_id = ?");
    $stmt->bind_param("i", $category_id);
    $stmt->execute();
    $product_count = $stmt->get_result()->fetch_assoc()['count'];
    
    if ($product_count > 0) {
        $_SESSION['error_message'] = "Cannot delete category. It has {$product_count} product(s) assigned.";
    } else {
        $stmt = $db->prepare("DELETE FROM categories WHERE id = ?");
        $stmt->bind_param("i", $category_id);
        $stmt->execute();
        $_SESSION['success_message'] = 'Category deleted successfully!';
    }
    
    header("Location: categories.php");
    exit();
}

// Get all categories with product count
$categories = $db->query("
    SELECT c.*, COUNT(p.id) as product_count 
    FROM categories c 
    LEFT JOIN products p ON c.id = p.category_id 
    GROUP BY c.id 
    ORDER BY c.name
");

$total_categories = $categories->num_rows;

$page_title = 'Categories - ' . SITE_NAME;
include '../includes/header.php';
include '../includes/admin-nav.php';
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-md-6">
            <h2 class="mb-0"><i class="bi bi-tags me-2"></i>Categories</h2>
            <p class="text-muted">Organize your products into categories</p>
        </div>
        <div class="col-md-6 text-end">
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#categoryModal" onclick="resetForm()">
                <i class="bi bi-plus-circle me-1"></i> Add Category
            </button>
        </div>
    </div>
    
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle me-2"></i><?php echo h($_SESSION['success_message']); unset($_SESSION['success_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-triangle me-2"></i><?php echo h($_SESSION['error_message']); unset($_SESSION['error_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="bi bi-list-ul me-2"></i>All Categories</h5>
            <span class="badge bg-primary"><?php echo $total_categories; ?> categories</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Category Name</th>
                            <th>Description</th>
                            <th class="text-center">Products</th>
                            <th>Created</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($categories->num_rows > 0): ?>
                            <?php while ($category = $categories->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <i class="bi bi-tag text-muted me-2"></i>
                                        <strong><?php echo h($category['name']); ?></strong>
                                    </td>
                                    <td class="text-muted">
                                        <?php echo $category['description'] ? h($category['description']) : '<em>No description</em>'; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($category['product_count'] > 0): ?>
                                            <a href="products.php?category=<?php echo $category['id']; ?>" class="badge bg-primary text-decoration-none">
                                                <?php echo $category['product_count']; ?> products
                                            </a>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">0 products</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><small><?php echo formatDate($category['created_at']); ?></small></td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm">
                                            <button class="btn btn-outline-primary" onclick="editCategory(<?php echo htmlspecialchars(json_encode($category)); ?>)" title="Edit">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <?php if ($category['product_count'] == 0): ?>
                                                <a href="?delete=<?php echo $category['id']; ?>" class="btn btn-outline-danger" 
                                                   onclick="return confirm('Delete this category?')" title="Delete">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            <?php else: ?>
                                                <button class="btn btn-outline-secondary" disabled title="Cannot delete - has products">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-5">
                                    <i class="bi bi-tags fs-1 d-block mb-2 opacity-50"></i>
                                    <strong>No categories found</strong><br>
                                    <small>Create your first category to organize products</small>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Category Modal -->
<div class="modal fade" id="categoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">Add Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="category_id" id="category_id">
                    
                    <div class="mb-3">
                        <label class="form-label">Category Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="name" id="name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" id="description" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>

<script>
function resetForm() {
    document.getElementById('modalTitle').textContent = 'Add Category';
    document.getElementById('category_id').value = '';
    document.getElementById('name').value = '';
    document.getElementById('description').value = '';
}

function editCategory(category) {
    document.getElementById('modalTitle').textContent = 'Edit Category';
    document.getElementById('category_id').value = category.id;
    document.getElementById('name').value = category.name;
    document.getElementById('description').value = category.description;
    new bootstrap.Modal(document.getElementById('categoryModal')).show();
}
</script>
