<?php
/**
 * Galactic POS System - Database Handler
 * Singleton pattern for database connection management
 */

require_once 'config.php';

class Database {
    private static $instance = null;
    private $conn;
    private $queryCount = 0;
    
    private function __construct() {
        try {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            
            $this->conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
            
            if ($this->conn->connect_error) {
                throw new Exception("Connection failed: " . $this->conn->connect_error);
            }
            
            $this->conn->set_charset("utf8mb4");
            
            // Set SQL mode for stricter data validation
            $this->conn->query("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
            
        } catch (Exception $e) {
            error_log("Database connection error: " . $e->getMessage());
            die("Database connection error. Please check your configuration.");
        }
    }
    
    // Prevent cloning
    private function __clone() {}
    
    // Prevent unserialization
    public function __wakeup() {
        throw new Exception("Cannot unserialize singleton");
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new Database();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->conn;
    }
    
    public function query($sql) {
        $this->queryCount++;
        $result = $this->conn->query($sql);
        if ($result === false) {
            error_log("Query error: " . $this->conn->error . " | SQL: " . substr($sql, 0, 200));
        }
        return $result;
    }
    
    public function prepare($sql) {
        $stmt = $this->conn->prepare($sql);
        if ($stmt === false) {
            error_log("Prepare error: " . $this->conn->error . " | SQL: " . substr($sql, 0, 200));
        }
        return $stmt;
    }
    
    public function escape($value) {
        return $this->conn->real_escape_string($value);
    }
    
    public function lastInsertId() {
        return $this->conn->insert_id;
    }
    
    public function getError() {
        return $this->conn->error;
    }
    
    public function getErrorNo() {
        return $this->conn->errno;
    }
    
    public function affectedRows() {
        return $this->conn->affected_rows;
    }
    
    public function getQueryCount() {
        return $this->queryCount;
    }
    
    /**
     * Begin transaction
     */
    public function beginTransaction() {
        return $this->conn->begin_transaction();
    }
    
    /**
     * Commit transaction
     */
    public function commit() {
        return $this->conn->commit();
    }
    
    /**
     * Rollback transaction
     */
    public function rollback() {
        return $this->conn->rollback();
    }
    
    /**
     * Execute a prepared statement with parameters
     */
    public function executeQuery($sql, $types = '', $params = []) {
        $stmt = $this->prepare($sql);
        if ($stmt && !empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        if ($stmt) {
            $stmt->execute();
            return $stmt->get_result();
        }
        return false;
    }
    
    /**
     * Fetch single row
     */
    public function fetchOne($sql, $types = '', $params = []) {
        $result = $this->executeQuery($sql, $types, $params);
        if ($result) {
            return $result->fetch_assoc();
        }
        return null;
    }
    
    /**
     * Fetch all rows
     */
    public function fetchAll($sql, $types = '', $params = []) {
        $result = $this->executeQuery($sql, $types, $params);
        if ($result) {
            return $result->fetch_all(MYSQLI_ASSOC);
        }
        return [];
    }
    
    /**
     * Close connection
     */
    public function close() {
        if ($this->conn) {
            $this->conn->close();
        }
    }
}
?>
