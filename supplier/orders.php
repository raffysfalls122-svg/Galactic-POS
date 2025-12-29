<?php
/**
 * Supplier Purchase Orders
 * View purchase orders made to the supplier
 */

session_start();
require_once '../config.php';
require_once '../db.php';

// Check if supplier is logged in
if (!isset($_SESSION['supplier_id'])) {
    header('Location: ../index.php');
    exit;
}

$supplierId = $_SESSION['supplier_id'];
$supplierCode = $_SESSION['supplier_code'];
$supplierName = $_SESSION['supplier_name'];

// Check if purchase_orders table exists
$tableCheck = $db->query("SHOW TABLES LIKE 'purchase_orders'");
$hasOrdersTable = $tableCheck && $tableCheck->num_rows > 0;

$orders = [];
$stats = [
    'total_orders' => 0,
    'pending_orders' => 0,
    'completed_orders' => 0,
    'total_value' => 0
];

if ($hasOrdersTable) {
    // Get orders for this supplier
    $ordersResult = $db->query("
        SELECT po.*, 
               COUNT(poi.id) as item_count,
               SUM(poi.quantity * poi.unit_price) as total_value
        FROM purchase_orders po
        LEFT JOIN purchase_order_items poi ON po.id = poi.purchase_order_id
        WHERE po.supplier_id = $supplierId
        GROUP BY po.id
        ORDER BY po.created_at DESC
    ");
    
    if ($ordersResult) {
        while ($row = $ordersResult->fetch_assoc()) {
            $orders[] = $row;
        }
    }
    
    // Get stats
    $statsResult = $db->query("
        SELECT 
            COUNT(*) as total_orders,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_orders,
            SUM(CASE WHEN status = 'completed' OR status = 'received' THEN 1 ELSE 0 END) as completed_orders,
            SUM(total_amount) as total_value
        FROM purchase_orders
        WHERE supplier_id = $supplierId
    ");
    
    if ($statsResult && $row = $statsResult->fetch_assoc()) {
        $stats = array_merge($stats, $row);
    }
}

$pageTitle = "Purchase Orders";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> - Galactic POS Supplier Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --success-gradient: linear-gradient(135deg, #198754 0%, #20c997 100%);
        }
        body {
            background: #f8f9fa;
        }
        .stats-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            transition: transform 0.2s;
        }
        .stats-card:hover {
            transform: translateY(-2px);
        }
        .stats-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        .table-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            overflow: hidden;
        }
        .badge-status {
            padding: 0.5em 1em;
            border-radius: 20px;
        }
        .empty-state {
            padding: 4rem 2rem;
            text-align: center;
        }
    </style>
</head>
<body>
    <?php include '../includes/supplier-nav.php'; ?>
    
    <div class="container-fluid py-4">
        <!-- Stats Cards -->
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="d-flex align-items-center">
                        <div class="stats-icon bg-primary bg-opacity-10 text-primary me-3">
                            <i class="bi bi-cart3"></i>
                        </div>
                        <div>
                            <div class="text-muted small">Total Orders</div>
                            <div class="fs-4 fw-bold"><?= number_format($stats['total_orders']) ?></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="d-flex align-items-center">
                        <div class="stats-icon bg-warning bg-opacity-10 text-warning me-3">
                            <i class="bi bi-hourglass-split"></i>
                        </div>
                        <div>
                            <div class="text-muted small">Pending</div>
                            <div class="fs-4 fw-bold"><?= number_format($stats['pending_orders']) ?></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="d-flex align-items-center">
                        <div class="stats-icon bg-success bg-opacity-10 text-success me-3">
                            <i class="bi bi-check-circle"></i>
                        </div>
                        <div>
                            <div class="text-muted small">Completed</div>
                            <div class="fs-4 fw-bold"><?= number_format($stats['completed_orders']) ?></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="d-flex align-items-center">
                        <div class="stats-icon bg-info bg-opacity-10 text-info me-3">
                            <i class="bi bi-currency-dollar"></i>
                        </div>
                        <div>
                            <div class="text-muted small">Total Value</div>
                            <div class="fs-4 fw-bold">₱<?= number_format($stats['total_value'] ?? 0, 2) ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Orders Table -->
        <div class="table-container">
            <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <i class="bi bi-cart3 me-2 text-success"></i>Purchase Orders
                </h5>
            </div>
            
            <?php if (!$hasOrdersTable): ?>
                <div class="empty-state">
                    <div class="mb-3">
                        <i class="bi bi-database-slash text-muted" style="font-size: 4rem;"></i>
                    </div>
                    <h5 class="text-muted">Purchase Orders Module Not Available</h5>
                    <p class="text-muted mb-0">The purchase orders feature has not been set up yet.</p>
                </div>
            <?php elseif (empty($orders)): ?>
                <div class="empty-state">
                    <div class="mb-3">
                        <i class="bi bi-cart-x text-muted" style="font-size: 4rem;"></i>
                    </div>
                    <h5 class="text-muted">No Purchase Orders</h5>
                    <p class="text-muted mb-0">You haven't received any purchase orders yet.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Order #</th>
                                <th>Date</th>
                                <th>Items</th>
                                <th>Total Value</th>
                                <th>Status</th>
                                <th>Expected Delivery</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($order['order_number'] ?? 'PO-' . $order['id']) ?></strong>
                                    </td>
                                    <td><?= date('M d, Y', strtotime($order['created_at'])) ?></td>
                                    <td><?= number_format($order['item_count'] ?? 0) ?> items</td>
                                    <td>₱<?= number_format($order['total_value'] ?? $order['total_amount'] ?? 0, 2) ?></td>
                                    <td>
                                        <?php
                                        $statusClass = match($order['status'] ?? 'pending') {
                                            'pending' => 'bg-warning',
                                            'approved' => 'bg-info',
                                            'shipped' => 'bg-primary',
                                            'completed', 'received' => 'bg-success',
                                            'cancelled' => 'bg-danger',
                                            default => 'bg-secondary'
                                        };
                                        ?>
                                        <span class="badge <?= $statusClass ?> badge-status">
                                            <?= ucfirst($order['status'] ?? 'Pending') ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?= !empty($order['expected_delivery']) 
                                            ? date('M d, Y', strtotime($order['expected_delivery']))
                                            : '<span class="text-muted">-</span>'
                                        ?>
                                    </td>
                                    <td class="text-center">
                                        <button class="btn btn-sm btn-outline-primary" onclick="viewOrder(<?= $order['id'] ?>)">
                                            <i class="bi bi-eye"></i> View
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- View Order Modal -->
    <div class="modal fade" id="viewOrderModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">
                        <i class="bi bi-cart3 me-2"></i>Order Details
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="orderDetailsContent">
                    <div class="text-center py-5">
                        <div class="spinner-border text-success" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function viewOrder(orderId) {
            const modal = new bootstrap.Modal(document.getElementById('viewOrderModal'));
            document.getElementById('orderDetailsContent').innerHTML = `
                <div class="text-center py-5">
                    <div class="spinner-border text-success" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </div>
            `;
            modal.show();
            
            // In a real implementation, this would fetch order details via AJAX
            setTimeout(() => {
                document.getElementById('orderDetailsContent').innerHTML = `
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle me-2"></i>
                        Order details will be loaded here. The purchase orders module needs to be fully set up.
                    </div>
                `;
            }, 500);
        }
    </script>
</body>
</html>
