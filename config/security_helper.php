<?php
// ไฟล์: config/security_helper.php

class SecurityHelper {
    private $conn;
    
    public function __construct($connection) {
        $this->conn = $connection;
    }
    
    /**
     * ตรวจสอบการเข้าสู่ระบบ
     */
    public function checkLogin() {
        if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
            return false;
        }
        
        // ตรวจสอบว่า session ยังไม่หมดอายุ
        if (isset($_SESSION['last_activity'])) {
            $session_timeout = 1440; // 24 ชั่วโมงเป็นนาที
            if ((time() - $_SESSION['last_activity']) > ($session_timeout * 60)) {
                $this->logout();
                return false;
            }
        }
        
        // อัปเดต last activity
        $_SESSION['last_activity'] = time();
        
        return true;
    }
    
    /**
     * ตรวจสอบสิทธิ์การเข้าถึง
     */
    public function checkPermission($required_user_type = null) {
        if (!$this->checkLogin()) {
            return false;
        }
        
        if ($required_user_type !== null) {
            if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] < $required_user_type) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * ออกจากระบบ
     */
    public function logout() {
        if (isset($_SESSION['user_id'])) {
            $this->logActivity($_SESSION['user_id'], 'logout', 'user_logout', 'User logged out');
            
            // อัปเดต active session
            if (session_id()) {
                $this->manageSession('DELETE', session_id(), $_SESSION['user_id']);
            }
        }
        
        // ลบ remember token
        if (isset($_COOKIE['remember_token'])) {
            setcookie('remember_token', '', time() - 3600, "/");
            if (isset($_SESSION['user_id'])) {
                $stmt = $this->conn->prepare("UPDATE tb_user SET remember_token = NULL WHERE user_id = ?");
                $stmt->bind_param("i", $_SESSION['user_id']);
                $stmt->execute();
                $stmt->close();
            }
        }
        
        // ทำลาย session
        session_unset();
        session_destroy();
        
        // สร้าง session ใหม่เพื่อป้องกัน session fixation
        session_start();
        session_regenerate_id(true);
    }
    
    /**
     * ตรวจสอบ Remember Token
     */
    public function checkRememberToken() {
        if (isset($_COOKIE['remember_token']) && !$this->checkLogin()) {
            $token = $_COOKIE['remember_token'];
            
            $stmt = $this->conn->prepare("
                SELECT user_id, user_firstname, user_lastname, user_email, 
                       user_type, user_status, user_employee_id, user_department, user_position
                FROM tb_user 
                WHERE remember_token = ? AND user_status = 1
            ");
            $stmt->bind_param("s", $token);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                
                // สร้าง session ใหม่
                session_regenerate_id(true);
                $_SESSION['login'] = true;
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['user_firstname'] = $user['user_firstname'];
                $_SESSION['user_lastname'] = $user['user_lastname'];
                $_SESSION['user_email'] = $user['user_email'];
                $_SESSION['user_type'] = $user['user_type'];
                $_SESSION['user_employee_id'] = $user['user_employee_id'];
                $_SESSION['user_department'] = $user['user_department'];
                $_SESSION['user_position'] = $user['user_position'];
                $_SESSION['login_time'] = time();
                $_SESSION['last_activity'] = time();
                
                // บันทึก active session
                $this->manageSession('CREATE', session_id(), $user['user_id']);
                
                // Log auto login
                $this->logActivity($user['user_id'], 'login', 'auto_login', 'Auto login via remember token');
                
                return true;
            } else {
                // Token ไม่ถูกต้อง ลบออก
                setcookie('remember_token', '', time() - 3600, "/");
            }
            
            $stmt->close();
        }
        
        return false;
    }
    
    /**
     * บันทึก Log กิจกรรม
     */
    public function logActivity($user_id, $log_type, $log_action, $log_description, $status = 'success', $additional_data = null) {
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $session_id = session_id();
        $url = $_SERVER['REQUEST_URI'] ?? '';
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        
        try {
            $stmt = $this->conn->prepare("
                INSERT INTO tb_logs (
                    user_id, log_type, log_action, log_description,
                    log_ip_address, log_user_agent, log_session_id,
                    log_url, log_method, log_status, log_data
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $log_data_json = $additional_data ? json_encode($additional_data) : null;
            
            $stmt->bind_param("issssssssss", 
                $user_id, $log_type, $log_action, $log_description,
                $ip_address, $user_agent, $session_id, $url, $method, $status, $log_data_json
            );
            $stmt->execute();
            $stmt->close();
        } catch (Exception $e) {
            error_log("Failed to log activity: " . $e->getMessage());
        }
    }
    
    /**
     * จัดการ Active Session
     */
    public function manageSession($action, $session_id = '', $user_id = 0) {
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        try {
            if ($action === 'CREATE') {
                $stmt = $this->conn->prepare("
                    INSERT INTO tb_active_sessions (session_id, user_id, ip_address, user_agent, browser_name, os_name) 
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                
                $browser_info = $this->parseBrowserInfo($user_agent);
                $stmt->bind_param("sissss", $session_id, $user_id, $ip_address, $user_agent, 
                                 $browser_info['browser'], $browser_info['os']);
                $stmt->execute();
                $stmt->close();
                
            } elseif ($action === 'UPDATE') {
                $stmt = $this->conn->prepare("UPDATE tb_active_sessions SET last_activity = NOW() WHERE session_id = ?");
                $stmt->bind_param("s", $session_id);
                $stmt->execute();
                $stmt->close();
                
            } elseif ($action === 'DELETE') {
                $stmt = $this->conn->prepare("UPDATE tb_active_sessions SET status = 'logout' WHERE session_id = ?");
                $stmt->bind_param("s", $session_id);
                $stmt->execute();
                $stmt->close();
                
            } elseif ($action === 'CLEANUP') {
                $stmt = $this->conn->prepare("
                    UPDATE tb_active_sessions 
                    SET status = 'expired'
                    WHERE last_activity < DATE_SUB(NOW(), INTERVAL 24 HOUR)
                    AND status = 'active'
                ");
                $stmt->execute();
                $stmt->close();
            }
        } catch (Exception $e) {
            error_log("Failed to manage session: " . $e->getMessage());
        }
    }
    
    /**
     * แยกข้อมูล Browser และ OS
     */
    private function parseBrowserInfo($user_agent) {
        $browser = 'Unknown';
        $os = 'Unknown';
        
        // ตรวจสอบ Browser
        if (strpos($user_agent, 'Chrome') !== false) {
            $browser = 'Chrome';
        } elseif (strpos($user_agent, 'Firefox') !== false) {
            $browser = 'Firefox';
        } elseif (strpos($user_agent, 'Safari') !== false && strpos($user_agent, 'Chrome') === false) {
            $browser = 'Safari';
        } elseif (strpos($user_agent, 'Edge') !== false) {
            $browser = 'Edge';
        } elseif (strpos($user_agent, 'Opera') !== false) {
            $browser = 'Opera';
        }
        
        // ตรวจสอบ OS
        if (strpos($user_agent, 'Windows') !== false) {
            $os = 'Windows';
        } elseif (strpos($user_agent, 'Mac') !== false) {
            $os = 'macOS';
        } elseif (strpos($user_agent, 'Linux') !== false) {
            $os = 'Linux';
        } elseif (strpos($user_agent, 'Android') !== false) {
            $os = 'Android';
        } elseif (strpos($user_agent, 'iPhone') !== false || strpos($user_agent, 'iPad') !== false) {
            $os = 'iOS';
        }
        
        return ['browser' => $browser, 'os' => $os];
    }
    
    /**
     * ตรวจสอบ CSRF Token
     */
    public function generateCSRFToken() {
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    
    public function validateCSRFToken($token) {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
    
    /**
     * ฟังก์ชันป้องกัน XSS
     */
    public function cleanInput($data) {
        if (is_array($data)) {
            return array_map([$this, 'cleanInput'], $data);
        }
        return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
    }
    
    /**
     * ตรวจสอบความแรงของรหัสผ่าน
     */
    public function validatePasswordStrength($password) {
        $errors = [];
        
        if (strlen($password) < 8) {
            $errors[] = 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร';
        }
        
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = 'รหัสผ่านต้องมีตัวอักษรพิมพ์ใหญ่อย่างน้อย 1 ตัว';
        }
        
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = 'รหัสผ่านต้องมีตัวอักษรพิมพ์เล็กอย่างน้อย 1 ตัว';
        }
        
        if (!preg_match('/\d/', $password)) {
            $errors[] = 'รหัสผ่านต้องมีตัวเลขอย่างน้อย 1 ตัว';
        }
        
        if (!preg_match('/[^A-Za-z0-9]/', $password)) {
            $errors[] = 'รหัสผ่านต้องมีอักขระพิเศษอย่างน้อย 1 ตัว';
        }
        
        return $errors;
    }
    
    /**
     * ดูรายการ Active Sessions ของผู้ใช้
     */
    public function getUserActiveSessions($user_id) {
        $stmt = $this->conn->prepare("
            SELECT session_id, ip_address, browser_name, os_name, 
                   login_time, last_activity, 
                   CASE WHEN session_id = ? THEN 1 ELSE 0 END as is_current
            FROM tb_active_sessions 
            WHERE user_id = ? AND status = 'active'
            ORDER BY last_activity DESC
        ");
        
        $current_session = session_id();
        $stmt->bind_param("si", $current_session, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $sessions = [];
        while ($row = $result->fetch_assoc()) {
            $sessions[] = $row;
        }
        
        $stmt->close();
        return $sessions;
    }
    
    /**
     * ยกเลิก Session อื่น
     */
    public function terminateSession($session_id, $user_id) {
        // ตรวจสอบว่า session นี้เป็นของ user นี้จริง
        $stmt = $this->conn->prepare("
            SELECT session_id FROM tb_active_sessions 
            WHERE session_id = ? AND user_id = ? AND status = 'active'
        ");
        $stmt->bind_param("si", $session_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $this->manageSession('DELETE', $session_id, $user_id);
            $this->logActivity($user_id, 'security', 'session_terminated', "Session $session_id terminated by user");
            return true;
        }
        
        $stmt->close();
        return false;
    }
    
    /**
     * ยกเลิก Session อื่นทั้งหมด
     */
    public function terminateOtherSessions($user_id) {
        $current_session = session_id();
        
        $stmt = $this->conn->prepare("
            UPDATE tb_active_sessions 
            SET status = 'logout'
            WHERE user_id = ? AND session_id != ? AND status = 'active'
        ");
        $stmt->bind_param("is", $user_id, $current_session);
        $stmt->execute();
        $affected_rows = $stmt->affected_rows;
        $stmt->close();
        
        if ($affected_rows > 0) {
            $this->logActivity($user_id, 'security', 'other_sessions_terminated', "Terminated $affected_rows other sessions");
        }
        
        return $affected_rows;
    }
}

// ไฟล์: config/auth_middleware.php
// ใช้สำหรับตรวจสอบการเข้าสู่ระบบในทุกหน้า (รองรับ JWT)

require_once('connect.php');
require_once('security_helper.php');
require_once('jwt_middleware.php');

// เริ่ม session ถ้ายังไม่เริ่ม
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$security = new SecurityHelper($conn);
$jwt_middleware = new JWTMiddleware($conn);

// ตรวจสอบ JWT token หรือ remember token ก่อน
if (!$security->checkLogin()) {
    // ลองตรวจสอบ JWT token
    $jwt_middleware->validateRequest();
    
    // หรือตรวจสอบ remember token แบบเดิม
    if (!$security->checkLogin()) {
        $security->checkRememberToken();
    }
}

// รีเฟรช JWT token ถ้าใกล้หมดอายุ
$new_token = $jwt_middleware->refreshTokenIfNeeded();
if ($new_token) {
    // ส่ง header กลับไปให้ client อัปเดต token
    header("X-New-Auth-Token: $new_token");
}

// อัปเดต session activity
if (isset($_SESSION['user_id']) && session_id()) {
    $security->manageSession('UPDATE', session_id(), $_SESSION['user_id']);
}

/**
 * ฟังก์ชันตรวจสอบการเข้าสู่ระบบ (รองรับ JWT)
 * @param int $required_user_type ระดับสิทธิ์ที่ต้องการ (999=admin, 1=employee)
 * @param string $redirect_url หน้าที่จะ redirect หากไม่มีสิทธิ์
 */
function requireLogin($required_user_type = null, $redirect_url = '../view/login.php') {
    global $security, $jwt_middleware;
    
    // ตรวจสอบ session ปกติก่อน
    if ($security->checkPermission($required_user_type)) {
        return true;
    }
    
    // ถ้า session ไม่ผ่าน ลองตรวจสอบ JWT
    if ($jwt_middleware->validateRequest($required_user_type)) {
        return true;
    }
    
    // ถ้าเป็น AJAX request ให้ return JSON
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
        strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'กรุณาเข้าสู่ระบบก่อน',
            'redirect' => $redirect_url,
            'requires_auth' => true
        ]);
        exit;
    }
    
    // Redirect ปกติ
    header("Location: $redirect_url");
    exit;
}

/**
 * ฟังก์ชันดึงข้อมูลผู้ใช้ปัจจุบัน
 */
function getCurrentUser() {
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    
    return [
        'user_id' => $_SESSION['user_id'],
        'firstname' => $_SESSION['user_firstname'] ?? '',
        'lastname' => $_SESSION['user_lastname'] ?? '',
        'email' => $_SESSION['user_email'] ?? '',
        'type' => $_SESSION['user_type'] ?? 1,
        'employee_id' => $_SESSION['user_employee_id'] ?? '',
        'department' => $_SESSION['user_department'] ?? '',
        'position' => $_SESSION['user_position'] ?? '',
        'is_jwt_authenticated' => $_SESSION['jwt_authenticated'] ?? false
    ];
}

/**
 * ฟังก์ชันตรวจสอบสิทธิ์
 */
function hasPermission($required_user_type) {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] >= $required_user_type;
}

/**
 * ฟังก์ชันออกจากระบบ (รองรับ JWT)
 */
function logout() {
    global $security, $jwt_middleware;
    
    // ถ้ามี JWT ให้ใช้ JWT logout
    if (isset($_SESSION['jwt_authenticated']) && $_SESSION['jwt_authenticated']) {
        $jwt_middleware->logout();
    } else {
        $security->logout();
    }
}

/**
 * ฟังก์ชันตรวจสอบและรีเฟรช JWT Token
 */
function refreshJWTToken() {
    global $jwt_middleware;
    return $jwt_middleware->refreshTokenIfNeeded();
}

/**
 * ฟังก์ชันสำหรับ API endpoints ที่ต้องการ JWT
 */
function requireJWTAuth($required_user_type = null) {
    global $jwt_middleware;
    
    header('Content-Type: application/json');
    
    if (!$jwt_middleware->validateRequest($required_user_type)) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => 'Unauthorized - Invalid or expired token',
            'error_code' => 'JWT_AUTH_REQUIRED'
        ]);
        exit;
    }
    
    return true;
}
?>