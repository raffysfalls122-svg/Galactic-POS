<?php
/**
 * Galactic POS System - Save Supplier API
 * Add, edit, delete, or get suppliers
 */

require_once '../../config.php';
require_once '../../auth.php';
require_once '../../db.php';

header('Content-Type: application/json');

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();
$user = $auth->getCurrentUser();

// Check if suppliers table exists
$tableCheck = $db->query("SHOW TABLES LIKE 'suppliers'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Suppliers table not found. Please run the SQL setup script.']);
    exit;
}

// Handle GET request for fetching supplier
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'get') {
    $id = intval($_GET['id'] ?? 0);
    
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid supplier ID']);
        exit;
    }
    
    $stmt = $db->prepare("SELECT * FROM suppliers WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Supplier not found']);
        exit;
    }
    
    echo json_encode(['success' => true, 'supplier' => $result->fetch_assoc()]);
    exit;
}

$action = $_POST['action'] ?? '';

// Verify CSRF token for POST requests
if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid security token']);
    exit;
}

try {
    switch ($action) {
        case 'add':
            $company_name = trim($_POST['company_name'] ?? '');
            $contact_person = trim($_POST['contact_person'] ?? '') ?: null;
            $phone = trim($_POST['phone'] ?? '') ?: null;
            $email = trim($_POST['email'] ?? '') ?: null;
            $address = trim($_POST['address'] ?? '') ?: null;
            $city = trim($_POST['city'] ?? '') ?: null;
            $payment_terms = trim($_POST['payment_terms'] ?? '') ?: null;
            $notes = trim($_POST['notes'] ?? '') ?: null;
            $username = trim($_POST['username'] ?? '') ?: null;
            $password = trim($_POST['password'] ?? '') ?: null;
            
            if (empty($company_name)) {
                throw new Exception('Company name is required');
            }
            
            // Generate supplier code
            $lastSupplier = $db->query("SELECT supplier_code FROM suppliers ORDER BY id DESC LIMIT 1");
            if ($lastSupplier->num_rows > 0) {
                $lastCode = $lastSupplier->fetch_assoc()['supplier_code'];
                $lastNum = intval(substr($lastCode, 3));
                $newCode = 'SUP' . str_pad($lastNum + 1, 3, '0', STR_PAD_LEFT);
            } else {
                $newCode = 'SUP001';
            }
            
            // Auto-generate username if not provided
            if (!$username) {
                $username = strtolower(preg_replace('/[^a-zA-Z0-9]/', '_', $company_name));
                $username = substr($username, 0, 20);
            }
            
            // Check if username exists
            $usernameCheck = $db->prepare("SELECT id FROM suppliers WHERE username = ?");
            $usernameCheck->bind_param("s", $username);
            $usernameCheck->execute();
            if ($usernameCheck->get_result()->num_rows > 0) {
                $username = $username . '_' . rand(100, 999);
            }
            
            // Hash password if provided, otherwise use default
            $hashedPassword = $password ? password_hash($password, PASSWORD_DEFAULT) : password_hash('supplier123', PASSWORD_DEFAULT);
            
            // Check if username/password columns exist
            $colCheck = $db->query("SHOW COLUMNS FROM suppliers LIKE 'username'");
            $hasLoginCols = $colCheck && $colCheck->num_rows > 0;
            
            if ($hasLoginCols) {
                $stmt = $db->prepare("
                    INSERT INTO suppliers (supplier_code, username, password, company_name, contact_person, phone, email, address, city, payment_terms, notes) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->bind_param("sssssssssss", $newCode, $username, $hashedPassword, $company_name, $contact_person, $phone, $email, $address, $city, $payment_terms, $notes);
            } else {
                $stmt = $db->prepare("
                    INSERT INTO suppliers (supplier_code, company_name, contact_person, phone, email, address, city, payment_terms, notes) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->bind_param("sssssssss", $newCode, $company_name, $contact_person, $phone, $email, $address, $city, $payment_terms, $notes);
            }
            
            if ($stmt->execute()) {
                // Log activity
                if (function_exists('logActivity')) {
                    logActivity('create', "Created supplier: $company_name ($newCode)", 'suppliers', $db->insert_id);
                }
                $msg = "Supplier added successfully";
                if ($hasLoginCols) {
                    $msg .= ". Login: $username / " . ($password ?: 'supplier123');
                }
                echo json_encode(['success' => true, 'message' => $msg, 'supplier_code' => $newCode, 'username' => $username]);
            } else {
                throw new Exception('Failed to add supplier: ' . $db->error);
            }
            break;
            
        case 'edit':
            $id = intval($_POST['id'] ?? 0);
            $company_name = trim($_POST['company_name'] ?? '');
            $contact_person = trim($_POST['contact_person'] ?? '') ?: null;
            $phone = trim($_POST['phone'] ?? '') ?: null;
            $email = trim($_POST['email'] ?? '') ?: null;
            $address = trim($_POST['address'] ?? '') ?: null;
            $city = trim($_POST['city'] ?? '') ?: null;
            $payment_terms = trim($_POST['payment_terms'] ?? '') ?: null;
            $status = in_array($_POST['status'] ?? '', ['active', 'inactive']) ? $_POST['status'] : 'active';
            $notes = trim($_POST['notes'] ?? '') ?: null;
            $username = trim($_POST['username'] ?? '') ?: null;
            $password = trim($_POST['password'] ?? '') ?: null;
            
            if ($id <= 0) {
                throw new Exception('Invalid supplier ID');
            }
            
            if (empty($company_name)) {
                throw new Exception('Company name is required');
            }
            
            // Check if username/password columns exist
            $colCheck = $db->query("SHOW COLUMNS FROM suppliers LIKE 'username'");
            $hasLoginCols = $colCheck && $colCheck->num_rows > 0;
            
            if ($hasLoginCols) {
                // Check username uniqueness (excluding current supplier)
                if ($username) {
                    $usernameCheck = $db->prepare("SELECT id FROM suppliers WHERE username = ? AND id != ?");
                    $usernameCheck->bind_param("si", $username, $id);
                    $usernameCheck->execute();
                    if ($usernameCheck->get_result()->num_rows > 0) {
                        throw new Exception('Username already exists');
                    }
                }
                
                // Build dynamic update query
                if ($password) {
                    // Update including password
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $db->prepare("
                        UPDATE suppliers 
                        SET company_name = ?, contact_person = ?, phone = ?, email = ?, address = ?, city = ?, payment_terms = ?, status = ?, notes = ?, username = ?, password = ?
                        WHERE id = ?
                    ");
                    $stmt->bind_param("sssssssssssi", $company_name, $contact_person, $phone, $email, $address, $city, $payment_terms, $status, $notes, $username, $hashedPassword, $id);
                } else {
                    // Update without password
                    $stmt = $db->prepare("
                        UPDATE suppliers 
                        SET company_name = ?, contact_person = ?, phone = ?, email = ?, address = ?, city = ?, payment_terms = ?, status = ?, notes = ?, username = ?
                        WHERE id = ?
                    ");
                    $stmt->bind_param("ssssssssssi", $company_name, $contact_person, $phone, $email, $address, $city, $payment_terms, $status, $notes, $username, $id);
                }
            } else {
                $stmt = $db->prepare("
                    UPDATE suppliers 
                    SET company_name = ?, contact_person = ?, phone = ?, email = ?, address = ?, city = ?, payment_terms = ?, status = ?, notes = ?
                    WHERE id = ?
                ");
                $stmt->bind_param("sssssssssi", $company_name, $contact_person, $phone, $email, $address, $city, $payment_terms, $status, $notes, $id);
            }
            
            if ($stmt->execute()) {
                // Log activity
                if (function_exists('logActivity')) {
                    logActivity('update', "Updated supplier: $company_name", 'suppliers', $id);
                }
                $msg = 'Supplier updated successfully';
                if ($hasLoginCols && $password) {
                    $msg .= '. Password has been changed.';
                }
                echo json_encode(['success' => true, 'message' => $msg]);
            } else {
                throw new Exception('Failed to update supplier: ' . $db->error);
            }
            break;
            
        case 'delete':
            $id = intval($_POST['id'] ?? 0);
            
            if ($id <= 0) {
                throw new Exception('Invalid supplier ID');
            }
            
            // Get supplier name for logging
            $supplier = $db->query("SELECT company_name FROM suppliers WHERE id = $id")->fetch_assoc();
            $supplierName = $supplier['company_name'] ?? 'Unknown';
            
            // Check if supplier_id column exists in products
            $colCheck = $db->query("SHOW COLUMNS FROM products LIKE 'supplier_id'");
            if ($colCheck && $colCheck->num_rows > 0) {
                // Remove supplier association from products (set to NULL)
                $db->query("UPDATE products SET supplier_id = NULL WHERE supplier_id = $id");
            }
            
            // Check for purchase orders
            $poCheck = $db->query("SHOW TABLES LIKE 'purchase_orders'");
            if ($poCheck && $poCheck->num_rows > 0) {
                $poCount = $db->query("SELECT COUNT(*) as count FROM purchase_orders WHERE supplier_id = $id")->fetch_assoc()['count'];
                if ($poCount > 0) {
                    throw new Exception("Cannot delete supplier with $poCount purchase order(s). Mark as inactive instead.");
                }
            }
            
            $stmt = $db->prepare("DELETE FROM suppliers WHERE id = ?");
            $stmt->bind_param("i", $id);
            
            if ($stmt->execute()) {
                // Log activity
                if (function_exists('logActivity')) {
                    logActivity('delete', "Deleted supplier: $supplierName", 'suppliers', $id);
                }
                echo json_encode(['success' => true, 'message' => 'Supplier deleted successfully']);
            } else {
                throw new Exception('Failed to delete supplier: ' . $db->error);
            }
            break;
            
        default:
            throw new Exception('Invalid action');
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
