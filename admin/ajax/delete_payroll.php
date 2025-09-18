<?php
header('Content-Type: application/json');

// เริ่ม session
session_start();

// Include database connection
require_once('../../config/connect.php');

// ตรวจสอบการเข้าสู่ระบบ
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'ไม่ได้รับอนุญาตให้เข้าถึง'
    ]);
    exit;
}

// ตรวจสอบสิทธิ์ (เฉพาะ Admin)
if ($_SESSION['user_type'] != 999) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'ไม่มีสิทธิ์ในการลบข้อมูล'
    ]);
    exit;
}

// ตรวจสอบ HTTP Method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method ไม่ถูกต้อง'
    ]);
    exit;
}

// อ่านข้อมูล JSON จาก request body
$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['id'])) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'ข้อมูลไม่ครบถ้วน'
    ]);
    exit;
}

$id = intval($input['id']);

if ($id <= 0) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'ID ไม่ถูกต้อง'
    ]);
    exit;
}

try {
    // เริ่ม transaction
    $conn->autocommit(false);

    // ตรวจสอบว่ามีข้อมูลอยู่จริงหรือไม่ และดึงข้อมูลสำหรับ log
    $check_sql = "SELECT id, employee_code, employee_name, pay_period FROM tb_payroll WHERE id = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param('i', $id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();

    if ($check_result->num_rows === 0) {
        $conn->rollback();
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'ไม่พบข้อมูลที่ต้องการลบ'
        ]);
        exit;
    }

    $payroll_info = $check_result->fetch_assoc();

    // ลบข้อมูล
    $delete_sql = "DELETE FROM tb_payroll WHERE id = ?";
    $delete_stmt = $conn->prepare($delete_sql);
    $delete_stmt->bind_param('i', $id);
    
    if (!$delete_stmt->execute()) {
        throw new Exception('ไม่สามารถลบข้อมูลได้');
    }

    // ตรวจสอบว่าลบสำเร็จหรือไม่
    if ($delete_stmt->affected_rows === 0) {
        throw new Exception('ไม่พบข้อมูลที่ต้องการลบ');
    }

    // บันทึก log การลบ (ถ้ามีตาราง logs)
    try {
        $log_sql = "INSERT INTO tb_logs (
            user_id, action, table_name, record_id, 
            old_data, description, created_at
        ) VALUES (?, 'DELETE', 'tb_payroll', ?, ?, ?, NOW())";
        
        $log_stmt = $conn->prepare($log_sql);
        $user_id = $_SESSION['user_id'] ?? 0;
        $old_data = json_encode($payroll_info, JSON_UNESCAPED_UNICODE);
        $description = "ลบข้อมูลเงินเดือน: {$payroll_info['employee_code']} - {$payroll_info['employee_name']} ({$payroll_info['pay_period']})";
        
        $log_stmt->bind_param('iiss', $user_id, $id, $old_data, $description);
        $log_stmt->execute();
    } catch (Exception $log_error) {
        // ถ้า log ไม่สำเร็จ ไม่ให้ rollback การลบ แต่บันทึก error
        error_log("Log error in delete_payroll.php: " . $log_error->getMessage());
    }

    // commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'ลบข้อมูลสำเร็จ',
        'deleted_info' => [
            'employee_code' => $payroll_info['employee_code'],
            'employee_name' => $payroll_info['employee_name'],
            'pay_period' => $payroll_info['pay_period']
        ]
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    // rollback transaction
    $conn->rollback();
    
    error_log("Error in delete_payroll.php: " . $e->getMessage());
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาดในการลบข้อมูล: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);

} finally {
    // คืนค่า autocommit
    $conn->autocommit(true);
    
    // ปิด statements
    if (isset($check_stmt)) $check_stmt->close();
    if (isset($delete_stmt)) $delete_stmt->close();
    if (isset($log_stmt)) $log_stmt->close();
    
    // ปิดการเชื่อมต่อ
    if (isset($conn)) $conn->close();
}
?>