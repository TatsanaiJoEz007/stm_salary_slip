<?php
// ============================================================
// function/fx_login.php
// - Login API (JSON) + JWT + Remember Me
// - รองรับ user_type: 0,1,999,9999
// - บันทึกกิจกรรมลง tb_activity_logs (มีฟังก์ชัน add_activity_log ภายในไฟล์นี้)
// ============================================================

ob_start();
error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json; charset=utf-8');

require_once('../config/connect.php');   // ต้องมี $conn และ define JWT_SECRET_KEY, JWT_EXPIRATION_TIME
session_start();
mysqli_set_charset($conn, 'utf8mb4');

// ===== Helper: Add Activity Log (ภายในไฟล์นี้) =====
if (!function_exists('add_activity_log')) {
    function add_activity_log(mysqli $conn, array $data): bool {
        try {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }

            $user_id   = $data['user_id']     ?? ($_SESSION['user_id'] ?? null);
            $sessionId = session_id();
            $action    = trim((string)($data['action'] ?? ''));
            if ($action === '') { return false; }

            $etype   = $data['entity_type'] ?? null;
            $eid     = $data['entity_id']   ?? null;

            // details: array|string|null -> string(JSON)|null
            $details = $data['details'] ?? null;
            if (is_array($details)) {
                $details = json_encode($details, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            }

            $ip  = $data['ip_address'] ?? ($_SERVER['REMOTE_ADDR']     ?? null);
            $ua  = $data['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? null);
            $ref = $data['referrer']   ?? ($_SERVER['HTTP_REFERER']    ?? null);

            $sql = "INSERT INTO tb_activity_logs
                    (user_id, session_id, action, entity_type, entity_id, details_json, ip_address, user_agent, referrer)
                    VALUES (?,?,?,?,?,?,?,?,?)";
            $stmt = $conn->prepare($sql);
            if (!$stmt) { return false; }

            $stmt->bind_param(
                "isssissss",
                $user_id,
                $sessionId,
                $action,
                $etype,
                $eid,
                $details,
                $ip,
                $ua,
                $ref
            );

            $ok = $stmt->execute();
            $stmt->close();
            return $ok;
        } catch (Throwable $e) {
            error_log("add_activity_log error: ".$e->getMessage());
            return false;
        }
    }
}

// ===== Simple JWT (ภายในไฟล์นี้) =====
class SimpleJWT {
    public static function encode($payload, $key) {
        $header  = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
        $payload = json_encode($payload);

        $base64Header  = rtrim(strtr(base64_encode($header),  '+/', '-_'), '=');
        $base64Payload = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');

        $signature       = hash_hmac('sha256', $base64Header . "." . $base64Payload, $key, true);
        $base64Signature = rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');

        return $base64Header . "." . $base64Payload . "." . $base64Signature;
    }
}

// ===== Read JSON Input =====
$inputRaw = file_get_contents('php://input');
$input    = json_decode($inputRaw, true);

$response = [
    'success'    => false,
    'message'    => '',
    'redirect'   => '',
    'token'      => '',
    'user'       => [],
    'expires_in' => 0
];

try {
    // ---- Validate request ----
    if (!is_array($input) || !isset($input['login']) || (int)$input['login'] !== 1) {
        // log: invalid request
        add_activity_log($conn, [
            'action'  => 'login_invalid_request',
            'details' => ['reason' => 'login flag missing or invalid', 'payload' => $inputRaw]
        ]);
        throw new Exception('Invalid request');
    }

    if (!isset($input['user_email']) || !isset($input['user_pass'])) {
        add_activity_log($conn, [
            'action'  => 'login_failed',
            'details' => ['reason' => 'missing credentials']
        ]);
        throw new Exception('กรุณากรอกข้อมูลให้ครบถ้วน');
    }

    $user_email = trim((string)$input['user_email']);
    $user_pass  = (string)$input['user_pass'];
    $remember   = !empty($input['remember']);

    if (!filter_var($user_email, FILTER_VALIDATE_EMAIL)) {
        add_activity_log($conn, [
            'action'  => 'login_failed',
            'details' => ['reason' => 'invalid email format', 'email' => $user_email]
        ]);
        throw new Exception('รูปแบบอีเมลไม่ถูกต้อง');
    }

    // ---- Lookup user (ตัดคอลัมน์ที่ไม่มีออก) ----
    $stmt = $conn->prepare("
        SELECT user_id, user_firstname, user_lastname, user_email, user_pass,
               user_status, user_type, user_profile_image
        FROM tb_user
        WHERE user_email = ?
        LIMIT 1
    ");
    $stmt->bind_param("s", $user_email);
    $stmt->execute();
    $result = $stmt->get_result();

    if (!$result || $result->num_rows !== 1) {
        if ($stmt) { $stmt->close(); }
        add_activity_log($conn, [
            'action'  => 'login_failed',
            'details' => ['reason' => 'user not found', 'email' => $user_email]
        ]);
        throw new Exception('อีเมลหรือรหัสผ่านไม่ถูกต้อง');
    }

    $user = $result->fetch_assoc();
    $stmt->close();

    // ---- Verify password ----
    if (!password_verify($user_pass, $user['user_pass'])) {
        add_activity_log($conn, [
            'action'      => 'login_failed',
            'entity_type' => 'user',
            'entity_id'   => (int)$user['user_id'],
            'details'     => ['reason' => 'wrong password', 'email' => $user_email]
        ]);
        throw new Exception('อีเมลหรือรหัสผ่านไม่ถูกต้อง');
    }

    // ---- Check status ----
    if ((int)$user['user_status'] == 0) {
        add_activity_log($conn, [
            'action'      => 'login_disabled',
            'entity_type' => 'user',
            'entity_id'   => (int)$user['user_id'],
            'details'     => ['email' => $user_email]
        ]);
        throw new Exception('บัญชีนี้ถูกปิดการใช้งาน');
    }

    // ---- Role routing (allow 0,1,999,9999) ----
    $type = (int)$user['user_type'];
    if (!in_array($type, [0,1,999,9999], true)) {
        add_activity_log($conn, [
            'action'      => 'login_failed',
            'entity_type' => 'user',
            'entity_id'   => (int)$user['user_id'],
            'details'     => ['reason' => 'invalid user_type', 'user_type' => $type]
        ]);
        throw new Exception('ประเภทผู้ใช้งานไม่ถูกต้อง');
    }

    $redirect_path   = '../admin/dashboard';
    $success_message = in_array($type, [999,9999], true)
        ? 'เข้าสู่ระบบสำเร็จ! ยินดีต้อนรับ ผู้ดูแลระบบ'
        : 'เข้าสู่ระบบสำเร็จ! ยินดีต้อนรับ';

    // ---- JWT ----
    if (!defined('JWT_SECRET_KEY') || !defined('JWT_EXPIRATION_TIME')) {
        add_activity_log($conn, [
            'action'  => 'login_failed',
            'details' => ['reason' => 'JWT constants missing']
        ]);
        throw new Exception('การตั้งค่า JWT ไม่ถูกต้อง (ติดต่อผู้ดูแลระบบ)');
    }

    $now  = time();
    $exp  = $now + (int)JWT_EXPIRATION_TIME;

    $jwt_payload = [
        'user_id'    => (int)$user['user_id'],
        'user_email' => $user['user_email'],
        'user_type'  => $type,
        'exp'        => $exp
    ];
    $jwt_token = SimpleJWT::encode($jwt_payload, JWT_SECRET_KEY);

    // ---- Session ----
    session_regenerate_id(true);
    $_SESSION['login']              = true;
    $_SESSION['user_id']            = (int)$user['user_id'];
    $_SESSION['user_firstname']     = $user['user_firstname'];
    $_SESSION['user_lastname']      = $user['user_lastname'];
    $_SESSION['user_email']         = $user['user_email'];
    $_SESSION['user_type']          = $type;
    $_SESSION['user_profile_image'] = $user['user_profile_image'] ?? '';
    $_SESSION['jwt_token']          = $jwt_token;

    // ---- Remember me cookie (Secure/HttpOnly ปรับตามโปรดักชัน) ----
    if (!headers_sent() && $remember) {
        setcookie('stm_auth_token', $jwt_token, $exp, "/", "", false, true);
    }

    // ---- Log: success ----
    add_activity_log($conn, [
        'action'      => 'login_success',
        'entity_type' => 'user',
        'entity_id'   => (int)$user['user_id'],
        'details'     => [
            'email'     => $user['user_email'],
            'user_type' => $type,
            'remember'  => (bool)$remember
        ]
    ]);

    // ---- Response ----
    $response['success']    = true;
    $response['message']    = $success_message;
    $response['redirect']   = $redirect_path;
    $response['token']      = $jwt_token;
    $response['expires_in'] = $exp - $now;
    $response['user'] = [
        'id'          => (int)$user['user_id'],
        'name'        => trim(($user['user_firstname'] ?? '').' '.($user['user_lastname'] ?? '')),
        'email'       => $user['user_email'],
        'type'        => $type,

        // ตาราง tb_user ของคุณไม่มี 3 คอลัมน์ด้านล่างนี้
        // เพื่อความเข้ากันได้ เราจึงคืนค่าเป็น null ไปก่อน
        'employee_id' => null,
        'department'  => null,
        'position'    => null
    ];

} catch (Exception $e) {
    $response['success'] = false;
    $response['message'] = $e->getMessage();
}

// ===== Output =====
ob_clean();
echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
