<?php
// function/fx_logout.php
// ออกจากระบบ + บันทึกกิจกรรม logout

session_start();
require_once('../config/connect.php'); // ต้องมี $conn (mysqli)

// ===== Helper: Add Activity Log =====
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

// ===== Log การออกจากระบบ =====
if (isset($_SESSION['user_id'])) {
    add_activity_log($conn, [
        'action'      => 'logout',
        'entity_type' => 'user',
        'entity_id'   => (int)$_SESSION['user_id'],
        'details'     => [
            'email'     => $_SESSION['user_email']     ?? null,
            'user_type' => $_SESSION['user_type']      ?? null,
            'name'      => ($_SESSION['user_firstname'] ?? '') . ' ' . ($_SESSION['user_lastname'] ?? '')
        ]
    ]);
}

// ===== เคลียร์และปิดเซสชัน =====
$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"], $params["secure"], $params["httponly"]
    );
}
session_unset();
session_destroy();

// ===== กลับไปหน้า login พร้อม flag =====
header("Location: ../view/login");
exit;
