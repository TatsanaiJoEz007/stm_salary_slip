<?php
// ไฟล์: function/fx_login.php
// เวอร์ชันง่ายของ login (allow user_type = 0)

ob_start();
error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json; charset=utf-8');
require_once('../config/connect.php');
session_start();

// ===== Simple JWT class =====
class SimpleJWT {
    public static function encode($payload, $key) {
        $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
        $payload = json_encode($payload);

        $base64Header = rtrim(strtr(base64_encode($header), '+/', '-_'), '=');
        $base64Payload = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');

        $signature = hash_hmac('sha256', $base64Header . "." . $base64Payload, $key, true);
        $base64Signature = rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');

        return $base64Header . "." . $base64Payload . "." . $base64Signature;
    }
}

// ===== Input =====
$input = json_decode(file_get_contents('php://input'), true);

$response = [
    'success'    => false,
    'message'    => '',
    'redirect'   => '',
    'token'      => '',
    'user'       => [],
    'expires_in' => 0
];

try {
    // Validate input
    if (!isset($input['login']) || (int)$input['login'] !== 1) {
        throw new Exception('Invalid request');
    }
    if (!isset($input['user_email']) || !isset($input['user_pass'])) {
        throw new Exception('กรุณากรอกข้อมูลให้ครบถ้วน');
    }

    $user_email = trim($input['user_email']);
    $user_pass  = (string)$input['user_pass'];
    $remember   = !empty($input['remember']);

    if (!filter_var($user_email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('รูปแบบอีเมลไม่ถูกต้อง');
    }

    // ===== Find user =====
    $stmt = $conn->prepare("
        SELECT user_id, user_firstname, user_lastname, user_email, user_pass,
               user_status, user_type , user_profile_image
        FROM tb_user
        WHERE user_email = ?
        LIMIT 1
    ");
    $stmt->bind_param("s", $user_email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows === 1) {
        $user = $result->fetch_assoc();

        if (password_verify($user_pass, $user['user_pass'])) {
            if ((int)$user['user_status'] == 0) {
                throw new Exception('บัญชีนี้ถูกปิดการใช้งาน');
            }

            // ===== JWT =====
            // ต้องมีใน connect.php:
            // define('JWT_SECRET_KEY', 'your-strong-secret');
            // define('JWT_EXPIRATION_TIME', 60*60*8); // 8 ชม.
            $current_time    = time();
            $expiration_time = $current_time + (int)JWT_EXPIRATION_TIME;

            $jwt_payload = [
                'user_id'    => (int)$user['user_id'],
                'user_email' => $user['user_email'],
                'user_type'  => (int)$user['user_type'],
                'exp'        => $expiration_time
            ];
            $jwt_token = SimpleJWT::encode($jwt_payload, JWT_SECRET_KEY);

            // ===== Session =====
            session_regenerate_id(true);
            $_SESSION['login']          = true;
            $_SESSION['user_id']        = (int)$user['user_id'];
            $_SESSION['user_firstname'] = $user['user_firstname'];
            $_SESSION['user_lastname']  = $user['user_lastname'];
            $_SESSION['user_email']     = $user['user_email'];
            $_SESSION['user_type']      = (int)$user['user_type'];

            $_SESSION['user_profile_image'] = $user['user_profile_image'] ?? '';
            $_SESSION['jwt_token']      = $jwt_token;

            // Remember me cookie (ปรับ secure/httponly ตามสภาพแวดล้อมจริง)
            if ($remember) {
                setcookie('stm_auth_token', $jwt_token, $expiration_time, "/", "", false, true);
            }

            // ===== Redirect by role =====
            switch ((int)$user['user_type']) {
                case 9999: // admin
                    $redirect_path   = '../admin/dashboard';
                    $success_message = 'เข้าสู่ระบบสำเร็จ! ยินดีต้อนรับ ผู้ดูแลระบบ';
                    break;
                case 999: // superadmin
                    $redirect_path   = '../admin/dashboard';
                    $success_message = 'เข้าสู่ระบบสำเร็จ! ยินดีต้อนรับ ผู้ดูแลระบบ';
                    break;
                case 1:   // employee
                case 1:   // <-- allow type 0 เข้าเหมือน employee
                    $redirect_path   = '../admin/dashboard';
                    $success_message = 'เข้าสู่ระบบสำเร็จ! ยินดีต้อนรับ';
                    break;
                default:
                    throw new Exception('ประเภทผู้ใช้งานไม่ถูกต้อง');
            }

            // ===== Success response =====
            $response['success']    = true;
            $response['message']    = $success_message;
            $response['redirect']   = $redirect_path;
            $response['token']      = $jwt_token;
            $response['expires_in'] = $expiration_time - $current_time;
            $response['user'] = [
                'id'          => (int)$user['user_id'],
                'name'        => $user['user_firstname'] . ' ' . $user['user_lastname'],
                'email'       => $user['user_email'],
                'type'        => (int)$user['user_type'],
                'employee_id' => $user['user_employee_id'],
                'department'  => $user['user_department'],
                'position'    => $user['user_position']
            ];
        } else {
            throw new Exception('อีเมลหรือรหัสผ่านไม่ถูกต้อง');
        }
    } else {
        throw new Exception('อีเมลหรือรหัสผ่านไม่ถูกต้อง');
    }

    if ($stmt) { $stmt->close(); }

} catch (Exception $e) {
    $response['message'] = $e->getMessage();
}

// ===== Output =====
ob_clean();
echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
