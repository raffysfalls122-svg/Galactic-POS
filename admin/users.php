<?php
/**
 * Galactic POS System - User Management
 * Manage system users (admins and cashiers)
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();

// Handle add/edit user
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = intval($_POST['user_id'] ?? 0);
    $username = trim($_POST['username'] ?? '');
    $full_name = trim($_POST['full_name'] ?? '');
    $role = $_POST['role'] ?? 'cashier';
    $password = $_POST['password'] ?? '';
    
    // Validate input
    $errors = [];
    
    if (empty($username)) {
        $errors[] = 'Username is required.';
    } elseif (strlen($username) < 3) {
        $errors[] = 'Username must be at least 3 characters.';
    }
    
    if (empty($full_name)) {
        $errors[] = 'Full name is required.';
    }
    
    if (!in_array($role, ['admin', 'cashier'])) {
        $errors[] = 'Invalid role selected.';
    }
    
    // For new users, password is required
    if ($user_id === 0 && empty($password)) {
        $errors[] = 'Password is required for new users.';
    }
    
    // Password strength for new passwords
    if (!empty($password) && strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }
    
    // Check for duplicate username
    $checkStmt = $db->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
    $checkStmt->bind_param("si", $username, $user_id);
    $checkStmt->execute();
    if ($checkStmt->get_result()->num_rows > 0) {
        $errors[] = 'Username already exists.';
    }
    
    if (empty($errors)) {
        try {
            if ($user_id > 0) {
                // Update existing user
                if (!empty($password)) {
                    $hashedPassword = hashPassword($password);
                    $stmt = $db->prepare("UPDATE users SET username = ?, full_name = ?, role = ?, password = ? WHERE id = ?");
                    $stmt->bind_param("ssssi", $username, $full_name, $role, $hashedPassword, $user_id);
                } else {
                    $stmt = $db->prepare("UPDATE users SET username = ?, full_name = ?, role = ? WHERE id = ?");
                    $stmt->bind_param("sssi", $username, $full_name, $role, $user_id);
                }
                
                if ($stmt->execute()) {
                    $_SESSION['success_message'] = 'User updated successfully!';
                } else {
                    throw new Exception('Failed to update user.');
                }
            } else {
                // Create new user
                $hashedPassword = hashPassword($password);
                $stmt = $db->prepare("INSERT INTO users (username, password, full_name, role) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("ssss", $username, $hashedPassword, $full_name, $role);
                
                if ($stmt->execute()) {
                    $_SESSION['success_message'] = 'User created successfully!';
                } else {
                    throw new Exception('Failed to create user.');
                }
            }
        } catch (Exception $e) {
            $_SESSION['error_message'] = $e->getMessage();
        }
    } else {
        $_SESSION['error_message'] = implode('<br>', $errors);
    }
    
    header("Location: users.php");
    exit();
}

// Handle delete
if (isset($_GET['delete'])) {
    $user_id = intval($_GET['delete']);
    
    // Prevent self-deletion
    if ($user_id == $_SESSION['user_id']) {
        $_SESSION['error_message'] = 'You cannot delete your own account.';
    } else {
        // Check if user has transactions
        $checkStmt = $db->prepare("SELECT COUNT(*) as count FROM transactions WHERE cashier_id = ?");
        $checkStmt->bind_param("i", $user_id);
        $checkStmt->execute();
        $hasTransactions = $checkStmt->get_result()->fetch_assoc()['count'] > 0;
        
        if ($hasTransactions) {
            $_SESSION['error_message'] = 'Cannot delete user with transaction history. Consider deactivating instead.';
        } else {
            $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            
            if ($stmt->execute()) {
                $_SESSION['success_message'] = 'User deleted successfully!';
            } else {
                $_SESSION['error_message'] = 'Failed to delete user.';
            }
        }
    }
    
    header("Location: users.php");
    exit();
}

$users = $db->query("
    SELECT u.*, 
           (SELECT COUNT(*) FROM transactions WHERE cashier_id = u.id) as transaction_count
    FROM users u 
    ORDER BY u.created_at DESC
");

$page_title = 'User Management - ' . SITE_NAME;
include '../includes/header.php';
include '../includes/admin-nav.php';
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-md-6">
            <h2 class="mb-0">User Management</h2>
        </div>
        <div class="col-md-6 text-end">
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#userModal" onclick="resetForm()">
                <i class="bi bi-plus-circle"></i> Add User
            </button>
        </div>
    </div>
    
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Username</th>
                            <th>Full Name</th>
                            <th>Role</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($user = $users->fetch_assoc()): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($user['username']); ?></strong></td>
                                <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                                <td>
                                    <span class="badge bg-<?php echo $user['role'] === 'admin' ? 'primary' : 'secondary'; ?>">
                                        <?php echo ucfirst($user['role']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary" onclick="editUser(<?php echo htmlspecialchars(json_encode($user)); ?>)">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                        <a href="?delete=<?php echo $user['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this user?')">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- User Modal -->
<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">Add User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="user_id" id="user_id">
                    
                    <div class="mb-3">
                        <label class="form-label">Username <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="username" id="username" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Full Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="full_name" id="full_name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Role <span class="text-danger">*</span></label>
                        <select class="form-select" name="role" id="role" required>
                            <option value="cashier">Cashier</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Password <span id="passwordRequired">*</span></label>
                        <input type="password" class="form-control" name="password" id="password">
                        <small class="text-muted" id="passwordHelp">Leave blank to keep current password</small>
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
    document.getElementById('modalTitle').textContent = 'Add User';
    document.getElementById('user_id').value = '';
    document.getElementById('username').value = '';
    document.getElementById('full_name').value = '';
    document.getElementById('role').value = 'cashier';
    document.getElementById('password').value = '';
    document.getElementById('password').required = true;
    document.getElementById('passwordRequired').style.display = 'inline';
    document.getElementById('passwordHelp').style.display = 'none';
}

function editUser(user) {
    document.getElementById('modalTitle').textContent = 'Edit User';
    document.getElementById('user_id').value = user.id;
    document.getElementById('username').value = user.username;
    document.getElementById('full_name').value = user.full_name;
    document.getElementById('role').value = user.role;
    document.getElementById('password').value = '';
    document.getElementById('password').required = false;
    document.getElementById('passwordRequired').style.display = 'none';
    document.getElementById('passwordHelp').style.display = 'block';
    new bootstrap.Modal(document.getElementById('userModal')).show();
}
</script>
