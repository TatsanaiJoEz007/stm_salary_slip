<?php
// ไฟล์: api/dashboard_stats.php
// API สำหรับดึงข้อมูลสถิติ Dashboard

header('Content-Type: application/json');
require_once('../config/auth_middleware.php');

// ตรวจสอบสิทธิ์ Admin เท่านั้น
requireLogin(999);

$response = [
    'success' => false,
    'stats' => [],
    'system' => [],
    'chart_data' => [],
    'recent_activities' => [],
    'message' => ''
];

try {
    // ตรวจสอบการเชื่อมต่อฐานข้อมูล
    if (!checkConnection()) {
        throw new Exception('Database connection failed');
    }

    // 1. สถิติพื้นฐาน
    $stats = [];
    
    // จำนวนผู้ใช้ทั้งหมด
    $total_users_query = "SELECT COUNT(*) as count FROM tb_user WHERE user_status = 1";
    $result = fetchOne($total_users_query);
    $stats['total_users'] = $result['count'] ?? 0;
    
    // ผู้ใช้ออนไลน์ (Active ใน 30 นาทีที่ผ่านมา)
    $online_users_query = "
        SELECT COUNT(DISTINCT user_id) as count 
        FROM tb_active_sessions 
        WHERE status = 'active' 
        AND last_activity > DATE_SUB(NOW(), INTERVAL 30 MINUTE)
    ";
    $result = fetchOne($online_users_query);
    $stats['online_users'] = $result['count'] ?? 0;
    
    // ใบเงินเดือนเดือนนี้ (จากการดู logs)
    $monthly_slips_query = "
        SELECT COUNT(*) as count 
        FROM tb_logs 
        WHERE log_type = 'view' 
        AND log_action LIKE '%salary%' 
        AND MONTH(created_at) = MONTH(NOW()) 
        AND YEAR(created_at) = YEAR(NOW())
    ";
    $result = fetchOne($monthly_slips_query);
    $stats['monthly_slips'] = $result['count'] ?? 0;
    
    // การเข้าถึงวันนี้
    $daily_access_query = "
        SELECT COUNT(*) as count 
        FROM tb_logs 
        WHERE DATE(created_at) = CURDATE()
    ";
    $result = fetchOne($daily_access_query);
    $stats['daily_access'] = $result['count'] ?? 0;
    
    // 2. ข้อมูลระบบ
    $system = [];
    
    // ข้อมูลฐานข้อมูล
    $db_stats = getDatabaseStats();
    $system['database_size_mb'] = $db_stats['database_size_mb'] ?? 0;
    $system['table_count'] = $db_stats['table_count'] ?? 0;
    $system['active_connections'] = $db_stats['active_connections'] ?? 0;
    
    // จำนวนข้อมูลในตารางต่างๆ
    $db_users_query = "SELECT COUNT(*) as count FROM tb_user";
    $result = fetchOne($db_users_query);
    $system['db_users'] = $result['count'] ?? 0;
    
    $db_logs_query = "SELECT COUNT(*) as count FROM tb_logs";
    $result = fetchOne($db_logs_query);
    $system['db_logs'] = $result['count'] ?? 0;
    
    $db_sessions_query = "SELECT COUNT(*) as count FROM tb_active_sessions WHERE status = 'active'";
    $result = fetchOne($db_sessions_query);
    $system['db_sessions'] = $result['count'] ?? 0;
    
    // ประสิทธิภาพ
    $avg_response_query = "
        SELECT AVG(log_response_time) as avg_time 
        FROM tb_logs 
        WHERE log_response_time IS NOT NULL 
        AND DATE(created_at) = CURDATE()
    ";
    $result = fetchOne($avg_response_query);
    $system['avg_response'] = round(($result['avg_time'] ?? 0) * 1000, 2); // แปลงเป็น ms
    
    $system['memory_usage'] = round(memory_get_usage() / 1024 / 1024, 2); // MB
    $system['peak_memory'] = round(memory_get_peak_usage() / 1024 / 1024, 2); // MB
    
    // 3. ข้อมูลสำหรับ Chart
    $chart_data = [];
    
    // Login Activity ย้อนหลัง 7 วัน
    $login_activity_query = "
        SELECT DATE(created_at) as date, COUNT(*) as count 
        FROM tb_logs 
        WHERE log_type = 'login' 
        AND log_status = 'success'
        AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at)
        ORDER BY date ASC
    ";
    $login_data = fetchAll($login_activity_query);
    
    $login_labels = [];
    $login_values = [];
    
    // สร้างข้อมูล 7 วันย้อนหลัง
    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $login_labels[] = date('d/m', strtotime($date));
        
        $found = false;
        foreach ($login_data as $data) {
            if ($data['date'] == $date) {
                $login_values[] = (int)$data['count'];
                $found = true;
                break;
            }
        }
        if (!$found) {
            $login_values[] = 0;
        }
    }
    
    $chart_data['login_activity'] = [
        'labels' => $login_labels,
        'values' => $login_values
    ];
    
    // สถิติการใช้งานตามแผนก
    $dept_stats_query = "
        SELECT 
            COALESCE(d.dept_name, u.user_department, 'ไม่ระบุแผนก') as dept_name, 
            COUNT(u.user_id) as user_count
        FROM tb_user u
        LEFT JOIN tb_departments d ON d.dept_code = u.user_department AND d.dept_status = 1
        WHERE u.user_status = 1
        GROUP BY COALESCE(d.dept_name, u.user_department)
        ORDER BY user_count DESC
        LIMIT 5
    ";
    $dept_data = fetchAll($dept_stats_query);
    
    $dept_labels = [];
    $dept_values = [];
    foreach ($dept_data as $data) {
        $dept_labels[] = $data['dept_name'];
        $dept_values[] = (int)$data['user_count'];
    }
    
    $chart_data['department_stats'] = [
        'labels' => $dept_labels,
        'values' => $dept_values
    ];
    
    // สถิติประเภทการใช้งาน (Log Types)
    $log_types<?php
// ไฟล์: api/dashboard_stats.php
// API สำหรับดึงข้อมูลสถิติ Dashboard

header('Content-Type: application/json');
require_once('../config/auth_middleware.php');

// ตรวจสอบสิทธิ์ Admin เท่านั้น
requireLogin(999);

$response = [
    'success' => false,
    'stats' => [],
    'system' => [],
    'chart_data' => [],
    'recent_activities' => [],
    'message' => ''
];

try {
    // 1. สถิติพื้นฐาน
    $stats = [];
    
    // จำนวนผู้ใช้ทั้งหมด
    $total_users_query = "SELECT COUNT(*) as count FROM tb_user WHERE user_status = 1";
    $result = fetchOne($total_users_query);
    $stats['total_users'] = $result['count'] ?? 0;
    
    // ผู้ใช้ออนไลน์ (Active ใน 30 นาทีที่ผ่านมา)
    $online_users_query = "SELECT COUNT(DISTINCT user_id) as count FROM tb_active_sessions 
                          WHERE status = 'active' AND last_activity > DATE_SUB(NOW(), INTERVAL 30 MINUTE)";
    $result = fetchOne($online_users_query);
    $stats['online_users'] = $result['count'] ?? 0;
    
    // ใบเงินเดือนเดือนนี้ (สมมติ - ปรับตามตารางจริง)
    $monthly_slips_query = "SELECT COUNT(*) as count FROM tb_logs 
                           WHERE log_type = 'view' AND log_action LIKE '%salary%' 
                           AND MONTH(created_at) = MONTH(NOW()) AND YEAR(created_at) = YEAR(NOW())";
    $result = fetchOne($monthly_slips_query);
    $stats['monthly_slips'] = $result['count'] ?? 0;
    
    // การเข้าถึงวันนี้
    $daily_access_query = "SELECT COUNT(*) as count FROM tb_logs 
                          WHERE DATE(created_at) = CURDATE()";
    $result = fetchOne($daily_access_query);
    $stats['daily_access'] = $result['count'] ?? 0;
    
    // 2. ข้อมูลระบบ
    $system = [];
    
    // ข้อมูลฐานข้อมูล
    $db_users_query = "SELECT COUNT(*) as count FROM tb_user";
    $result = fetchOne($db_users_query);
    $system['db_users'] = $result['count'] ?? 0;
    
    $db_logs_query = "SELECT COUNT(*) as count FROM tb_logs";
    $result = fetchOne($db_logs_query);
    $system['db_logs'] = $result['count'] ?? 0;
    
    $db_sessions_query = "SELECT COUNT(*) as count FROM tb_active_sessions WHERE status = 'active'";
    $result = fetchOne($db_sessions_query);
    $system['db_sessions'] = $result['count'] ?? 0;
    
    // ประสิทธิภาพ (สมมติ)
    $avg_response_query = "SELECT AVG(log_response_time) as avg_time FROM tb_logs 
                          WHERE log_response_time IS NOT NULL AND DATE(created_at) = CURDATE()";
    $result = fetchOne($avg_response_query);
    $system['avg_response'] = round(($result['avg_time'] ?? 0) * 1000, 2); // แปลงเป็น ms
    
    $system['memory_usage'] = round(memory_get_usage() / 1024 / 1024, 2); // MB
    
    // 3. ข้อมูลสำหรับ Chart
    $chart_data = [];
    
    // Login Activity ย้อนหลัง 7 วัน
    $login_activity_query = "
        SELECT DATE(created_at) as date, COUNT(*) as count 
        FROM tb_logs 
        WHERE log_type = 'login' AND log_status = 'success'
        AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at)
        ORDER BY date ASC
    ";
    $login_data = fetchAll($login_activity_query);
    
    $login_labels = [];
    $login_values = [];
    
    // สร้างข้อมูล 7 วันย้อนหลัง
    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $login_labels[] = date('d/m', strtotime($date));
        
        $found = false;
        foreach ($login_data as $data) {
            if ($data['date'] == $date) {
                $login_values[] = (int)$data['count'];
                $found = true;
                break;
            }
        }
        if (!$found) {
            $login_values[] = 0;
        }
    }
    
    $chart_data['login_activity'] = [
        'labels' => $login_labels,
        'values' => $login_values
    ];
    
    // สถิติการใช้งานตามแผนก
    $dept_stats_query = "
        SELECT d.dept_name, COUNT(u.user_id) as user_count
        FROM tb_departments d
        LEFT JOIN tb_user u ON d.dept_code = u.user_department AND u.user_status = 1
        WHERE d.dept_status = 1
        GROUP BY d.dept_id, d.dept_name
        ORDER BY user_count DESC
        LIMIT 5
    ";
    $dept_data = fetchAll($dept_stats_query);
    
    $dept_labels = [];
    $dept_values = [];
    foreach ($dept_data as $data) {
        $dept_labels[] = $data['dept_name'];
        $dept_values[] = (int)$data['user_count'];
    }
    
    $chart_data['department_stats'] = [
        'labels' => $dept_labels,
        'values' => $dept_values
    ];
    
    // 4. กิจกรรมล่าสุด
    $recent_activities_query = "
        SELECT l.log_type, l.log_action, l.log_description, l.created_at,
               CONCAT(u.user_firstname, ' ', u.user_lastname) as user_name
        FROM tb_logs l
        LEFT JOIN tb_user u ON l.user_id = u.user_id
        WHERE l.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ORDER BY l.created_at DESC
        LIMIT 10
    ";
    $recent_activities = fetchAll($recent_activities_query);
    
    // จัดรูปแบบเวลา
    foreach ($recent_activities as &$activity) {
        $activity['created_at'] = date('Y-m-d H:i:s', strtotime($activity['created_at']));
    }
    
    $response['success'] = true;
    $response['stats'] = $stats;
    $response['system'] = $system;
    $response['chart_data'] = $chart_data;
    $response['recent_activities'] = $recent_activities;
    
} catch (Exception $e) {
    $response['message'] = 'เกิดข้อผิดพลาดในการดึงข้อมูล';
    error_log("Dashboard API Error: " . $e->getMessage());
}

echo json_encode($response);
?>