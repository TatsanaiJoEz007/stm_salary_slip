<?php
// ไฟล์: config/connect.php
// การเชื่อมต่อฐานข้อมูล MySQL พร้อมรองรับ JWT

// ป้องกันการเรียกไฟล์โดยตรง
if (!defined('SECURE_ACCESS')) {
    define('SECURE_ACCESS', true);
}

// ข้อมูลการเชื่อมต่อฐานข้อมูล
define('DB_HOST', 'localhost');
define('DB_USERNAME', 'root');
define('DB_PASSWORD', '');
define('DB_NAME', 'stm_salary_slip');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', 'utf8mb4_general_ci');

// JWT Configuration
define('JWT_SECRET_KEY', 'STM_SALARY_SLIP_SECRET_2025_!@#$%^&*()_SECURE_KEY');
define('JWT_ALGORITHM', 'HS256');
define('JWT_EXPIRATION_TIME', 86400); // 24 hours in seconds

// ตั้งค่าระบบ
define('DEVELOPMENT', false); // เปลี่ยนเป็น true ในการพัฒนา
define('ENABLE_QUERY_LOG', false); // เปิดใช้การ log query

// ตั้งค่า timezone
date_default_timezone_set('Asia/Bangkok');

// ตั้งค่า error reporting
if (DEVELOPMENT) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// Global connection variable
$conn = null;

try {
    // สร้างการเชื่อมต่อ MySQLi
    $conn = new mysqli(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_NAME);
    
    // ตรวจสอบการเชื่อมต่อ
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    
    // ตั้งค่า charset
    if (!$conn->set_charset(DB_CHARSET)) {
        throw new Exception("Error loading character set " . DB_CHARSET . ": " . $conn->error);
    }
    
    // ตั้งค่า SQL mode สำหรับความเข้ากันได้
    $conn->query("SET sql_mode = ''");
    
    // ตั้งค่า timezone สำหรับ MySQL
    $conn->query("SET time_zone = '+07:00'");
    
    // ตั้งค่า session variables
    $conn->query("SET SESSION sql_mode = 'NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    
} catch (Exception $e) {
    // Log error
    error_log("Database connection error: " . $e->getMessage());
    
    // แสดงข้อความข้อผิดพลาดที่เหมาะสม
    if (DEVELOPMENT) {
        die("Database connection failed: " . $e->getMessage());
    } else {
        die("ขออภัย เกิดข้อผิดพลาดในการเชื่อมต่อฐานข้อมูล กรุณาลองใหม่อีกครั้งหรือติดต่อผู้ดูแลระบบ");
    }
}

/**
 * Database Helper Functions
 */

// ฟังก์ชันสำหรับป้องกัน SQL Injection
function sanitize_input($data) {
    global $conn;
    if ($conn === null) {
        throw new Exception("Database connection not established");
    }
    return mysqli_real_escape_string($conn, trim($data));
}

// ฟังก์ชันสำหรับ log queries (ถ้าเปิดใช้)
function logQuery($query, $params = [], $execution_time = 0) {
    if (ENABLE_QUERY_LOG) {
        $log_entry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'query' => $query,
            'params' => $params,
            'execution_time' => $execution_time . 'ms',
            'memory_usage' => memory_get_usage(true)
        ];
        error_log("SQL Query: " . json_encode($log_entry));
    }
}

// ฟังก์ชันสำหรับ execute prepared statement แบบง่าย
function executeQuery($query, $params = [], $types = '') {
    global $conn;
    
    if ($conn === null) {
        throw new Exception("Database connection not established");
    }
    
    $start_time = microtime(true);
    
    try {
        $stmt = $conn->prepare($query);
        
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        
        if (!empty($params)) {
            if (empty($types)) {
                // Auto-detect parameter types
                $types = '';
                foreach ($params as $param) {
                    if (is_int($param)) {
                        $types .= 'i';
                    } elseif (is_float($param)) {
                        $types .= 'd';
                    } elseif (is_null($param)) {
                        $types .= 's';
                    } else {
                        $types .= 's';
                    }
                }
            }
            $stmt->bind_param($types, ...$params);
        }
        
        if (!$stmt->execute()) {
            throw new Exception("Execute failed: " . $stmt->error);
        }
        
        // Log query execution
        $execution_time = round((microtime(true) - $start_time) * 1000, 2);
        logQuery($query, $params, $execution_time);
        
        return $stmt;
        
    } catch (Exception $e) {
        error_log("Query execution error: " . $e->getMessage() . " | Query: " . $query . " | Params: " . json_encode($params));
        throw $e;
    }
}

// ฟังก์ชันสำหรับดึงข้อมูลแถวเดียว
function fetchOne($query, $params = [], $types = '') {
    $stmt = executeQuery($query, $params, $types);
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();
    return $row;
}

// ฟังก์ชันสำหรับดึงข้อมูลหลายแถว
function fetchAll($query, $params = [], $types = '') {
    $stmt = executeQuery($query, $params, $types);
    $result = $stmt->get_result();
    $rows = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    $stmt->close();
    return $rows;
}

// ฟังก์ชันสำหรับ INSERT และ return ID
function insertAndGetId($query, $params = [], $types = '') {
    global $conn;
    $stmt = executeQuery($query, $params, $types);
    $id = $conn->insert_id;
    $stmt->close();
    return $id;
}

// ฟังก์ชันสำหรับนับจำนวนแถว
function countRows($query, $params = [], $types = '') {
    $stmt = executeQuery($query, $params, $types);
    $result = $stmt->get_result();
    $count = $result ? $result->num_rows : 0;
    $stmt->close();
    return $count;
}

// ฟังก์ชันสำหรับ UPDATE/DELETE และ return affected rows
function executeUpdate($query, $params = [], $types = '') {
    global $conn;
    $stmt = executeQuery($query, $params, $types);
    $affected_rows = $conn->affected_rows;
    $stmt->close();
    return $affected_rows;
}

/**
 * Transaction Helper Functions
 */

// เริ่ม transaction
function beginTransaction() {
    global $conn;
    if ($conn === null) {
        throw new Exception("Database connection not established");
    }
    return $conn->autocommit(false);
}

// Commit transaction
function commitTransaction() {
    global $conn;
    if ($conn === null) {
        throw new Exception("Database connection not established");
    }
    $result = $conn->commit();
    $conn->autocommit(true);
    return $result;
}

// Rollback transaction
function rollbackTransaction() {
    global $conn;
    if ($conn === null) {
        throw new Exception("Database connection not established");
    }
    $result = $conn->rollback();
    $conn->autocommit(true);
    return $result;
}

/**
 * Database Utility Functions
 */

// ตรวจสอบว่าตารางมีอยู่หรือไม่
function tableExists($table_name) {
    $query = "SHOW TABLES LIKE ?";
    $result = fetchOne($query, [$table_name]);
    return $result !== null;
}

// ตรวจสอบว่าคอลัมน์มีอยู่ในตารางหรือไม่
function columnExists($table_name, $column_name) {
    $query = "SHOW COLUMNS FROM `$table_name` LIKE ?";
    $result = fetchOne($query, [$column_name]);
    return $result !== null;
}

// ดึงข้อมูล schema ของตาราง
function getTableSchema($table_name) {
    $query = "DESCRIBE `$table_name`";
    return fetchAll($query);
}

// ทำความสะอาดข้อมูลสำหรับ output
function cleanOutput($data) {
    if (is_array($data)) {
        return array_map('cleanOutput', $data);
    }
    return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
}

/**
 * System Settings Functions
 */

// ดึงการตั้งค่าระบบ
function getSystemSetting($key, $default = null) {
    $query = "SELECT setting_value, setting_type FROM tb_system_settings WHERE setting_key = ?";
    $result = fetchOne($query, [$key]);
    
    if (!$result) {
        return $default;
    }
    
    $value = $result['setting_value'];
    $type = $result['setting_type'];
    
    // แปลงประเภทข้อมูล
    switch ($type) {
        case 'int':
            return (int)$value;
        case 'float':
            return (float)$value;
        case 'boolean':
            return (bool)$value;
        case 'json':
            return json_decode($value, true);
        default:
            return $value;
    }
}

// อัปเดตการตั้งค่าระบบ
function updateSystemSetting($key, $value, $type = 'string', $user_id = null) {
    try {
        // แปลงค่าตามประเภท
        switch ($type) {
            case 'json':
                $value = json_encode($value);
                break;
            case 'boolean':
                $value = $value ? '1' : '0';
                break;
            default:
                $value = (string)$value;
        }
        
        $query = "
            INSERT INTO tb_system_settings (setting_key, setting_value, setting_type, updated_by) 
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
            setting_value = VALUES(setting_value),
            setting_type = VALUES(setting_type),
            updated_by = VALUES(updated_by),
            updated_at = CURRENT_TIMESTAMP
        ";
        
        executeQuery($query, [$key, $value, $type, $user_id]);
        return true;
        
    } catch (Exception $e) {
        error_log("Failed to update system setting: " . $e->getMessage());
        return false;
    }
}

/**
 * Connection Management
 */

// ตรวจสอบการเชื่อมต่อ
function checkConnection() {
    global $conn;
    if ($conn === null) {
        return false;
    }
    return $conn->ping();
}

// เชื่อมต่อใหม่ถ้าหลุด
function reconnectIfNeeded() {
    global $conn;
    if (!checkConnection()) {
        try {
            $conn = new mysqli(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_NAME);
            if ($conn->connect_error) {
                throw new Exception("Reconnection failed: " . $conn->connect_error);
            }
            $conn->set_charset(DB_CHARSET);
            return true;
        } catch (Exception $e) {
            error_log("Database reconnection failed: " . $e->getMessage());
            return false;
        }
    }
    return true;
}

// ฟังก์ชันปิดการเชื่อมต่อ
function closeConnection() {
    global $conn;
    if ($conn && $conn instanceof mysqli) {
        $conn->close();
        $conn = null;
    }
}

// ดึงข้อมูลสถิติฐานข้อมูล
function getDatabaseStats() {
    try {
        $stats = [];
        
        // ขนาดฐานข้อมูล
        $query = "
            SELECT 
                ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS database_size_mb
            FROM information_schema.tables 
            WHERE table_schema = ?
        ";
        $result = fetchOne($query, [DB_NAME]);
        $stats['database_size_mb'] = $result['database_size_mb'] ?? 0;
        
        // จำนวนตาราง
        $query = "
            SELECT COUNT(*) as table_count 
            FROM information_schema.tables 
            WHERE table_schema = ?
        ";
        $result = fetchOne($query, [DB_NAME]);
        $stats['table_count'] = $result['table_count'] ?? 0;
        
        // จำนวน connection
        $query = "SHOW STATUS LIKE 'Threads_connected'";
        $result = fetchOne($query);
        $stats['active_connections'] = $result['Value'] ?? 0;
        
        return $stats;
        
    } catch (Exception $e) {
        error_log("Failed to get database stats: " . $e->getMessage());
        return [];
    }
}

// Register shutdown function to close connection
register_shutdown_function('closeConnection');

// ตั้งค่า error handler สำหรับ mysqli
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
?>