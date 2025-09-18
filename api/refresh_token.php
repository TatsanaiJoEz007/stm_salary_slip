<?php
// ไฟล์: api/refresh_token.php
// API สำหรับรีเฟรช JWT Token

header('Content-Type: application/json');
require_once('../config/connect.php');
require_once('../config/jwt_helper.php');

// เริ่ม session
session_start();

$jwt_helper = new JWTHelper();

$response = [
    'success' => false,
    'message' => '',
    'token' => '',
    'expires_in' => 0,
    'user' => []
];

try {
    // รับ token จาก request
    $current_token = $jwt_helper->getTokenFromRequest();
    
    if (!$current_token) {
        $response['message'] = 'No token provided';
        http_response_code(401);
        echo json_encode($response);
        exit;
    }
    
    // ดึงข้อมูลจาก token ปัจจุบัน (ไม่สนใจ expiration)
    $token_data = $jwt_helper->getTokenData($current_token);
    
    if (!$token_data) {
        $response['message'] = 'Invalid token format';
        http_response_code(401);
        echo json_encode($response);
        exit;
    }
    
    // ตรวจสอบว่า token หมดอายุหรือไม่
    if (!$jwt_helper->isTokenExpired($current_token)) {
        // Token ยังไม่หมดอายุ ส่งกลับ token เดิม
        $response['success'] = true;
        $response['message'] = 'Token is still valid';
        $response['token'] = $current_token;
        $response['expires_in'] = $token_data['exp'] - time();
        echo json_encode($response);
        exit;
    }
    
    // ตรวจสอบว่า user ยังมีอยู่และ active
    $stmt = $conn->prepare("
        SELECT user_id, user_firstname, user_lastname, user_email, 
               user_type, user_status, user_employee_id, user_department, user_position
        FROM tb_user 
        WHERE user_id = ? AND user_status = 1
    ");
    
    $stmt->bind_param("i", $token_data['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows !== 1) {
        $response['message'] = 'User not found or inactive';
        http_response_code(401);
        echo json_encode($response);
        exit;
    }
    
    $user = $result->fetch_assoc();
    $stmt->close();
    
    // สร้าง token ใหม่
    $user_data = [
        'user_id' => $user['user_id'],
        'user_email' => $user['user_email'],
        'user_type' => $user['user_type'],
        'user_firstname' => $user['user_firstname'],
        'user_lastname' => $user['user_lastname'],
        'user_employee_id' => $user['user_employee_id'],
        'user_department' => $user['user_department'],
        'user_position' => $user['user_position']
    ];
    
    $remember = $token_data['remember'] ?? false;
    $new_token = $jwt_helper->generateToken($user_data, $remember);
    
    // อัปเดต cookie ถ้ามี
    if ($jwt_helper->getTokenFromCookie()) {
        $expires_in = $remember ? (86400 * 30) : 86400; // 30 days หรือ 1 day
        $jwt_helper->setTokenCookie($new_token, $expires_in);
    }
    
    // อัปเดต session ถ้ามี
    if (isset($_SESSION['user_id'])) {
        $_SESSION['jwt_token'] = $new_token;
        $_SESSION['last_activity'] = time();
    }
    
    // บันทึก log การรีเฟรช token
    $log_stmt = $conn->prepare("
        INSERT INTO tb_logs (
            user_id, log_type, log_action, log_description,
            log_ip_address, log_user_agent, log_session_id,
            log_url, log_method, log_status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $session_id = session_id();
    $url = $_SERVER['REQUEST_URI'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'POST';
    $log_type = 'auth';
    $log_action = 'token_refresh';
    $log_description = 'JWT token refreshed successfully';
    $log_status = 'success';
    
    $log_stmt->bind_param("isssssssss", 
        $user['user_id'], $log_type, $log_action, $log_description,
        $ip_address, $user_agent, $session_id, $url, $method, $log_status
    );
    $log_stmt->execute();
    $log_stmt->close();
    
    // ส่งข้อมูลกลับ
    $new_token_data = $jwt_helper->getTokenData($new_token);
    
    $response['success'] = true;
    $response['message'] = 'Token refreshed successfully';
    $response['token'] = $new_token;
    $response['expires_in'] = $new_token_data['exp'] - time();
    $response['user'] = [
        'id' => $user['user_id'],
        'name' => $user['user_firstname'] . ' ' . $user['user_lastname'],
        'email' => $user['user_email'],
        'type' => $user['user_type'],
        'employee_id' => $user['user_employee_id'],
        'department' => $user['user_department'],
        'position' => $user['user_position']
    ];
    
} catch (Exception $e) {
    $response['message'] = 'Internal server error';
    http_response_code(500);
    error_log("Token refresh error: " . $e->getMessage());
}

echo json_encode($response);
?>

<?php
// ไฟล์: api/validate_token.php
// API สำหรับตรวจสอบ JWT Token

header('Content-Type: application/json');
require_once('../config/connect.php');
require_once('../config/jwt_helper.php');

$jwt_helper = new JWTHelper();

$response = [
    'success' => false,
    'message' => '',
    'valid' => false,
    'user' => [],
    'expires_in' => 0
];

try {
    // รับ token จาก request
    $token = $jwt_helper->getTokenFromRequest();
    
    if (!$token) {
        $response['message'] = 'No token provided';
        echo json_encode($response);
        exit;
    }
    
    // ตรวจสอบ token
    $payload = $jwt_helper->validateToken($token);
    
    if (!$payload) {
        $response['message'] = 'Invalid or expired token';
        echo json_encode($response);
        exit;
    }
    
    // ตรวจสอบว่า user ยังมีอยู่และ active
    $stmt = $conn->prepare("
        SELECT user_id, user_firstname, user_lastname, user_email, 
               user_type, user_status, user_employee_id, user_department, user_position
        FROM tb_user 
        WHERE user_id = ? AND user_status = 1
    ");
    
    $stmt->bind_param("i", $payload['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows !== 1) {
        $response['message'] = 'User not found or inactive';
        echo json_encode($response);
        exit;
    }
    
    $user = $result->fetch_assoc();
    $stmt->close();
    
    $response['success'] = true;
    $response['valid'] = true;
    $response['message'] = 'Token is valid';
    $response['expires_in'] = $payload['exp'] - time();
    $response['user'] = [
        'id' => $user['user_id'],
        'name' => $user['user_firstname'] . ' ' . $user['user_lastname'],
        'email' => $user['user_email'],
        'type' => $user['user_type'],
        'employee_id' => $user['user_employee_id'],
        'department' => $user['user_department'],
        'position' => $user['user_position']
    ];
    
} catch (Exception $e) {
    $response['message'] = 'Internal server error';
    error_log("Token validation error: " . $e->getMessage());
}

echo json_encode($response);
?>

<?php
// ไฟล์: js/jwt_manager.js
// JavaScript สำหรับจัดการ JWT Token ในฝั่ง Client

class JWTManager {
    constructor() {
        this.tokenKey = 'stm_auth_token';
        this.userDataKey = 'stm_user_data';
        this.refreshThreshold = 3600; // 1 hour before expiration
        this.refreshInterval = null;
        
        this.init();
    }
    
    init() {
        // ตรวจสอบ token เมื่อโหลดหน้า
        this.validateCurrentToken();
        
        // ตั้งค่า auto refresh
        this.startAutoRefresh();
        
        // ฟัง event ก่อนปิดหน้า
        window.addEventListener('beforeunload', () => {
            this.stopAutoRefresh();
        });
    }
    
    // เก็บ token
    setToken(token, userData = null, expiresIn = null) {
        localStorage.setItem(this.tokenKey, token);
        
        if (userData) {
            localStorage.setItem(this.userDataKey, JSON.stringify(userData));
        }
        
        if (expiresIn) {
            const expirationTime = Date.now() + (expiresIn * 1000);
            localStorage.setItem(this.tokenKey + '_exp', expirationTime.toString());
        }
        
        this.startAutoRefresh();
    }
    
    // ดึง token
    getToken() {
        return localStorage.getItem(this.tokenKey);
    }
    
    // ดึงข้อมูลผู้ใช้
    getUserData() {
        const userData = localStorage.getItem(this.userDataKey);
        return userData ? JSON.parse(userData) : null;
    }
    
    // ลบ token
    clearToken() {
        localStorage.removeItem(this.tokenKey);
        localStorage.removeItem(this.userDataKey);
        localStorage.removeItem(this.tokenKey + '_exp');
        this.stopAutoRefresh();
    }
    
    // ตรวจสอบว่า token หมดอายุหรือไม่
    isTokenExpired() {
        const expiration = localStorage.getItem(this.tokenKey + '_exp');
        if (!expiration) return true;
        
        return Date.now() > parseInt(expiration);
    }
    
    // ตรวจสอบว่าใกล้หมดอายุหรือไม่
    isTokenNearExpiration() {
        const expiration = localStorage.getItem(this.tokenKey + '_exp');
        if (!expiration) return true;
        
        const timeToExpire = parseInt(expiration) - Date.now();
        return timeToExpire < (this.refreshThreshold * 1000);
    }
    
    // รีเฟรช token
    async refreshToken() {
        const token = this.getToken();
        if (!token) return false;
        
        try {
            const response = await fetch('../api/refresh_token.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${token}`,
                    'X-Auth-Token': token
                }
            });
            
            const data = await response.json();
            
            if (data.success && data.token) {
                this.setToken(data.token, data.user, data.expires_in);
                console.log('Token refreshed successfully');
                return true;
            } else {
                console.error('Token refresh failed:', data.message);
                this.handleTokenError();
                return false;
            }
            
        } catch (error) {
            console.error('Token refresh error:', error);
            this.handleTokenError();
            return false;
        }
    }
    
    // ตรวจสอบ token ปัจจุบัน
    async validateCurrentToken() {
        const token = this.getToken();
        if (!token) return false;
        
        try {
            const response = await fetch('../api/validate_token.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${token}`,
                    'X-Auth-Token': token
                }
            });
            
            const data = await response.json();
            
            if (data.success && data.valid) {
                // อัปเดตข้อมูลผู้ใช้
                if (data.user) {
                    localStorage.setItem(this.userDataKey, JSON.stringify(data.user));
                }
                
                // อัปเดตเวลาหมดอายุ
                if (data.expires_in) {
                    const expirationTime = Date.now() + (data.expires_in * 1000);
                    localStorage.setItem(this.tokenKey + '_exp', expirationTime.toString());
                }
                
                return true;
            } else {
                console.log('Token is invalid:', data.message);
                this.handleTokenError();
                return false;
            }
            
        } catch (error) {
            console.error('Token validation error:', error);
            return false;
        }
    }
    
    // เริ่ม auto refresh
    startAutoRefresh() {
        this.stopAutoRefresh(); // หยุดก่อนถ้ามี
        
        this.refreshInterval = setInterval(async () => {
            if (this.isTokenNearExpiration()) {
                await this.refreshToken();
            }
        }, 60000); // ตรวจสอบทุกนาที
    }
    
    // หยุด auto refresh
    stopAutoRefresh() {
        if (this.refreshInterval) {
            clearInterval(this.refreshInterval);
            this.refreshInterval = null;
        }
    }
    
    // จัดการกับ token error
    handleTokenError() {
        this.clearToken();
        
        // แสดง notification
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                title: 'เซสชันหมดอายุ',
                text: 'กรุณาเข้าสู่ระบบใหม่',
                icon: 'warning',
                confirmButtonText: 'ตกลง',
                allowOutsideClick: false
            }).then(() => {
                window.location.href = '../view/login.php';
            });
        } else {
            alert('เซสชันหมดอายุ กรุณาเข้าสู่ระบบใหม่');
            window.location.href = '../view/login.php';
        }
    }
    
    // สร้าง headers สำหรับ API call
    getAuthHeaders() {
        const token = this.getToken();
        return token ? {
            'Authorization': `Bearer ${token}`,
            'X-Auth-Token': token,
            'Content-Type': 'application/json'
        } : {
            'Content-Type': 'application/json'
        };
    }
    
    // ทำ API call พร้อม authentication
    async apiCall(url, options = {}) {
        const defaultOptions = {
            headers: this.getAuthHeaders()
        };
        
        const mergedOptions = {
            ...defaultOptions,
            ...options,
            headers: {
                ...defaultOptions.headers,
                ...(options.headers || {})
            }
        };
        
        try {
            const response = await fetch(url, mergedOptions);
            
            // ตรวจสอบ new token ใน response header
            const newToken = response.headers.get('X-New-Auth-Token');
            if (newToken) {
                // อัปเดต token ใหม่
                const userData = this.getUserData();
                this.setToken(newToken, userData);
                console.log('Token auto-refreshed');
            }
            
            return response;
            
        } catch (error) {
            console.error('API call error:', error);
            throw error;
        }
    }
}

// สร้าง instance global
window.jwtManager = new JWTManager();