<?php
/**
 * Galactic POS System - Returns & Refunds Management
 * Handle product returns and refunds
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();
$user = $auth->getCurrentUser();

// Check if returns table exists
$tableCheck = $db->query("SHOW TABLES LIKE 'returns'");
$tableExists = $tableCheck && $tableCheck->num_rows > 0;

// Handle return processing
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tableExists) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token';
    } else {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'process_return') {
            $return_id = intval($_POST['return_id'] ?? 0);
            $new_status = $_POST['new_status'] ?? '';
            
            if (in_array($new_status, ['approved', 'rejected', 'completed'])) {
                $stmt = $db->prepare("UPDATE returns SET status = ?, processed_at = NOW() WHERE id = ?");
                $stmt->bind_param("si", $new_status, $return_id);
                
                if ($stmt->execute()) {
                    // If completed, restore stock
                    if ($new_status === 'completed') {
                        $return_data = $db->query("SELECT * FROM returns WHERE id = $return_id")->fetch_assoc();
                        $items = json_decode($return_data['items_json'], true);
                        
                        foreach ($items as $item) {
                            $db->query("UPDATE products SET stock_quantity = stock_quantity + " . intval($item['quantity']) . " WHERE id = " . intval($item['id']));
                        }
                    }
                    $message = 'Return request updated successfully';
                } else {
                    $error = 'Failed to update return request';
                }
            }
        }
        
        if ($action === 'create_return') {
            $transaction_id = intval($_POST['transaction_id'] ?? 0);
            $return_type = $_POST['return_type'] ?? 'refund';
            $reason = trim($_POST['reason'] ?? '');
            $items_json = $_POST['items_json'] ?? '[]';
            $total_amount = floatval($_POST['total_amount'] ?? 0);
            
            if ($transaction_id > 0 && !empty($reason)) {
                $return_code = 'RET-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -4));
                
                // Get customer_id from transaction
                $txn = $db->query("SELECT customer_id FROM transactions WHERE id = $transaction_id")->fetch_assoc();
                $customer_id = $txn['customer_id'] ?? null;
                
                $stmt = $db->prepare("
                    INSERT INTO returns (return_code, transaction_id, customer_id, processed_by, return_type, reason, items_json, total_amount)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->bind_param("siissssd", $return_code, $transaction_id, $customer_id, $user['id'], $return_type, $reason, $items_json, $total_amount);
                
                if ($stmt->execute()) {
                    $message = 'Return request created: ' . $return_code;
                } else {
                    $error = 'Failed to create return request';
                }
            } else {
                $error = 'Please fill in all required fields';
            }
        }
    }
}

// Fetch returns
$returns = [];
$stats = ['pending' => 0, 'approved' => 0, 'completed' => 0, 'rejected' => 0];

if ($tableExists) {
    // Get stats
    $statsQuery = $db->query("SELECT status, COUNT(*) as count, SUM(total_amount) as total FROM returns GROUP BY status");
    while ($row = $statsQuery->fetch_assoc()) {
        $stats[$row['status']] = ['count' => $row['count'], 'total' => $row['total']];
    }
    
    // Get returns list
    $status_filter = $_GET['status'] ?? '';
    $where = "1=1";
    if ($status_filter) {
        $where .= " AND r.status = '" . $db->real_escape_string($status_filter) . "'";
    }
    
    $returnsQuery = $db->query("
        SELECT r.*, t.transaction_id as txn_code, u.full_name as processed_by_name, c.full_name as customer_name
        FROM returns r
        JOIN transactions t ON r.transaction_id = t.id
        JOIN users u ON r.processed_by = u.id
        LEFT JOIN customers c ON r.customer_id = c.id
        WHERE $where
        ORDER BY r.created_at DESC
        LIMIT 50
    ");
    
    while ($row = $returnsQuery->fetch_assoc()) {
        $returns[] = $row;
    }
}

$page_title = 'Returns & Refunds - ' . SITE_NAME;
include '../includes/header.php';
include '../includes/admin-nav.php';
?>

<div class="container-fluid py-4">
    <?php if (!$tableExists): ?>
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <strong>Setup Required:</strong> The returns table doesn't exist yet.
            Please run the <code>scripts/update-shopee-features.sql</code> script in phpMyAdmin.
        </div>
    <?php endif; ?>
    
    <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle me-2"></i><?php echo h($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-triangle me-2"></i><?php echo h($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="mb-0"><i class="bi bi-arrow-return-left me-2"></i>Returns & Refunds</h2>
            <p class="text-muted mb-0">Manage product returns and refund requests</p>
        </div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newReturnModal">
            <i class="bi bi-plus-lg me-1"></i> New Return Request
        </button>
    </div>
    
    <?php if ($tableExists): ?>
    <!-- Stats Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm border-start border-warning border-4">
                <div class="card-body">
                    <h6 class="text-muted">Pending</h6>
                    <h3 class="mb-0"><?php echo is_array($stats['pending']) ? $stats['pending']['count'] : 0; ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm border-start border-info border-4">
                <div class="card-body">
                    <h6 class="text-muted">Approved</h6>
                    <h3 class="mb-0"><?php echo is_array($stats['approved']) ? $stats['approved']['count'] : 0; ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm border-start border-success border-4">
                <div class="card-body">
                    <h6 class="text-muted">Completed</h6>
                    <h3 class="mb-0"><?php echo is_array($stats['completed']) ? $stats['completed']['count'] : 0; ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm border-start border-danger border-4">
                <div class="card-body">
                    <h6 class="text-muted">Rejected</h6>
                    <h3 class="mb-0"><?php echo is_array($stats['rejected']) ? $stats['rejected']['count'] : 0; ?></h3>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Filters -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body py-2">
            <div class="btn-group" role="group">
                <a href="returns.php" class="btn btn-<?php echo !$status_filter ? 'primary' : 'outline-primary'; ?> btn-sm">All</a>
                <a href="returns.php?status=pending" class="btn btn-<?php echo $status_filter === 'pending' ? 'warning' : 'outline-warning'; ?> btn-sm">Pending</a>
                <a href="returns.php?status=approved" class="btn btn-<?php echo $status_filter === 'approved' ? 'info' : 'outline-info'; ?> btn-sm">Approved</a>
                <a href="returns.php?status=completed" class="btn btn-<?php echo $status_filter === 'completed' ? 'success' : 'outline-success'; ?> btn-sm">Completed</a>
                <a href="returns.php?status=rejected" class="btn btn-<?php echo $status_filter === 'rejected' ? 'danger' : 'outline-danger'; ?> btn-sm">Rejected</a>
            </div>
        </div>
    </div>
    
    <!-- Returns Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th>Return Code</th>
                            <th>Transaction</th>
                            <th>Customer</th>
                            <th>Type</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($returns)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                                    No return requests found
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($returns as $return): ?>
                                <tr>
                                    <td><strong class="text-primary"><?php echo h($return['return_code']); ?></strong></td>
                                    <td><a href="view-transaction.php?id=<?php echo $return['transaction_id']; ?>"><?php echo h($return['txn_code']); ?></a></td>
                                    <td><?php echo h($return['customer_name'] ?: 'Walk-in'); ?></td>
                                    <td>
                                        <?php
                                        $type_badges = [
                                            'refund' => 'bg-danger',
                                            'exchange' => 'bg-info',
                                            'store_credit' => 'bg-secondary'
                                        ];
                                        ?>
                                        <span class="badge <?php echo $type_badges[$return['return_type']] ?? 'bg-secondary'; ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $return['return_type'])); ?>
                                        </span>
                                    </td>
                                    <td><strong><?php echo formatCurrency($return['total_amount']); ?></strong></td>
                                    <td>
                                        <?php
                                        $status_badges = [
                                            'pending' => 'bg-warning text-dark',
                                            'approved' => 'bg-info',
                                            'completed' => 'bg-success',
                                            'rejected' => 'bg-danger'
                                        ];
                                        ?>
                                        <span class="badge <?php echo $status_badges[$return['status']] ?? 'bg-secondary'; ?>">
                                            <?php echo ucfirst($return['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo formatDateTime($return['created_at']); ?></td>
                                    <td>
                                        <div class="btn-group btn-group-sm">
                                            <button class="btn btn-outline-primary" onclick="viewReturn(<?php echo $return['id']; ?>)" title="View Details">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <?php if ($return['status'] === 'pending'): ?>
                                                <button class="btn btn-outline-success" onclick="processReturn(<?php echo $return['id']; ?>, 'approved')" title="Approve">
                                                    <i class="bi bi-check-lg"></i>
                                                </button>
                                                <button class="btn btn-outline-danger" onclick="processReturn(<?php echo $return['id']; ?>, 'rejected')" title="Reject">
                                                    <i class="bi bi-x-lg"></i>
                                                </button>
                                            <?php elseif ($return['status'] === 'approved'): ?>
                                                <button class="btn btn-outline-success" onclick="processReturn(<?php echo $return['id']; ?>, 'completed')" title="Complete">
                                                    <i class="bi bi-check-circle"></i>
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
    </div>
    <?php endif; ?>
</div>

<!-- New Return Modal -->
<div class="modal fade" id="newReturnModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="bi bi-arrow-return-left me-2"></i>New Return Request</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="create_return">
                    <input type="hidden" name="items_json" id="returnItemsJson" value="[]">
                    <input type="hidden" name="total_amount" id="returnTotalAmount" value="0">
                    <?php echo csrfField(); ?>
                    
                    <div class="mb-3">
                        <label class="form-label">Transaction ID <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="searchTransactionInput" placeholder="Enter transaction ID or code...">
                        <input type="hidden" name="transaction_id" id="selectedTransactionId">
                        <div id="transactionDetails" class="mt-2" style="display: none;"></div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Return Type <span class="text-danger">*</span></label>
                            <select class="form-select" name="return_type" required>
                                <option value="refund">Cash Refund</option>
                                <option value="exchange">Product Exchange</option>
                                <option value="store_credit">Store Credit</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Reason for Return <span class="text-danger">*</span></label>
                        <textarea class="form-control" name="reason" rows="3" required placeholder="Describe the reason for this return..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Create Return</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Process Return Form (hidden) -->
<form id="processReturnForm" method="POST" style="display: none;">
    <input type="hidden" name="action" value="process_return">
    <input type="hidden" name="return_id" id="processReturnId">
    <input type="hidden" name="new_status" id="processReturnStatus">
    <?php echo csrfField(); ?>
</form>

<!-- View Return Details Modal -->
<div class="modal fade" id="viewReturnModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="bi bi-receipt me-2"></i>Return Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="returnDetailsContent">
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer" id="returnDetailsFooter"></div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>

<script>
function processReturn(id, status) {
    const statusText = status === 'approved' ? 'approve' : (status === 'rejected' ? 'reject' : 'complete');
    if (confirm(`Are you sure you want to ${statusText} this return request?`)) {
        document.getElementById('processReturnId').value = id;
        document.getElementById('processReturnStatus').value = status;
        document.getElementById('processReturnForm').submit();
    }
}

function viewReturn(id) {
    const modal = new bootstrap.Modal(document.getElementById('viewReturnModal'));
    modal.show();
    
    fetch('<?php echo BASE_URL; ?>/admin/api/get-return.php?id=' + id)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                const r = data.return;
                const items = JSON.parse(r.items_json || '[]');
                
                const statusBadge = {
                    'pending': '<span class="badge bg-warning text-dark">Pending</span>',
                    'approved': '<span class="badge bg-info">Approved</span>',
                    'completed': '<span class="badge bg-success">Completed</span>',
                    'rejected': '<span class="badge bg-danger">Rejected</span>'
                };
                
                const typeBadge = {
                    'refund': '<span class="badge bg-danger">Cash Refund</span>',
                    'exchange': '<span class="badge bg-info">Exchange</span>',
                    'store_credit': '<span class="badge bg-secondary">Store Credit</span>'
                };
                
                let itemsHtml = '';
                items.forEach(item => {
                    itemsHtml += `<tr>
                        <td>${item.product_name || item.name || 'Unknown'}</td>
                        <td class="text-center">${item.quantity}</td>
                        <td class="text-end">₱${parseFloat(item.unit_price || item.price || 0).toLocaleString('en-PH', {minimumFractionDigits: 2})}</td>
                        <td class="text-end">₱${(parseFloat(item.quantity) * parseFloat(item.unit_price || item.price || 0)).toLocaleString('en-PH', {minimumFractionDigits: 2})}</td>
                    </tr>`;
                });
                
                document.getElementById('returnDetailsContent').innerHTML = `
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <h6 class="text-muted">Return Information</h6>
                            <table class="table table-sm table-borderless">
                                <tr><td class="text-muted">Return Code:</td><td><strong>${r.return_code}</strong></td></tr>
                                <tr><td class="text-muted">Transaction:</td><td><a href="view-transaction.php?id=${r.transaction_id}">${r.txn_code}</a></td></tr>
                                <tr><td class="text-muted">Customer:</td><td>${r.customer_name || 'Walk-in'}</td></tr>
                                <tr><td class="text-muted">Status:</td><td>${statusBadge[r.status] || r.status}</td></tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <h6 class="text-muted">Details</h6>
                            <table class="table table-sm table-borderless">
                                <tr><td class="text-muted">Type:</td><td>${typeBadge[r.return_type] || r.return_type}</td></tr>
                                <tr><td class="text-muted">Amount:</td><td><strong class="text-success">₱${parseFloat(r.total_amount).toLocaleString('en-PH', {minimumFractionDigits: 2})}</strong></td></tr>
                                <tr><td class="text-muted">Created:</td><td>${r.created_at}</td></tr>
                                <tr><td class="text-muted">Processed By:</td><td>${r.processed_by_name}</td></tr>
                            </table>
                        </div>
                    </div>
                    <h6 class="text-muted">Reason for Return</h6>
                    <p class="mb-4">${r.reason}</p>
                    <h6 class="text-muted">Items</h6>
                    <table class="table table-sm">
                        <thead class="bg-light">
                            <tr><th>Product</th><th class="text-center">Qty</th><th class="text-end">Price</th><th class="text-end">Subtotal</th></tr>
                        </thead>
                        <tbody>${itemsHtml}</tbody>
                        <tfoot>
                            <tr class="table-light"><th colspan="3" class="text-end">Total:</th><th class="text-end">₱${parseFloat(r.total_amount).toLocaleString('en-PH', {minimumFractionDigits: 2})}</th></tr>
                        </tfoot>
                    </table>
                `;
                
                // Footer actions
                let footerHtml = '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>';
                if (r.status === 'pending') {
                    footerHtml = `
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-danger" onclick="processReturn(${r.id}, 'rejected')">Reject</button>
                        <button type="button" class="btn btn-success" onclick="processReturn(${r.id}, 'approved')">Approve</button>
                    `;
                } else if (r.status === 'approved') {
                    footerHtml = `
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-success" onclick="processReturn(${r.id}, 'completed')">Complete & Restore Stock</button>
                    `;
                }
                document.getElementById('returnDetailsFooter').innerHTML = footerHtml;
            } else {
                document.getElementById('returnDetailsContent').innerHTML = `
                    <div class="alert alert-danger">
                        <i class="bi bi-exclamation-triangle me-2"></i>${data.message || 'Error loading return details'}
                    </div>
                `;
                document.getElementById('returnDetailsFooter').innerHTML = '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>';
            }
        })
        .catch(err => {
            console.error(err);
            document.getElementById('returnDetailsContent').innerHTML = `
                <div class="alert alert-danger">
                    <i class="bi bi-exclamation-triangle me-2"></i>Error loading return details
                </div>
            `;
        });
}

// Search transaction for return
document.getElementById('searchTransactionInput').addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
        e.preventDefault();
        const txnCode = this.value.trim();
        if (!txnCode) return;
        
        fetch('<?php echo BASE_URL; ?>/admin/api/search-transaction.php?q=' + encodeURIComponent(txnCode))
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('selectedTransactionId').value = data.transaction.id;
                    document.getElementById('returnItemsJson').value = JSON.stringify(data.items);
                    document.getElementById('returnTotalAmount').value = data.transaction.total_amount;
                    
                    let html = `<div class="card">
                        <div class="card-body">
                            <strong>Transaction: ${data.transaction.transaction_id}</strong>
                            <br><small>Date: ${data.transaction.transaction_date}</small>
                            <br><small>Total: ₱${parseFloat(data.transaction.total_amount).toLocaleString('en-PH', {minimumFractionDigits: 2})}</small>
                            <hr>
                            <strong>Items:</strong>
                            <ul class="mb-0">
                    `;
                    data.items.forEach(item => {
                        html += `<li>${item.product_name} x ${item.quantity} @ ₱${item.unit_price}</li>`;
                    });
                    html += '</ul></div></div>';
                    
                    document.getElementById('transactionDetails').innerHTML = html;
                    document.getElementById('transactionDetails').style.display = 'block';
                } else {
                    alert(data.message || 'Transaction not found');
                }
            })
            .catch(err => {
                console.error(err);
                alert('Error searching transaction');
            });
    }
});
</script>
