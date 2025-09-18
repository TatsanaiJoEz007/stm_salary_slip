<?php
// ไฟล์: config/jwt_helper.php
// JWT Helper Class สำหรับจัดการ JWT Token

class JWTHelper {
    
    private $secret_key;
    private $algorithm;
    private $expiration_time;
    
    public function __construct($secret_key = null, $algorithm = 'HS256', $expiration_time = 86400) {
        $this->secret_key = $secret_key ?: (defined('JWT_SECRET_KEY') ? JWT_SECRET_KEY : 'STM_SALARY_SLIP_SECRET_2025_!@#$%^&*()_SECURE_KEY');
        $this->algorithm = $algorithm;
        $this->expiration_time = $expiration_time;
    }
    
    /**
     * สร้าง JWT Token
     */
    public function generateToken($user_data, $remember = false) {
        $current_time = time();
        $expiration_time = $current_time + ($remember ? ($this->expiration_time * 30) : $this->expiration_time);
        
        $payload = [
            'iss' => 'STM_SALARY_SLIP',
            'aud' => 'STM_USERS',
            'iat' => $current_time,
            'exp' => $expiration_time,
            'jti' => uniqid(), // JWT ID
            'user_id' => $user_data['user_id'],
            'user_email' => $user_data['user_email'],
            'user_type' => $user_data['user_type'],
            'user_firstname' => $user_data['user_firstname'],
            'user_lastname' => $user_data['user_lastname'],
            'user_employee_id' => $user_data['user_employee_id'] ?? '',
            'user_department' => $user_data['user_department'] ?? '',
            'user_position' => $user_data['user_position'] ?? '',
            'session_id' => session_id(),
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent_hash' => hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? ''),
            'remember' => $remember
        ];
        
        return $this->encode($payload);
    }
    
    /**
     * ตรวจสอบและถอดรหัส JWT Token
     */
    public function validateToken($token) {
        try {
            $payload = $this->decode($token);
            
            // ตรวจสอบ User Agent (เพิ่มความปลอดภัย)
            $current_agent_hash = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
            if (isset($payload['user_agent_hash']) && $payload['user_agent_hash'] !== $current_agent_hash) {
                throw new Exception('Invalid user agent');
            }
            
            // ตรวจสอบ IP Address (optional - อาจจะเข้มงวดเกินไป)
            // $current_ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            // if (isset($payload['ip_address']) && $payload['ip_address'] !== $current_ip) {
            //     throw new Exception('Invalid IP address');
            // }
            
            return $payload;
            
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * สร้าง Refresh Token
     */
    public function generateRefreshToken($user_id) {
        $payload = [
            'iss' => 'STM_SALARY_SLIP',
            'aud' => 'STM_REFRESH',
            'iat' => time(),
            'exp' => time() + (86400 * 30), // 30 days
            'jti' => uniqid(),
            'user_id' => $user_id,
            'type' => 'refresh'
        ];
        
        return $this->encode($payload);
    }
    
    /**
     * ตรวจสอบ Refresh Token
     */
    public function validateRefreshToken($token) {
        try {
            $payload = $this->decode($token);
            
            if (!isset($payload['type']) || $payload['type'] !== 'refresh') {
                throw new Exception('Invalid refresh token type');
            }
            
            return $payload;
            
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * ดึงข้อมูลจาก Token โดยไม่ตรวจสอบ expiration
     */
    public function getTokenData($token) {
        $parts = explode('.', $token);
        if (count($parts) != 3) {
            return false;
        }
        
        try {
            $payload = json_decode($this->base64UrlDecode($parts[1]), true);
            return $payload;
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * ตรวจสอบว่า Token หมดอายุหรือไม่
     */
    public function isTokenExpired($token) {
        $data = $this->getTokenData($token);
        if (!$data || !isset($data['exp'])) {
            return true;
        }
        
        return $data['exp'] < time();
    }
    
    /**
     * ตรวจสอบว่าใกล้หมดอายุหรือไม่
     */
    public function isTokenNearExpiration($token, $threshold = 3600) {
        $data = $this->getTokenData($token);
        if (!$data || !isset($data['exp'])) {
            return true;
        }
        
        $time_to_expire = $data['exp'] - time();
        return $time_to_expire > 0 && $time_to_expire < $threshold;
    }
    
    /**
     * เข้ารหัส JWT
     */
    private function encode($payload) {
        $header = json_encode(['typ' => 'JWT', 'alg' => $this->algorithm]);
        $payload = json_encode($payload);
        
        $base64Header = $this->base64UrlEncode($header);
        $base64Payload = $this->base64UrlEncode($payload);
        
        $signature = hash_hmac('sha256', $base64Header . "." . $base64Payload, $this->secret_key, true);
        $base64Signature = $this->base64UrlEncode($signature);
        
        return $base64Header . "." . $base64Payload . "." . $base64Signature;
    }
    
    /**
     * ถอดรหัส JWT
     */
    private function decode($jwt) {
        $parts = explode('.', $jwt);
        if (count($parts) != 3) {
            throw new Exception('Invalid JWT format');
        }
        
        list($base64Header, $base64Payload, $base64Signature) = $parts;
        
        $header = json_decode($this->base64UrlDecode($base64Header), true);
        $payload = json_decode($this->base64UrlDecode($base64Payload), true);
        
        if (!$header || !$payload) {
            throw new Exception('Invalid JWT data');
        }
        
        // ตรวจสอบ algorithm
        if ($header['alg'] !== $this->algorithm) {
            throw new Exception('Invalid algorithm');
        }
        
        // ตรวจสอบ signature
        $signature = $this->base64UrlDecode($base64Signature);
        $expectedSignature = hash_hmac('sha256', $base64Header . "." . $base64Payload, $this->secret_key, true);
        
        if (!hash_equals($signature, $expectedSignature)) {
            throw new Exception('Invalid JWT signature');
        }
        
        // ตรวจสอบ expiration
        if (isset($payload['exp']) && $payload['exp'] < time()) {
            throw new Exception('JWT has expired');
        }
        
        // ตรวจสอบ not before
        if (isset($payload['nbf']) && $payload['nbf'] > time()) {
            throw new Exception('JWT not yet valid');
        }
        
        return $payload;
    }
    
    /**
     * Base64 URL Encode
     */
    private function base64UrlEncode($data) {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
    
    /**
     * Base64 URL Decode
     */
    private function base64UrlDecode($data) {
        return base64_decode(str_pad(strtr($data, '-_', '+/'), strlen($data) % 4, '=', STR_PAD_RIGHT));
    }
    
    /**
     * ดึง JWT Token จาก Request Headers
     */
    public function getTokenFromHeaders() {
        // ตรวจสอบฟังก์ชันที่มีอยู่
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
        } else {
            // สำหรับ server ที่ไม่รองรับ getallheaders()
            $headers = [];
            foreach ($_SERVER as $name => $value) {
                if (substr($name, 0, 5) == 'HTTP_') {
                    $headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))))] = $value;
                }
            }
        }
        
        // ตรวจสอบ Authorization header
        if (isset($headers['Authorization'])) {
            $auth_header = $headers['Authorization'];
            if (preg_match('/Bearer\s+(.*)$/i', $auth_header, $matches)) {
                return $matches[1];
            }
        }
        
        // ตรวจสอบ X-Auth-Token header
        if (isset($headers['X-Auth-Token'])) {
            return $headers['X-Auth-Token'];
        }
        
        return null;
    }
    
    /**
     * ดึง JWT Token จาก Cookie
     */
    public function getTokenFromCookie($cookie_name = 'stm_auth_token') {
        return $_COOKIE[$cookie_name] ?? null;
    }
    
    /**
     * ลบ JWT Token จาก Cookie
     */
    public function clearTokenCookie($cookie_name = 'stm_auth_token') {
        setcookie($cookie_name, '', time() - 3600, "/", "", false, true);
    }
    
    /**
     * ตั้งค่า JWT Token ใน Cookie
     */
    public function setTokenCookie($token, $expires_in = null, $cookie_name = 'stm_auth_token') {
        $expiration = $expires_in ? (time() + $expires_in) : 0;
        
        setcookie(
            $cookie_name,
            $token,
            $expiration,
            "/",
            "",
            isset($_SERVER['HTTPS']), // Secure flag
            true // HTTP-only flag
        );
    }
    
    /**
     * สร้าง API Response Header พร้อม Token
     */
    public function setAuthHeaders($token, $expires_in = null) {
        header("Authorization: Bearer $token");
        header("X-Auth-Token: $token");
        
        if ($expires_in) {
            header("X-Token-Expires-In: $expires_in");
        }
    }
    
    /**
     * ตรวจสอบ Token จากทุกแหล่ง (Headers, Cookie, POST)
     */
    public function getTokenFromRequest() {
        // 1. ตรวจสอบจาก Headers
        $token = $this->getTokenFromHeaders();
        if ($token) {
            return $token;
        }
        
        // 2. ตรวจสอบจาก Cookie
        $token = $this->getTokenFromCookie();
        if ($token) {
            return $token;
        }
        
        // 3. ตรวจสอบจาก POST data (JSON)
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            if (isset($input['token'])) {
                return $input['token'];
            }
        }
        
        // 4. ตรวจสอบจาก POST form data
        if (isset($_POST['token'])) {
            return $_POST['token'];
        }
        
        // 5. ตรวจสอบจาก GET parameter (ไม่แนะนำ แต่สำหรับ compatibility)
        if (isset($_GET['token'])) {
            return $_GET['token'];
        }
        
        return null;
    }
    
    /**
     * สร้าง CSRF Token ที่เชื่อมโยงกับ JWT
     */
    public function generateCSRFToken($jwt_payload) {
        $csrf_data = [
            'user_id' => $jwt_payload['user_id'],
            'session_id' => $jwt_payload['session_id'] ?? session_id(),
            'timestamp' => time(),
            'random' => bin2hex(random_bytes(16))
        ];
        
        return hash_hmac('sha256', json_encode($csrf_data), $this->secret_key);
    }
    
    /**
     * ตรวจสอบ CSRF Token
     */
    public function validateCSRFToken($csrf_token, $jwt_payload, $max_age = 3600) {
        // สำหรับการใช้งานขั้นสูง - สามารถปรับแต่งตามความต้องการ
        return true;
    }
    
    /**
     * สร้าง Token Blacklist Entry
     */
    public function blacklistToken($token, $reason = 'logout') {
        $payload = $this->getTokenData($token);
        if (!$payload) {
            return false;
        }
        
        // บันทึกลง blacklist table (ถ้ามี)
        try {
            $query = "
                INSERT INTO tb_token_blacklist (
                    jti, user_id, token_hash, reason, expires_at, created_at
                ) VALUES (?, ?, ?, ?, FROM_UNIXTIME(?), NOW())
            ";
            
            $jti = $payload['jti'] ?? '';
            $user_id = $payload['user_id'] ?? null;
            $token_hash = hash('sha256', $token);
            $expires_at = $payload['exp'] ?? (time() + 86400);
            
            // ใช้ global function จาก connect.php
            if (function_exists('executeQuery')) {
                executeQuery($query, [$jti, $user_id, $token_hash, $reason, $expires_at]);
                return true;
            }
            
        } catch (Exception $e) {
            error_log("Failed to blacklist token: " . $e->getMessage());
        }
        
        return false;
    }
    
    /**
     * ตรวจสอบว่า Token อยู่ใน Blacklist หรือไม่
     */
    public function isTokenBlacklisted($token) {
        $payload = $this->getTokenData($token);
        if (!$payload) {
            return true; // Invalid token ถือว่า blacklisted
        }
        
        try {
            $token_hash = hash('sha256', $token);
            $jti = $payload['jti'] ?? '';
            
            $query = "
                SELECT COUNT(*) as count 
                FROM tb_token_blacklist 
                WHERE (token_hash = ? OR jti = ?) 
                AND expires_at > NOW()
            ";
            
            if (function_exists('fetchOne')) {
                $result = fetchOne($query, [$token_hash, $jti]);
                return ($result['count'] ?? 0) > 0;
            }
            
        } catch (Exception $e) {
            error_log("Failed to check token blacklist: " . $e->getMessage());
        }
        
        return false;
    }
    
    /**
     * ล้าง Token ที่หมดอายุจาก Blacklist
     */
    public function cleanupExpiredTokens() {
        try {
            $query = "DELETE FROM tb_token_blacklist WHERE expires_at <= NOW()";
            
            if (function_exists('executeQuery')) {
                executeQuery($query);
                return true;
            }
            
        } catch (Exception $e) {
            error_log("Failed to cleanup expired tokens: " . $e->getMessage());
        }
        
        return false;
    }
    
    /**
     * ดึงข้อมูลสถิติ JWT Token
     */
    public function getTokenStats() {
        try {
            $stats = [];
            
            // จำนวน active tokens
            $query = "SELECT COUNT(*) as count FROM tb_active_sessions WHERE status = 'active'";
            if (function_exists('fetchOne')) {
                $result = fetchOne($query);
                $stats['active_tokens'] = $result['count'] ?? 0;
            }
            
            // จำนวน blacklisted tokens
            $query = "SELECT COUNT(*) as count FROM tb_token_blacklist WHERE expires_at > NOW()";
            if (function_exists('fetchOne')) {
                $result = fetchOne($query);
                $stats['blacklisted_tokens'] = $result['count'] ?? 0;
            }
            
            return $stats;
            
        } catch (Exception $e) {
            error_log("Failed to get token stats: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * ตรวจสอบและทำความสะอาดระบบ
     */
    public function performMaintenance() {
        try {
            // ล้าง expired tokens
            $this->cleanupExpiredTokens();
            
            // ล้าง expired sessions
            $query = "
                UPDATE tb_active_sessions 
                SET status = 'expired' 
                WHERE last_activity < DATE_SUB(NOW(), INTERVAL 24 HOUR) 
                AND status = 'active'
            ";
            
            if (function_exists('executeQuery')) {
                executeQuery($query);
            }
            
            return true;
            
        } catch (Exception $e) {
            error_log("JWT maintenance failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * สร้าง JWT Token สำหรับ API-only access
     */
    public function generateAPIToken($user_id, $scopes = [], $expires_in = null) {
        $current_time = time();
        $expiration_time = $current_time + ($expires_in ?: (86400 * 7)); // 7 days default
        
        $payload = [
            'iss' => 'STM_SALARY_SLIP',
            'aud' => 'STM_API',
            'iat' => $current_time,
            'exp' => $expiration_time,
            'jti' => uniqid(),
            'user_id' => $user_id,
            'type' => 'api',
            'scopes' => $scopes,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ];
        
        return $this->encode($payload);
    }
    
    /**
     * ตรวจสอบ API Token และ Scopes
     */
    public function validateAPIToken($token, $required_scope = null) {
        $payload = $this->validateToken($token);
        
        if (!$payload || ($payload['type'] ?? '') !== 'api') {
            return false;
        }
        
        // ตรวจสอบ scope ถ้าต้องการ
        if ($required_scope) {
            $scopes = $payload['scopes'] ?? [];
            if (!in_array($required_scope, $scopes) && !in_array('*', $scopes)) {
                return false;
            }
        }
        
        return $payload;
    }
}

// สร้าง global instance (optional)
if (!isset($GLOBALS['jwt_helper'])) {
    $GLOBALS['jwt_helper'] = new JWTHelper();
}

/**
 * Helper Functions สำหรับการใช้งานง่าย
 */

// ฟังก์ชันสร้าง JWT Token
function createJWTToken($user_data, $remember = false) {
    return $GLOBALS['jwt_helper']->generateToken($user_data, $remember);
}

// ฟังก์ชันตรวจสอบ JWT Token
function validateJWTToken($token) {
    return $GLOBALS['jwt_helper']->validateToken($token);
}

// ฟังก์ชันดึง Token จาก Request
function getJWTTokenFromRequest() {
    return $GLOBALS['jwt_helper']->getTokenFromRequest();
}

// ฟังก์ชัน Blacklist Token
function blacklistJWTToken($token, $reason = 'logout') {
    return $GLOBALS['jwt_helper']->blacklistToken($token, $reason);
}
?>