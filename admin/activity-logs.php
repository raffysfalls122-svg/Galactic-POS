<?php
/**
 * Galactic POS System - Activity Logs
 * View all system activity logs including sales, inventory changes, etc.
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';
require_once '../includes/functions.php';

$auth = new Auth();
$auth->requireLogin();
$auth->requireRole('admin');

$db = Database::getInstance()->getConnection();

// Filters
$filter_action = $_GET['action'] ?? '';
$filter_user = $_GET['user'] ?? '';
$filter_date_from = $_GET['date_from'] ?? '';
$filter_date_to = $_GET['date_to'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 25;
$offset = ($page - 1) * $per_page;

// Build query
$where = [];
$params = [];
$types = '';

if ($filter_action) {
    $where[] = "al.action = ?";
    $params[] = $filter_action;
    $types .= 's';
}

if ($filter_user) {
    $where[] = "al.user_id = ?";
    $params[] = $filter_user;
    $types .= 'i';
}

if ($filter_date_from) {
    $where[] = "DATE(al.created_at) >= ?";
    $params[] = $filter_date_from;
    $types .= 's';
}

if ($filter_date_to) {
    $where[] = "DATE(al.created_at) <= ?";
    $params[] = $filter_date_to;
    $types .= 's';
}

$where_clause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Get total count
$count_query = "SELECT COUNT(*) as total FROM activity_logs al $where_clause";
$stmt = $db->prepare($count_query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$total_records = $stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_records / $per_page);

// Get logs
$query = "
    SELECT 
        al.*,
        u.full_name as user_name,
        u.role as user_role
    FROM activity_logs al
    LEFT JOIN users u ON al.user_id = u.id
    $where_clause
    ORDER BY al.created_at DESC
    LIMIT ? OFFSET ?
";

$params[] = $per_page;
$params[] = $offset;
$types .= 'ii';

$stmt = $db->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$logs = $stmt->get_result();

// Get unique actions for filter
$actions = $db->query("SELECT DISTINCT action FROM activity_logs ORDER BY action");

// Get users for filter
$users = $db->query("SELECT id, full_name, role FROM users ORDER BY full_name");

$page_title = 'Activity Logs - ' . SITE_NAME;
include '../includes/header.php';
include '../includes/admin-nav.php';

// Action badge helper
function getActionBadge($action) {
    $badges = [
        'sale_complete' => ['bg-success', 'bi-cart-check'],
        'login' => ['bg-info', 'bi-box-arrow-in-right'],
        'logout' => ['bg-secondary', 'bi-box-arrow-right'],
        'product_add' => ['bg-primary', 'bi-plus-circle'],
        'product_edit' => ['bg-warning text-dark', 'bi-pencil'],
        'product_delete' => ['bg-danger', 'bi-trash'],
        'stock_in' => ['bg-success', 'bi-arrow-down-circle'],
        'stock_out' => ['bg-danger', 'bi-arrow-up-circle'],
        'user_add' => ['bg-primary', 'bi-person-plus'],
        'user_edit' => ['bg-warning text-dark', 'bi-person-gear'],
        'user_delete' => ['bg-danger', 'bi-person-x'],
    ];
    
    $badge = $badges[$action] ?? ['bg-secondary', 'bi-record-circle'];
    return '<span class="badge ' . $badge[0] . '"><i class="bi ' . $badge[1] . ' me-1"></i>' . ucwords(str_replace('_', ' ', $action)) . '</span>';
}
?>

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="mb-1"><i class="bi bi-journal-text me-2"></i>Activity Logs</h2>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                    <li class="breadcrumb-item active">Activity Logs</li>
                </ol>
            </nav>
        </div>
        <div>
            <span class="badge bg-primary fs-6"><?php echo number_format($total_records); ?> Total Logs</span>
        </div>
    </div>

    <!-- Filters -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="get" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Action Type</label>
                    <select name="action" class="form-select">
                        <option value="">All Actions</option>
                        <?php while ($action = $actions->fetch_assoc()): ?>
                            <option value="<?php echo h($action['action']); ?>" <?php echo $filter_action === $action['action'] ? 'selected' : ''; ?>>
                                <?php echo ucwords(str_replace('_', ' ', $action['action'])); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">User</label>
                    <select name="user" class="form-select">
                        <option value="">All Users</option>
                        <?php while ($user = $users->fetch_assoc()): ?>
                            <option value="<?php echo $user['id']; ?>" <?php echo $filter_user == $user['id'] ? 'selected' : ''; ?>>
                                <?php echo h($user['full_name']); ?> (<?php echo ucfirst($user['role']); ?>)
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Date From</label>
                    <input type="date" name="date_from" class="form-control" value="<?php echo $filter_date_from; ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Date To</label>
                    <input type="date" name="date_to" class="form-control" value="<?php echo $filter_date_to; ?>">
                </div>
                <div class="col-md-2 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-funnel me-1"></i> Filter
                    </button>
                    <a href="activity-logs.php" class="btn btn-outline-secondary">
                        <i class="bi bi-x-lg"></i>
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Logs Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 60px;">ID</th>
                            <th style="width: 160px;">Date & Time</th>
                            <th style="width: 140px;">User</th>
                            <th style="width: 140px;">Action</th>
                            <th>Description</th>
                            <th style="width: 100px;">IP Address</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($logs->num_rows === 0): ?>
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">
                                    <i class="bi bi-journal-x fs-1 d-block mb-2 opacity-50"></i>
                                    <strong>No activity logs found</strong><br>
                                    <small>Activity will appear here when users perform actions</small>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php while ($log = $logs->fetch_assoc()): ?>
                                <tr>
                                    <td><span class="text-muted">#<?php echo $log['id']; ?></span></td>
                                    <td>
                                        <div><?php echo date('M d, Y', strtotime($log['created_at'])); ?></div>
                                        <small class="text-muted"><?php echo date('h:i:s A', strtotime($log['created_at'])); ?></small>
                                    </td>
                                    <td>
                                        <strong><?php echo h($log['user_name'] ?? 'Unknown'); ?></strong><br>
                                        <span class="badge bg-<?php echo $log['user_role'] === 'admin' ? 'danger' : 'primary'; ?> bg-opacity-75">
                                            <?php echo ucfirst($log['user_role'] ?? 'user'); ?>
                                        </span>
                                    </td>
                                    <td><?php echo getActionBadge($log['action']); ?></td>
                                    <td>
                                        <?php echo h($log['description']); ?>
                                        <?php if ($log['table_name'] && $log['record_id']): ?>
                                            <br><small class="text-muted">
                                                <?php echo ucfirst($log['table_name']); ?> #<?php echo $log['record_id']; ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>
                                    <td><code class="text-muted"><?php echo h($log['ip_address'] ?? '-'); ?></code></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <?php if ($total_pages > 1): ?>
            <div class="card-footer bg-white">
                <nav>
                    <ul class="pagination justify-content-center mb-0">
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">
                                <i class="bi bi-chevron-left"></i>
                            </a>
                        </li>
                        
                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">
                                <i class="bi bi-chevron-right"></i>
                            </a>
                        </li>
                    </ul>
                </nav>
                <div class="text-center text-muted small mt-2">
                    Showing <?php echo $offset + 1; ?> - <?php echo min($offset + $per_page, $total_records); ?> of <?php echo $total_records; ?> logs
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
