<?php
/**
 * LOGS ตรวจสอบสลิปเงินเดือน
 * ใช้ร่วมกับฟังก์ชัน fetchOne(), fetchAll(), executeQuery() จาก config/connect.php
 */

if (!defined('SECURE_ACCESS')) define('SECURE_ACCESS', true);
require_once __DIR__ . '/../config/connect.php'; // path ตรงจากโฟลเดอร์ function


/**
 * ฟังก์ชันสำหรับเก็บ logs การตรวจสอบสลิปเงินเดือน (กรณีตรวจสอบสำเร็จ)
 * @param array $employee_data ข้อมูลพนักงานจากฐานข้อมูล (ต้องมี employee_code, employee_name, account_number)
 * @return bool
 */
function logSalarySlipCheck($employee_data) {
    global $conn;

    try {
        $ip_address = getUserIpAddress();
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';

        // ตรวจว่ามี log เดิมอยู่ไหม
        $check_query = "SELECT id, view_count FROM tb_logs_check_salary
                        WHERE employee_code = ? AND account_number = ?";
        $existing_log = fetchOne($check_query, [
            $employee_data['employee_code'],
            $employee_data['account_number'] ?? ''
        ], "ss");

        if ($existing_log) {
            $update_query = "UPDATE tb_logs_check_salary
                             SET view_count = view_count + 1,
                                 ip_address = ?,
                                 user_agent = ?,
                                 last_access_time = CURRENT_TIMESTAMP,
                                 updated_at = CURRENT_TIMESTAMP
                             WHERE id = ?";
            return executeQuery($update_query, [
                $ip_address, $user_agent, $existing_log['id']
            ], "ssi");
        } else {
            $insert_query = "INSERT INTO tb_logs_check_salary
                    (employee_code, employee_name, account_number, department,
                     company_name, unit_name, view_count, ip_address, user_agent,
                     first_access_time, last_access_time, created_at, updated_at)
                VALUES (?,?,?,?,?,?,1,?,?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)";
            return executeQuery($insert_query, [
                $employee_data['employee_code'],
                $employee_data['employee_name'],
                $employee_data['account_number'] ?? '',
                $employee_data['department'] ?? '',
                $employee_data['company_name'] ?? '',
                $employee_data['unit_name'] ?? '',
                $ip_address,
                $user_agent
            ], "ssssssss");
        }
    } catch (Exception $e) {
        error_log("Error logging salary slip check: ".$e->getMessage());
        return false;
    }
}

/** คืนค่า IP ที่เชื่อถือได้ */
function getUserIpAddress() {
    if (!empty($_SERVER['HTTP_CLIENT_IP']))         { $ip = $_SERVER['HTTP_CLIENT_IP']; }
    elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])){ $ip = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]); }
    elseif (!empty($_SERVER['HTTP_X_FORWARDED']))    { $ip = $_SERVER['HTTP_X_FORWARDED']; }
    elseif (!empty($_SERVER['HTTP_FORWARDED_FOR']))  { $ip = $_SERVER['HTTP_FORWARDED_FOR']; }
    elseif (!empty($_SERVER['HTTP_FORWARDED']))      { $ip = $_SERVER['HTTP_FORWARDED']; }
    elseif (!empty($_SERVER['REMOTE_ADDR']))         { $ip = $_SERVER['REMOTE_ADDR']; }
    else                                             { $ip = 'Unknown'; }
    if (!filter_var($ip, FILTER_VALIDATE_IP)) { $ip = 'Unknown'; }
    return $ip;
}

/** UTIL อื่นๆ (คงเดิม) */
function getAllSalarySlipLogs($limit = 50, $offset = 0) {
    return fetchAll("SELECT * FROM tb_logs_check_salary ORDER BY last_access_time DESC LIMIT ? OFFSET ?",
        [$limit, $offset], "ii");
}
function getTotalSalarySlipLogsCount() {
    $r = fetchOne("SELECT COUNT(*) as total FROM tb_logs_check_salary");
    return $r ? (int)$r['total'] : 0;
}
function getSalarySlipStats() {
    try {
        $total_users = fetchOne("SELECT COUNT(DISTINCT employee_code) as total_users FROM tb_logs_check_salary");
        $total_views = fetchOne("SELECT SUM(view_count) as total_views FROM tb_logs_check_salary");
        $today_views = fetchOne("SELECT COUNT(*) as today_views FROM tb_logs_check_salary WHERE DATE(last_access_time)=CURDATE()");
        $recent_users = fetchAll("SELECT employee_code, employee_name, company_name, unit_name, view_count, last_access_time
                                  FROM tb_logs_check_salary ORDER BY last_access_time DESC LIMIT 10");
        return [
            'total_users' => $total_users ? (int)$total_users['total_users'] : 0,
            'total_views' => $total_views ? (int)$total_views['total_views'] : 0,
            'today_views' => $today_views ? (int)$today_views['today_views'] : 0,
            'recent_users' => $recent_users ?? []
        ];
    } catch (Exception $e) {
        error_log("Error getting salary slip stats: ".$e->getMessage());
        return ['total_users'=>0,'total_views'=>0,'today_views'=>0,'recent_users'=>[]];
    }
}
