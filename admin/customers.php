<?php
/**
 * Galactic POS System - Customer Management
 * List and manage customers (Shopee-style)
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';

$auth = new Auth();
$auth->requireLogin();

$db = Database::getInstance()->getConnection();
$user = $auth->getCurrentUser();

// Check if customers table exists
$tableCheck = $db->query("SHOW TABLES LIKE 'customers'");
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
    $where .= " AND (full_name LIKE ? OR phone LIKE ? OR email LIKE ? OR customer_code LIKE ?)";
    $searchTerm = "%$search%";
    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
    $types .= "ssss";
}

if ($status) {
    $where .= " AND status = ?";
    $params[] = $status;
    $types .= "s";
}

$customers = [];
$total_customers = 0;
$total_pages = 1;

if ($tableExists) {
    // Get total count
    $countQuery = "SELECT COUNT(*) as count FROM customers WHERE $where";
    if ($params) {
        $stmt = $db->prepare($countQuery);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $total_customers = $stmt->get_result()->fetch_assoc()['count'];
    } else {
        $total_customers = $db->query($countQuery)->fetch_assoc()['count'];
    }
    
    $total_pages = ceil($total_customers / $limit);
    
    // Get customers
    $query = "SELECT * FROM customers WHERE $where ORDER BY created_at DESC LIMIT $limit OFFSET $offset";
    if ($params) {
        $stmt = $db->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $db->query($query);
    }
    
    while ($row = $result->fetch_assoc()) {
        $customers[] = $row;
    }
}

$page_title = 'Customer Management - ' . SITE_NAME;
include '../includes/header.php';
if ($auth->isAdmin()) {
    include '../includes/admin-nav.php';
} else {
    include '../includes/cashier-nav.php';
}
?>

<div class="container-fluid py-4">
    <?php if (!$tableExists): ?>
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <strong>Setup Required:</strong> The customers table doesn't exist yet. 
            Please run the <code>scripts/update-shopee-features.sql</code> script in phpMyAdmin.
        </div>
    <?php endif; ?>
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="mb-0"><i class="bi bi-people me-2"></i>Customer Management</h2>
            <p class="text-muted mb-0">Manage your customer database</p>
        </div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCustomerModal">
            <i class="bi bi-person-plus me-1"></i> Add Customer
        </button>
    </div>
    
    <!-- Stats Cards -->
    <?php if ($tableExists): 
        $statsQuery = $db->query("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
                SUM(loyalty_points) as total_points,
                SUM(total_spent) as total_revenue
            FROM customers
        ");
        $stats = $statsQuery->fetch_assoc();
    ?>
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-primary text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-1 opacity-75">Total Customers</h6>
                            <h3 class="mb-0"><?php echo number_format($stats['total']); ?></h3>
                        </div>
                        <i class="bi bi-people fs-1 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-success text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-1 opacity-75">Active Members</h6>
                            <h3 class="mb-0"><?php echo number_format($stats['active']); ?></h3>
                        </div>
                        <i class="bi bi-person-check fs-1 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-warning text-dark">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-1 opacity-75">Total Points</h6>
                            <h3 class="mb-0"><?php echo number_format($stats['total_points']); ?></h3>
                        </div>
                        <i class="bi bi-star fs-1 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-info text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-1 opacity-75">Total Revenue</h6>
                            <h3 class="mb-0"><?php echo formatCurrency($stats['total_revenue']); ?></h3>
                        </div>
                        <i class="bi bi-graph-up fs-1 opacity-50"></i>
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
                        <input type="text" class="form-control" name="search" placeholder="Search by name, phone, email, or customer code..." value="<?php echo h($search); ?>">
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
                    <a href="customers.php" class="btn btn-outline-secondary"><i class="bi bi-x-circle me-1"></i> Clear</a>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Customers Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th>Customer</th>
                            <th>Contact</th>
                            <th>Points</th>
                            <th>Orders</th>
                            <th>Total Spent</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($customers)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-5">
                                    <i class="bi bi-people fs-1 text-muted d-block mb-2"></i>
                                    <span class="text-muted">No customers found</span>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($customers as $customer): ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="avatar-circle bg-primary text-white me-3">
                                                <?php echo strtoupper(substr($customer['full_name'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <strong><?php echo h($customer['full_name']); ?></strong>
                                                <br><small class="text-muted"><?php echo h($customer['customer_code']); ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($customer['phone']): ?>
                                            <i class="bi bi-telephone text-muted me-1"></i><?php echo h($customer['phone']); ?><br>
                                        <?php endif; ?>
                                        <?php if ($customer['email']): ?>
                                            <i class="bi bi-envelope text-muted me-1"></i><small><?php echo h($customer['email']); ?></small>
                                        <?php endif; ?>
                                        <?php if (!$customer['phone'] && !$customer['email']): ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-warning text-dark">
                                            <i class="bi bi-star-fill me-1"></i><?php echo number_format($customer['loyalty_points']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo number_format($customer['total_orders']); ?></td>
                                    <td><strong><?php echo formatCurrency($customer['total_spent']); ?></strong></td>
                                    <td>
                                        <span class="badge bg-<?php echo $customer['status'] === 'active' ? 'success' : 'secondary'; ?>">
                                            <?php echo ucfirst($customer['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="btn-group btn-group-sm">
                                            <button class="btn btn-outline-primary" onclick="editCustomer(<?php echo $customer['id']; ?>)" title="Edit">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <button class="btn btn-outline-info" onclick="viewHistory(<?php echo $customer['id']; ?>)" title="View History">
                                                <i class="bi bi-clock-history"></i>
                                            </button>
                                            <?php if ($customer['customer_code'] !== 'CUST001'): ?>
                                            <button class="btn btn-outline-danger" onclick="deleteCustomer(<?php echo $customer['id']; ?>, '<?php echo h($customer['full_name']); ?>')" title="Delete">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                            <?php endif; ?>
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

<!-- Add Customer Modal -->
<div class="modal fade" id="addCustomerModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="addCustomerForm" method="POST" action="api/save-customer.php">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="bi bi-person-plus me-2"></i>Add New Customer</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    <?php echo csrfField(); ?>
                    
                    <div class="mb-3">
                        <label class="form-label">Full Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="full_name" required>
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
                    <div class="mb-3">
                        <label class="form-label">Address</label>
                        <textarea class="form-control" name="address" rows="2"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" name="notes" rows="2" placeholder="Any special notes about this customer..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Add Customer</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Customer Modal -->
<div class="modal fade" id="editCustomerModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="editCustomerForm" method="POST" action="api/save-customer.php">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="bi bi-pencil me-2"></i>Edit Customer</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="editCustomerId">
                    <?php echo csrfField(); ?>
                    
                    <div class="mb-3">
                        <label class="form-label">Customer Code</label>
                        <input type="text" class="form-control" id="editCustomerCode" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Full Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="full_name" id="editFullName" required>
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
                    <div class="mb-3">
                        <label class="form-label">Address</label>
                        <textarea class="form-control" name="address" id="editAddress" rows="2"></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Loyalty Points</label>
                            <input type="number" class="form-control" name="loyalty_points" id="editPoints" min="0">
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
function editCustomer(id) {
    fetch('api/get-customer.php?id=' + id)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                const c = data.customer;
                document.getElementById('editCustomerId').value = c.id;
                document.getElementById('editCustomerCode').value = c.customer_code;
                document.getElementById('editFullName').value = c.full_name;
                document.getElementById('editPhone').value = c.phone || '';
                document.getElementById('editEmail').value = c.email || '';
                document.getElementById('editAddress').value = c.address || '';
                document.getElementById('editPoints').value = c.loyalty_points;
                document.getElementById('editStatus').value = c.status;
                document.getElementById('editNotes').value = c.notes || '';
                
                new bootstrap.Modal(document.getElementById('editCustomerModal')).show();
            } else {
                alert(data.message || 'Error loading customer data');
            }
        })
        .catch(err => {
            console.error(err);
            alert('Error loading customer data');
        });
}

function viewHistory(id) {
    window.location.href = 'customer-history.php?id=' + id;
}

function deleteCustomer(id, name) {
    if (confirm('Are you sure you want to delete customer "' + name + '"?')) {
        fetch('api/save-customer.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=delete&id=' + id + '&csrf_token=<?php echo generateCSRFToken(); ?>'
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert(data.message || 'Error deleting customer');
            }
        })
        .catch(err => {
            console.error(err);
            alert('Error deleting customer');
        });
    }
}

// Form submission handlers
document.getElementById('addCustomerForm').addEventListener('submit', function(e) {
    e.preventDefault();
    submitForm(this);
});

document.getElementById('editCustomerForm').addEventListener('submit', function(e) {
    e.preventDefault();
    submitForm(this);
});

function submitForm(form) {
    const formData = new FormData(form);
    
    fetch(form.action, {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert(data.message || 'Error saving customer');
        }
    })
    .catch(err => {
        console.error(err);
        alert('Error saving customer');
    });
}
</script>
