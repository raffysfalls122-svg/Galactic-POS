<?php
/**
 * Galactic POS System - Supplier Management
 * List and manage suppliers/vendors
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();
$user = $auth->getCurrentUser();

// Check if suppliers table exists
$tableCheck = $db->query("SHOW TABLES LIKE 'suppliers'");
$tableExists = $tableCheck && $tableCheck->num_rows > 0;

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

// Search
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status = isset($_GET['status']) ? $_GET['status'] : '';

// Build query
$where = "1=1";
$params = [];
$types = "";

if ($search) {
    $where .= " AND (company_name LIKE ? OR contact_person LIKE ? OR phone LIKE ? OR email LIKE ? OR supplier_code LIKE ?)";
    $searchTerm = "%$search%";
    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm]);
    $types .= "sssss";
}

if ($status) {
    $where .= " AND status = ?";
    $params[] = $status;
    $types .= "s";
}

$suppliers = [];
$total_suppliers = 0;
$total_pages = 1;

if ($tableExists) {
    // Get total count
    $countQuery = "SELECT COUNT(*) as count FROM suppliers WHERE $where";
    if ($params) {
        $stmt = $db->prepare($countQuery);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $total_suppliers = $stmt->get_result()->fetch_assoc()['count'];
    } else {
        $total_suppliers = $db->query($countQuery)->fetch_assoc()['count'];
    }
    
    $total_pages = ceil($total_suppliers / $limit);
    
    // Get suppliers
    $query = "SELECT * FROM suppliers WHERE $where ORDER BY created_at DESC LIMIT $limit OFFSET $offset";
    if ($params) {
        $stmt = $db->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $db->query($query);
    }
    
    while ($row = $result->fetch_assoc()) {
        $suppliers[] = $row;
    }
}

$page_title = 'Supplier Management - ' . SITE_NAME;
include '../includes/header.php';
include '../includes/admin-nav.php';
?>

<div class="container-fluid py-4">
    <?php if (!$tableExists): ?>
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <strong>Setup Required:</strong> The suppliers table doesn't exist yet. 
            Please run the <code>scripts/add-suppliers-table.sql</code> script in phpMyAdmin.
        </div>
    <?php endif; ?>
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="mb-0"><i class="bi bi-building me-2"></i>Supplier Management</h2>
            <p class="text-muted mb-0">Manage your vendors and suppliers</p>
        </div>
        <div>
            <a href="purchase-orders.php" class="btn btn-outline-primary me-2">
                <i class="bi bi-cart me-1"></i> Purchase Orders
            </a>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addSupplierModal">
                <i class="bi bi-plus-circle me-1"></i> Add Supplier
            </button>
        </div>
    </div>
    
    <!-- Stats Cards -->
    <?php if ($tableExists): 
        $statsQuery = $db->query("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
                SUM(total_orders) as total_orders,
                SUM(total_amount) as total_amount
            FROM suppliers
        ");
        $stats = $statsQuery->fetch_assoc();
    ?>
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-primary text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-1 opacity-75">Total Suppliers</h6>
                            <h3 class="mb-0"><?php echo number_format($stats['total']); ?></h3>
                        </div>
                        <i class="bi bi-building fs-1 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-success text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-1 opacity-75">Active Suppliers</h6>
                            <h3 class="mb-0"><?php echo number_format($stats['active']); ?></h3>
                        </div>
                        <i class="bi bi-check-circle fs-1 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-info text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-1 opacity-75">Total Orders</h6>
                            <h3 class="mb-0"><?php echo number_format($stats['total_orders']); ?></h3>
                        </div>
                        <i class="bi bi-cart-check fs-1 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-warning text-dark">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-1 opacity-75">Total Purchases</h6>
                            <h3 class="mb-0"><?php echo formatCurrency($stats['total_amount']); ?></h3>
                        </div>
                        <i class="bi bi-currency-exchange fs-1 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Search and Filters -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-6">
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control" name="search" placeholder="Search by company, contact, phone, email, or code..." value="<?php echo h($search); ?>">
                    </div>
                </div>
                <div class="col-md-3">
                    <select class="form-select" name="status">
                        <option value="">All Status</option>
                        <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="inactive" <?php echo $status === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary me-2"><i class="bi bi-search me-1"></i> Search</button>
                    <a href="suppliers.php" class="btn btn-outline-secondary"><i class="bi bi-x-circle me-1"></i> Clear</a>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Suppliers Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th>Supplier</th>
                            <th>Contact Person</th>
                            <th>Contact Info</th>
                            <th>Payment Terms</th>
                            <th>Orders</th>
                            <th>Total Amount</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($suppliers)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-5">
                                    <i class="bi bi-building fs-1 text-muted d-block mb-2"></i>
                                    <span class="text-muted">No suppliers found</span>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($suppliers as $supplier): ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="avatar-circle bg-info text-white me-3">
                                                <?php echo strtoupper(substr($supplier['company_name'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <strong><?php echo h($supplier['company_name']); ?></strong>
                                                <br><small class="text-muted"><?php echo h($supplier['supplier_code']); ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php echo $supplier['contact_person'] ? h($supplier['contact_person']) : '<span class="text-muted">—</span>'; ?>
                                    </td>
                                    <td>
                                        <?php if ($supplier['phone']): ?>
                                            <i class="bi bi-telephone text-muted me-1"></i><?php echo h($supplier['phone']); ?><br>
                                        <?php endif; ?>
                                        <?php if ($supplier['email']): ?>
                                            <i class="bi bi-envelope text-muted me-1"></i><small><?php echo h($supplier['email']); ?></small>
                                        <?php endif; ?>
                                        <?php if (!$supplier['phone'] && !$supplier['email']): ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo $supplier['payment_terms'] ? h($supplier['payment_terms']) : '<span class="text-muted">—</span>'; ?></td>
                                    <td><?php echo number_format($supplier['total_orders']); ?></td>
                                    <td><strong><?php echo formatCurrency($supplier['total_amount']); ?></strong></td>
                                    <td>
                                        <span class="badge bg-<?php echo $supplier['status'] === 'active' ? 'success' : 'secondary'; ?>">
                                            <?php echo ucfirst($supplier['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="btn-group btn-group-sm">
                                            <button class="btn btn-outline-primary" onclick="editSupplier(<?php echo $supplier['id']; ?>)" title="Edit">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <button class="btn btn-outline-info" onclick="viewProducts(<?php echo $supplier['id']; ?>)" title="View Products">
                                                <i class="bi bi-box"></i>
                                            </button>
                                            <button class="btn btn-outline-success" onclick="createPO(<?php echo $supplier['id']; ?>)" title="Create PO">
                                                <i class="bi bi-cart-plus"></i>
                                            </button>
                                            <button class="btn btn-outline-danger" onclick="deleteSupplier(<?php echo $supplier['id']; ?>, '<?php echo h($supplier['company_name']); ?>')" title="Delete">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <?php if ($total_pages > 1): ?>
        <div class="card-footer bg-white">
            <nav>
                <ul class="pagination mb-0 justify-content-center">
                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>">Previous</a>
                    </li>
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>">Next</a>
                    </li>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Add Supplier Modal -->
<div class="modal fade" id="addSupplierModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="addSupplierForm">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="bi bi-building me-2"></i>Add New Supplier</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    <?php echo csrfField(); ?>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Company Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="company_name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Contact Person</label>
                            <input type="text" class="form-control" name="contact_person">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone Number</label>
                            <input type="tel" class="form-control" name="phone" placeholder="09XX XXX XXXX">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="email">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-8 mb-3">
                            <label class="form-label">Address</label>
                            <input type="text" class="form-control" name="address">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">City</label>
                            <input type="text" class="form-control" name="city">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Payment Terms</label>
                        <select class="form-select" name="payment_terms">
                            <option value="">Select Payment Terms</option>
                            <option value="COD">Cash on Delivery (COD)</option>
                            <option value="Net 7">Net 7 Days</option>
                            <option value="Net 15">Net 15 Days</option>
                            <option value="Net 30">Net 30 Days</option>
                            <option value="Net 60">Net 60 Days</option>
                            <option value="Advance Payment">Advance Payment</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" name="notes" rows="2" placeholder="Any special notes about this supplier..."></textarea>
                    </div>
                    
                    <hr>
                    <h6 class="text-muted mb-3"><i class="bi bi-key me-2"></i>Login Credentials (Optional)</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Username</label>
                            <input type="text" class="form-control" name="username" placeholder="Leave blank to auto-generate">
                            <small class="text-muted">Used to login to the Supplier Portal</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" class="form-control" name="password" placeholder="Min 6 characters">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Add Supplier</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Supplier Modal -->
<div class="modal fade" id="editSupplierModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="editSupplierForm">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="bi bi-pencil me-2"></i>Edit Supplier</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="editSupplierId">
                    <?php echo csrfField(); ?>
                    
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Supplier Code</label>
                            <input type="text" class="form-control" id="editSupplierCode" readonly>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Company Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="company_name" id="editCompanyName" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Contact Person</label>
                            <input type="text" class="form-control" name="contact_person" id="editContactPerson">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone Number</label>
                            <input type="tel" class="form-control" name="phone" id="editPhone">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="email" id="editEmail">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-8 mb-3">
                            <label class="form-label">Address</label>
                            <input type="text" class="form-control" name="address" id="editAddress">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">City</label>
                            <input type="text" class="form-control" name="city" id="editCity">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Payment Terms</label>
                            <select class="form-select" name="payment_terms" id="editPaymentTerms">
                                <option value="">Select Payment Terms</option>
                                <option value="COD">Cash on Delivery (COD)</option>
                                <option value="Net 7">Net 7 Days</option>
                                <option value="Net 15">Net 15 Days</option>
                                <option value="Net 30">Net 30 Days</option>
                                <option value="Net 60">Net 60 Days</option>
                                <option value="Advance Payment">Advance Payment</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select class="form-select" name="status" id="editStatus">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" name="notes" id="editNotes" rows="2"></textarea>
                    </div>
                    
                    <hr>
                    <h6 class="text-muted mb-3"><i class="bi bi-key me-2"></i>Login Credentials</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Username</label>
                            <input type="text" class="form-control" name="username" id="editUsername">
                            <small class="text-muted">Used to login to the Supplier Portal</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">New Password</label>
                            <input type="password" class="form-control" name="password" placeholder="Leave blank to keep current">
                            <small class="text-muted">Leave empty to keep existing password</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>

<style>
.avatar-circle {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
}
</style>

<script>
function editSupplier(id) {
    fetch('api/save-supplier.php?action=get&id=' + id)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                const s = data.supplier;
                document.getElementById('editSupplierId').value = s.id;
                document.getElementById('editSupplierCode').value = s.supplier_code;
                document.getElementById('editCompanyName').value = s.company_name;
                document.getElementById('editContactPerson').value = s.contact_person || '';
                document.getElementById('editPhone').value = s.phone || '';
                document.getElementById('editEmail').value = s.email || '';
                document.getElementById('editAddress').value = s.address || '';
                document.getElementById('editCity').value = s.city || '';
                document.getElementById('editPaymentTerms').value = s.payment_terms || '';
                document.getElementById('editStatus').value = s.status;
                document.getElementById('editNotes').value = s.notes || '';
                document.getElementById('editUsername').value = s.username || '';
                
                new bootstrap.Modal(document.getElementById('editSupplierModal')).show();
            } else {
                alert(data.message || 'Error loading supplier data');
            }
        })
        .catch(err => {
            console.error(err);
            alert('Error loading supplier data');
        });
}

function viewProducts(id) {
    window.location.href = 'products.php?supplier_id=' + id;
}

function createPO(id) {
    window.location.href = 'purchase-orders.php?action=new&supplier_id=' + id;
}

function deleteSupplier(id, name) {
    if (confirm('Are you sure you want to delete supplier "' + name + '"?\n\nThis will also remove supplier association from products.')) {
        const formData = new FormData();
        formData.append('action', 'delete');
        formData.append('id', id);
        formData.append('csrf_token', '<?php echo generateCSRFToken(); ?>');
        
        fetch('api/save-supplier.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert(data.message || 'Error deleting supplier');
            }
        })
        .catch(err => {
            console.error(err);
            alert('Error deleting supplier');
        });
    }
}

// Form submission handlers
document.getElementById('addSupplierForm').addEventListener('submit', function(e) {
    e.preventDefault();
    submitForm(this, 'api/save-supplier.php');
});

document.getElementById('editSupplierForm').addEventListener('submit', function(e) {
    e.preventDefault();
    submitForm(this, 'api/save-supplier.php');
});

function submitForm(form, url) {
    const formData = new FormData(form);
    
    fetch(url, {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert(data.message || 'Error saving supplier');
        }
    })
    .catch(err => {
        console.error(err);
        alert('Error saving supplier');
    });
}
</script>
