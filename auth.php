<?php
/**
 * Galactic POS System - Authentication Handler
 * Handles user authentication, session management, and access control
 */

if (session_status() === PHP_SESSION_NONE) {
    // Configure secure session settings
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_samesite', 'Strict');
    
    session_start();
}

require_once 'db.php';
require_once 'includes/functions.php';

class Auth {
    private $db;
    private const MAX_LOGIN_ATTEMPTS = 5;
    private const LOCKOUT_TIME = 900; // 15 minutes in seconds
    
    public function __construct() {
        try {
            $this->db = Database::getInstance()->getConnection();
        } catch (Exception $e) {
            throw new Exception("Database connection failed: " . $e->getMessage());
        }
        
        // Check session timeout
        $this->checkSessionTimeout();
    }
    
    /**
     * Check and handle session timeout
     */
    private function checkSessionTimeout() {
        if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > SESSION_LIFETIME)) {
            $this->logout(false);
            return;
        }
        if ($this->isLoggedIn()) {
            $_SESSION['last_activity'] = time();
        }
    }
    
    /**
     * Check if user is rate limited
     */
    private function isRateLimited($username) {
        $key = 'login_attempts_' . md5($username . getUserIP());
        
        if (!isset($_SESSION[$key])) {
            return false;
        }
        
        $data = $_SESSION[$key];
        
        if ($data['count'] >= self::MAX_LOGIN_ATTEMPTS) {
            if (time() - $data['first_attempt'] < self::LOCKOUT_TIME) {
                return true;
            }
            // Reset after lockout period
            unset($_SESSION[$key]);
        }
        
        return false;
    }
    
    /**
     * Record login attempt
     */
    private function recordLoginAttempt($username, $success) {
        $key = 'login_attempts_' . md5($username . getUserIP());
        
        if ($success) {
            unset($_SESSION[$key]);
            return;
        }
        
        if (!isset($_SESSION[$key])) {
            $_SESSION[$key] = [
                'count' => 1,
                'first_attempt' => time()
            ];
        } else {
            $_SESSION[$key]['count']++;
        }
    }
    
    /**
     * Get remaining lockout time
     */
    public function getRemainingLockoutTime($username) {
        $key = 'login_attempts_' . md5($username . getUserIP());
        
        if (!isset($_SESSION[$key])) {
            return 0;
        }
        
        $data = $_SESSION[$key];
        $elapsed = time() - $data['first_attempt'];
        return max(0, self::LOCKOUT_TIME - $elapsed);
    }
    
    /**
     * Authenticate user
     */
    public function login($username, $password) {
        // Check rate limiting
        if ($this->isRateLimited($username)) {
            $remaining = ceil($this->getRemainingLockoutTime($username) / 60);
            throw new Exception("Too many login attempts. Please wait {$remaining} minutes.");
        }
        
        try {
            $stmt = $this->db->prepare("SELECT id, username, password, full_name, role FROM users WHERE username = ?");
            
            if (!$stmt) {
                throw new Exception("Database prepare failed: " . $this->db->error);
            }
            
            $stmt->bind_param("s", $username);
            
            if (!$stmt->execute()) {
                throw new Exception("Query execution failed: " . $stmt->error);
            }
            
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                
                // Check password (supports both hashed and legacy plain text)
                $passwordCheck = verifyPassword($password, $user['password']);
                
                if ($passwordCheck) {
                    // Regenerate session ID to prevent session fixation
                    session_regenerate_id(true);
                    
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['logged_in'] = true;
                    $_SESSION['last_activity'] = time();
                    $_SESSION['login_time'] = time();
                    $_SESSION['ip_address'] = getUserIP();
                    
                    // If password needs rehash (was plain text), update it
                    if ($passwordCheck === 'needs_rehash') {
                        $newHash = hashPassword($password);
                        $updateStmt = $this->db->prepare("UPDATE users SET password = ? WHERE id = ?");
                        $updateStmt->bind_param("si", $newHash, $user['id']);
                        $updateStmt->execute();
                    }
                    
                    $this->recordLoginAttempt($username, true);
                    return true;
                }
            }
            
            $this->recordLoginAttempt($username, false);
            return false;
            
        } catch (Exception $e) {
            throw new Exception("Login failed: " . $e->getMessage());
        }
    }
    
    /**
     * Logout user
     */
    public function logout($redirect = true) {
        // Clear all session data
        $_SESSION = array();
        
        // Destroy session cookie
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        
        session_destroy();
        
        if ($redirect) {
            header("Location: " . BASE_URL . "/index.php");
            exit();
        }
    }
    
    /**
     * Check if user is logged in
     */
    public function isLoggedIn() {
        return isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
    }
    
    /**
     * Check if current user is admin
     */
    public function isAdmin() {
        return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
    }
    
    /**
     * Check if current user is cashier
     */
    public function isCashier() {
        return isset($_SESSION['role']) && $_SESSION['role'] === 'cashier';
    }
    
    /**
     * Require user to be logged in
     */
    public function requireLogin() {
        if (!$this->isLoggedIn()) {
            $_SESSION['redirect_url'] = $_SERVER['REQUEST_URI'];
            header("Location: " . BASE_URL . "/index.php");
            exit();
        }
    }
    
    /**
     * Require user to be admin
     */
    public function requireAdmin() {
        $this->requireLogin();
        if (!$this->isAdmin()) {
            header("Location: " . BASE_URL . "/unauthorized.php");
            exit();
        }
    }
    
    /**
     * Require specific role
     */
    public function requireRole($role) {
        $this->requireLogin();
        if ($_SESSION['role'] !== $role) {
            header("Location: " . BASE_URL . "/unauthorized.php");
            exit();
        }
    }
    
    /**
     * Get current user details
     */
    public function getCurrentUser() {
        if ($this->isLoggedIn()) {
            return [
                'id' => $_SESSION['user_id'],
                'username' => $_SESSION['username'],
                'full_name' => $_SESSION['full_name'],
                'role' => $_SESSION['role'],
                'login_time' => $_SESSION['login_time'] ?? null
            ];
        }
        return null;
    }
    
    /**
     * Get user by ID
     */
    public function getUserById($id) {
        $stmt = $this->db->prepare("SELECT id, username, full_name, role, created_at FROM users WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }
    
    /**
     * Change user password
     */
    public function changePassword($userId, $currentPassword, $newPassword) {
        $stmt = $this->db->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        
        if (!$user || !verifyPassword($currentPassword, $user['password'])) {
            return false;
        }
        
        $hashedPassword = hashPassword($newPassword);
        $updateStmt = $this->db->prepare("UPDATE users SET password = ? WHERE id = ?");
        $updateStmt->bind_param("si", $hashedPassword, $userId);
        
        return $updateStmt->execute();
    }
    
    /**
     * Verify CSRF token for forms
     */
    public function verifyCSRF() {
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!verifyCSRFToken($token)) {
            if (isAjax()) {
                jsonResponse(['success' => false, 'message' => 'Invalid CSRF token'], 403);
            }
            $_SESSION['error_message'] = 'Invalid form submission. Please try again.';
            header("Location: " . $_SERVER['HTTP_REFERER'] ?? BASE_URL);
            exit();
        }
    }
}

/**
 * Helper function to require specific role
 */
function requireRole($role) {
    $auth = new Auth();
    $auth->requireRole($role);
}
?>
