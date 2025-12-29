<?php
/**
 * Galactic POS System - Database Backup
 * Provides database backup and restore functionality
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';

$auth = new Auth();
$auth->requireAdmin();

$db = Database::getInstance()->getConnection();

$message = '';
$error = '';

// Handle backup download
if (isset($_GET['action']) && $_GET['action'] === 'download') {
    $tables = [];
    $result = $db->query("SHOW TABLES");
    while ($row = $result->fetch_row()) {
        $tables[] = $row[0];
    }
    
    $backup = "-- " . SITE_NAME . " Database Backup\n";
    $backup .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
    $backup .= "-- Database: " . DB_NAME . "\n\n";
    $backup .= "SET FOREIGN_KEY_CHECKS=0;\n\n";
    
    foreach ($tables as $table) {
        // Get create table statement
        $createResult = $db->query("SHOW CREATE TABLE `$table`");
        $createRow = $createResult->fetch_row();
        
        $backup .= "-- Table structure for `$table`\n";
        $backup .= "DROP TABLE IF EXISTS `$table`;\n";
        $backup .= $createRow[1] . ";\n\n";
        
        // Get data
        $dataResult = $db->query("SELECT * FROM `$table`");
        $numFields = $dataResult->field_count;
        
        if ($dataResult->num_rows > 0) {
            $backup .= "-- Data for `$table`\n";
            
            while ($row = $dataResult->fetch_row()) {
                $backup .= "INSERT INTO `$table` VALUES(";
                for ($j = 0; $j < $numFields; $j++) {
                    if (isset($row[$j])) {
                        $row[$j] = addslashes($row[$j]);
                        $row[$j] = str_replace("\n", "\\n", $row[$j]);
                        $backup .= '"' . $row[$j] . '"';
                    } else {
                        $backup .= 'NULL';
                    }
                    if ($j < ($numFields - 1)) {
                        $backup .= ',';
                    }
                }
                $backup .= ");\n";
            }
            $backup .= "\n";
        }
    }
    
    $backup .= "SET FOREIGN_KEY_CHECKS=1;\n";
    
    // Download backup file
    $filename = DB_NAME . '_backup_' . date('Y-m-d_His') . '.sql';
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($backup));
    echo $backup;
    exit();
}

// Get database info
$db_size_result = $db->query("
    SELECT 
        SUM(data_length + index_length) as size,
        COUNT(*) as table_count
    FROM information_schema.tables 
    WHERE table_schema = '" . DB_NAME . "'
");
$db_info = $db_size_result->fetch_assoc();

// Get table info
$tables_info = $db->query("
    SELECT 
        table_name,
        table_rows,
        data_length,
        index_length,
        create_time,
        update_time
    FROM information_schema.tables 
    WHERE table_schema = '" . DB_NAME . "'
    ORDER BY table_name
");

$page_title = 'Database Backup - ' . SITE_NAME;
include '../includes/header.php';
include '../includes/admin-nav.php';
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-12">
            <h2 class="mb-0"><i class="bi bi-database me-2"></i>Database Backup</h2>
            <p class="text-muted">Manage database backups and restore points</p>
        </div>
    </div>
    
    <?php echo displayAlerts(); ?>
    
    <div class="row">
        <div class="col-md-8">
            <!-- Backup Actions -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-cloud-download me-2"></i>Backup Options</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="card bg-primary text-white h-100">
                                <div class="card-body text-center py-4">
                                    <i class="bi bi-download fs-1 mb-3 d-block"></i>
                                    <h5>Download SQL Backup</h5>
                                    <p class="small opacity-75">Download a complete SQL backup file of your database</p>
                                    <a href="?action=download" class="btn btn-light">
                                        <i class="bi bi-download me-1"></i>Download Backup
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card bg-secondary text-white h-100">
                                <div class="card-body text-center py-4">
                                    <i class="bi bi-box-arrow-up-right fs-1 mb-3 d-block"></i>
                                    <h5>phpMyAdmin</h5>
                                    <p class="small opacity-75">Use phpMyAdmin for advanced backup and restore options</p>
                                    <a href="http://localhost/phpmyadmin" target="_blank" class="btn btn-light">
                                        <i class="bi bi-box-arrow-up-right me-1"></i>Open phpMyAdmin
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Database Tables -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-table me-2"></i>Database Tables</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Table Name</th>
                                    <th>Rows</th>
                                    <th>Size</th>
                                    <th>Last Updated</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($table = $tables_info->fetch_assoc()): ?>
                                    <tr>
                                        <td>
                                            <i class="bi bi-table text-muted me-2"></i>
                                            <code><?php echo h($table['table_name']); ?></code>
                                        </td>
                                        <td><?php echo number_format($table['table_rows']); ?></td>
                                        <td><?php echo number_format(($table['data_length'] + $table['index_length']) / 1024, 2); ?> KB</td>
                                        <td><?php echo $table['update_time'] ? formatDateTime($table['update_time']) : 'N/A'; ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <!-- Database Info -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-info-circle me-2"></i>Database Info</h5>
                </div>
                <div class="card-body">
                    <ul class="list-unstyled mb-0">
                        <li class="d-flex justify-content-between py-2 border-bottom">
                            <span class="text-muted">Database Name</span>
                            <strong><?php echo DB_NAME; ?></strong>
                        </li>
                        <li class="d-flex justify-content-between py-2 border-bottom">
                            <span class="text-muted">Total Tables</span>
                            <strong><?php echo number_format($db_info['table_count']); ?></strong>
                        </li>
                        <li class="d-flex justify-content-between py-2 border-bottom">
                            <span class="text-muted">Total Size</span>
                            <strong><?php echo number_format($db_info['size'] / 1024 / 1024, 2); ?> MB</strong>
                        </li>
                        <li class="d-flex justify-content-between py-2">
                            <span class="text-muted">MySQL Server</span>
                            <strong><?php echo $db->server_info; ?></strong>
                        </li>
                    </ul>
                </div>
            </div>
            
            <!-- Backup Instructions -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-warning bg-opacity-25">
                    <h5 class="mb-0 text-warning"><i class="bi bi-lightbulb me-2"></i>Backup Tips</h5>
                </div>
                <div class="card-body">
                    <ul class="small mb-0">
                        <li class="mb-2">Create regular backups to prevent data loss</li>
                        <li class="mb-2">Store backups in multiple locations</li>
                        <li class="mb-2">Test your backups periodically by restoring to a test environment</li>
                        <li class="mb-2">Before major updates, always create a backup</li>
                        <li>Keep at least the last 7 days of backups</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
