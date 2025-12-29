<?php
/**
 * Galactic POS System - Login Page
 * Main entry point for user authentication
 */

require_once 'config.php';
require_once 'auth.php';
require_once 'db.php';

$auth = new Auth();

// Redirect if already logged in
if ($auth->isLoggedIn()) {
    if ($auth->isAdmin()) {
        header("Location: " . BASE_URL . "/admin/dashboard.php");
    } else {
        header("Location: " . BASE_URL . "/cashier/dashboard.php");
    }
    exit();
}

// Check if already logged in as supplier
if (isset($_SESSION['supplier_id'])) {
    header("Location: " . BASE_URL . "/supplier/dashboard.php");
    exit();
}

$error = '';
$username_value = '';
$login_type = $_POST['login_type'] ?? 'user';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $login_type = $_POST['login_type'] ?? 'user';
    $username_value = $username;
    
    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password.';
    } else {
        try {
            if ($login_type === 'supplier') {
                // Supplier login
                $db = Database::getInstance()->getConnection();
                
                // Check if suppliers table has username column
                $colCheck = $db->query("SHOW COLUMNS FROM suppliers LIKE 'username'");
                if (!$colCheck || $colCheck->num_rows === 0) {
                    $error = 'Supplier login not configured. Please run the SQL setup script.';
                } else {
                    $stmt = $db->prepare("SELECT * FROM suppliers WHERE username = ? AND status = 'active'");
                    $stmt->bind_param("s", $username);
                    $stmt->execute();
                    $supplier = $stmt->get_result()->fetch_assoc();
                    
                    if ($supplier && password_verify($password, $supplier['password'])) {
                        $_SESSION['supplier_id'] = $supplier['id'];
                        $_SESSION['supplier_code'] = $supplier['supplier_code'];
                        $_SESSION['supplier_name'] = $supplier['company_name'];
                        header("Location: " . BASE_URL . "/supplier/dashboard.php");
                        exit();
                    } else {
                        $error = 'Invalid supplier username or password.';
                    }
                }
            } else {
                // Regular user login (admin/cashier)
                if ($auth->login($username, $password)) {
                    // Redirect to intended page or dashboard
                    $redirect = $_SESSION['redirect_url'] ?? null;
                    unset($_SESSION['redirect_url']);
                    
                    if ($redirect && strpos($redirect, BASE_URL) === 0) {
                        header("Location: " . $redirect);
                    } elseif ($auth->isAdmin()) {
                        header("Location: " . BASE_URL . "/admin/dashboard.php");
                    } else {
                        header("Location: " . BASE_URL . "/cashier/dashboard.php");
                    }
                    exit();
                } else {
                    $error = 'Invalid username or password.';
                }
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
    <style>
        body {
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 50%, #0f3460 100%);
            min-height: 100vh;
        }
        .login-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.3);
        }
        .login-title {
            color: #0f3460;
            font-weight: 700;
        }
        .login-subtitle {
            color: #6c757d;
        }
        .btn-login {
            background: linear-gradient(135deg, #0f3460 0%, #1a1a2e 100%);
            border: none;
            padding: 12px;
            font-weight: 600;
        }
        .btn-login:hover {
            background: linear-gradient(135deg, #16213e 0%, #0f3460 100%);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(15, 52, 96, 0.4);
        }
        .form-control:focus {
            border-color: #0f3460;
            box-shadow: 0 0 0 0.2rem rgba(15, 52, 96, 0.25);
        }
        .logo-icon {
            font-size: 3rem;
            color: #0f3460;
        }
        .input-group-text {
            background: #f8f9fa;
            border-right: none;
        }
        .form-control {
            border-left: none;
        }
        .stars {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            overflow: hidden;
            z-index: 0;
        }
        .star {
            position: absolute;
            width: 2px;
            height: 2px;
            background: white;
            border-radius: 50%;
            animation: twinkle 2s infinite;
        }
        @keyframes twinkle {
            0%, 100% { opacity: 0.3; }
            50% { opacity: 1; }
        }
    </style>
</head>
<body>
    <div class="stars" id="stars"></div>
    <div class="container position-relative" style="z-index: 1;">
        <div class="row justify-content-center align-items-center min-vh-100">
            <div class="col-md-5 col-lg-4">
                <div class="card login-card border-0">
                    <div class="card-body p-5">
                        <div class="text-center mb-4">
                            <i class="bi bi-rocket-takeoff logo-icon mb-3"></i>
                            <h2 class="login-title"><?php echo SITE_NAME; ?></h2>
                            <p class="login-subtitle">Point of Sale System</p>
                        </div>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger d-flex align-items-center" role="alert">
                                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                                <div><?php echo h($error); ?></div>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="" id="loginForm">
                            <?php echo csrfField(); ?>
                            
                            <!-- Login Type Tabs -->
                            <ul class="nav nav-pills nav-fill mb-4" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <button type="button" class="nav-link <?php echo $login_type !== 'supplier' ? 'active' : ''; ?>" onclick="setLoginType('user')">
                                        <i class="bi bi-person me-1"></i> Staff
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button type="button" class="nav-link <?php echo $login_type === 'supplier' ? 'active' : ''; ?>" onclick="setLoginType('supplier')">
                                        <i class="bi bi-building me-1"></i> Supplier
                                    </button>
                                </li>
                            </ul>
                            <input type="hidden" name="login_type" id="loginType" value="<?php echo h($login_type); ?>">
                            
                            <div class="mb-3">
                                <label for="username" class="form-label">Username</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-person"></i></span>
                                    <input type="text" class="form-control" id="username" name="username" 
                                           value="<?php echo h($username_value); ?>" required autofocus
                                           autocomplete="username">
                                </div>
                            </div>
                            
                            <div class="mb-4">
                                <label for="password" class="form-label">Password</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                    <input type="password" class="form-control" id="password" name="password" 
                                           required autocomplete="current-password">
                                    <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                        <i class="bi bi-eye" id="toggleIcon"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn btn-primary btn-login w-100 mb-3">
                                <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
                            </button>
                        </form>
                        
                        <div class="text-center text-muted small" id="credentialsHelp">
                            <p class="mb-1">Default Credentials:</p>
                            <div id="staffCredentials" <?php echo $login_type === 'supplier' ? 'style="display:none;"' : ''; ?>>
                                <p class="mb-0"><strong>Admin:</strong> admin / admin123</p>
                                <p class="mb-0"><strong>Cashier:</strong> cashier / cashier123</p>
                            </div>
                            <div id="supplierCredentials" <?php echo $login_type !== 'supplier' ? 'style="display:none;"' : ''; ?>>
                                <p class="mb-0">Use your supplier account credentials</p>
                            </div>
                        </div>
                    </div>
                </div>
                <p class="text-center text-white-50 mt-3 small">
                    &copy; <?php echo date('Y'); ?> <?php echo SITE_NAME; ?> v<?php echo APP_VERSION; ?>
                </p>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle password visibility
        document.getElementById('togglePassword').addEventListener('click', function() {
            const password = document.getElementById('password');
            const icon = document.getElementById('toggleIcon');
            
            if (password.type === 'password') {
                password.type = 'text';
                icon.classList.remove('bi-eye');
                icon.classList.add('bi-eye-slash');
            } else {
                password.type = 'password';
                icon.classList.remove('bi-eye-slash');
                icon.classList.add('bi-eye');
            }
        });
        
        // Create stars background
        function createStars() {
            const container = document.getElementById('stars');
            for (let i = 0; i < 100; i++) {
                const star = document.createElement('div');
                star.className = 'star';
                star.style.left = Math.random() * 100 + '%';
                star.style.top = Math.random() * 100 + '%';
                star.style.animationDelay = Math.random() * 2 + 's';
                star.style.animationDuration = (Math.random() * 2 + 1) + 's';
                container.appendChild(star);
            }
        }
        createStars();
        
        // Login type switching
        function setLoginType(type) {
            document.getElementById('loginType').value = type;
            
            // Update tabs
            document.querySelectorAll('.nav-pills .nav-link').forEach(btn => {
                btn.classList.remove('active');
            });
            event.target.classList.add('active');
            
            // Update credentials help
            if (type === 'supplier') {
                document.getElementById('staffCredentials').style.display = 'none';
                document.getElementById('supplierCredentials').style.display = 'block';
            } else {
                document.getElementById('staffCredentials').style.display = 'block';
                document.getElementById('supplierCredentials').style.display = 'none';
            }
        }
    </script>
</body>
</html>
