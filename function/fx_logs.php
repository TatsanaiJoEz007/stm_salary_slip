<?php
// ============================================================
// function/fx_logs.php
// ฟังก์ชันสำหรับบันทึกประวัติกิจกรรมผู้ใช้ลง tb_activity_logs
// ใช้ร่วมกับไฟล์ config/connect.php ที่กำหนด $conn (mysqli)
// ============================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * บันทึก Activity Log
 * @param mysqli $conn   การเชื่อมต่อฐานข้อมูล (จาก connect.php)
 * @param array  $data   ข้อมูลกิจกรรม เช่น:
 *   [
 *     'user_id'      => 8,
 *     'action'       => 'login',
 *     'entity_type'  => 'user',
 *     'entity_id'    => 8,
 *     'details'      => ['note'=>'เข้าสู่ระบบสำเร็จ'],
 *   ]
 * @return bool สำเร็จหรือไม่
 */
function add_activity_log(mysqli $conn, array $data): bool {
    try {
        $user_id   = $data['user_id']     ?? ($_SESSION['user_id'] ?? null);
        $sessionId = session_id();
        $action    = $data['action']      ?? '';
        $etype     = $data['entity_type'] ?? null;
        $eid       = $data['entity_id']   ?? null;

        // รองรับ array -> แปลงเป็น JSON
        $details   = $data['details'] ?? null;
        if (is_array($details)) {
            $details = json_encode($details, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        }

        $ip    = $data['ip_address'] ?? ($_SERVER['REMOTE_ADDR']       ?? null);
        $ua    = $data['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT']   ?? null);
        $ref   = $data['referrer']   ?? ($_SERVER['HTTP_REFERER']      ?? null);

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
