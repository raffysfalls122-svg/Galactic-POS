<?php
/**
 * Galactic POS System - Export Report API
 * Generates CSV exports for sales reports
 */

require_once '../../config.php';
require_once '../../auth.php';
require_once '../../db.php';

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();

$date_from = $_GET['date_from'] ?? date('Y-m-d');
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$format = $_GET['format'] ?? 'csv';
$report_type = $_GET['type'] ?? 'transactions';

// Validate dates
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
    die('Invalid date format');
}

switch ($report_type) {
    case 'transactions':
        $query = "
            SELECT 
                t.transaction_id,
                t.transaction_date,
                u.full_name as cashier_name,
                t.subtotal,
                t.tax,
                t.discount,
                t.total_amount,
                t.payment_method,
                t.amount_paid,
                t.change_amount
            FROM transactions t
            JOIN users u ON t.cashier_id = u.id
            WHERE DATE(t.transaction_date) BETWEEN ? AND ?
            ORDER BY t.transaction_date DESC
        ";
        $headers = ['Transaction ID', 'Date', 'Cashier', 'Subtotal', 'Tax', 'Discount', 'Total', 'Payment Method', 'Amount Paid', 'Change'];
        $filename = "transactions_report_{$date_from}_to_{$date_to}";
        break;
        
    case 'products':
        $query = "
            SELECT 
                p.barcode,
                p.name,
                c.name as category,
                COALESCE(SUM(ti.quantity), 0) as qty_sold,
                COALESCE(SUM(ti.subtotal), 0) as revenue,
                p.stock_quantity as current_stock
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            LEFT JOIN transaction_items ti ON p.id = ti.product_id
            LEFT JOIN transactions t ON ti.transaction_id = t.id AND DATE(t.transaction_date) BETWEEN ? AND ?
            GROUP BY p.id
            ORDER BY revenue DESC
        ";
        $headers = ['Barcode', 'Product Name', 'Category', 'Qty Sold', 'Revenue', 'Current Stock'];
        $filename = "products_report_{$date_from}_to_{$date_to}";
        break;
        
    case 'inventory':
        $query = "
            SELECT 
                il.created_at as date,
                p.barcode,
                p.name as product_name,
                il.action,
                il.quantity,
                u.full_name as user_name,
                il.notes
            FROM inventory_logs il
            JOIN products p ON il.product_id = p.id
            JOIN users u ON il.user_id = u.id
            WHERE DATE(il.created_at) BETWEEN ? AND ?
            ORDER BY il.created_at DESC
        ";
        $headers = ['Date', 'Barcode', 'Product', 'Action', 'Quantity', 'User', 'Notes'];
        $filename = "inventory_report_{$date_from}_to_{$date_to}";
        break;
        
    case 'summary':
    case 'daily':
    case 'weekly':
    case 'monthly':
    default:
        $query = "
            SELECT 
                DATE(t.transaction_date) as date,
                COUNT(*) as transactions,
                SUM(t.total_amount) as total_sales,
                SUM(t.tax) as total_tax,
                SUM(t.discount) as total_discount,
                AVG(t.total_amount) as average_sale
            FROM transactions t
            WHERE DATE(t.transaction_date) BETWEEN ? AND ?
            GROUP BY DATE(t.transaction_date)
            ORDER BY date DESC
        ";
        $headers = ['Date', 'Transactions', 'Total Sales', 'Total Tax', 'Total Discount', 'Average Sale'];
        $filename = "daily_summary_{$date_from}_to_{$date_to}";
        break;
}

// Execute query
$stmt = $db->prepare($query);
$stmt->bind_param("ss", $date_from, $date_to);
$stmt->execute();
$result = $stmt->get_result();

if ($format === 'csv') {
    // Generate CSV
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    $output = fopen('php://output', 'w');
    
    // Add BOM for Excel UTF-8 compatibility
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // Add report header
    fputcsv($output, [SITE_NAME . ' - ' . ucfirst($report_type) . ' Report']);
    fputcsv($output, ['Date Range: ' . $date_from . ' to ' . $date_to]);
    fputcsv($output, ['Generated: ' . date('Y-m-d H:i:s')]);
    fputcsv($output, []); // Empty row
    
    // Column headers
    fputcsv($output, $headers);
    
    // Data rows
    while ($row = $result->fetch_assoc()) {
        $values = array_values($row);
        // Format currency values
        foreach ($values as &$val) {
            if (is_numeric($val) && strpos($val, '.') !== false) {
                $val = number_format((float)$val, 2);
            }
        }
        fputcsv($output, $values);
    }
    
    fclose($output);
    exit();
    
} else {
    // Return JSON for other formats or AJAX requests
    header('Content-Type: application/json');
    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
    echo json_encode([
        'success' => true,
        'report_type' => $report_type,
        'date_from' => $date_from,
        'date_to' => $date_to,
        'data' => $data
    ]);
}
exit;
?>
