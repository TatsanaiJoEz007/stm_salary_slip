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
        'message' => 'ไม่มีสิทธิ์เข้าถึงข้อมูลนี้'
    ]);
    exit;
}

// รับ ID จาก GET parameter
$id = intval($_GET['id'] ?? 0);

if ($id <= 0) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'ID ไม่ถูกต้อง'
    ]);
    exit;
}

try {
    // ดึงข้อมูลรายละเอียดเงินเดือน
    $sql = "SELECT 
                id, employee_code, employee_name, pay_period, pay_date,
                start_date, department, account_number,
                daily_wage, work_days, work_days_amount,
                ot_1_hours, ot_1_amount, ot_1_5_hours, ot_1_5_amount,
                ot_2_hours, ot_2_amount, ot_3_hours, ot_3_amount,
                shift_a_26, shift_b_45, shift_c_90, shift_d_49, shift_n_113,
                sick_days, sick_amount, vacation_days, vacation_amount,
                covid_quarantine_days, covid_quarantine_amount,
                tradition_days, tradition_amount,
                cost_of_living, driving_allowance, diligence_allowance,
                special_diligence, meal_allowance, covid_support,
                frozen_allowance, other_diligence,
                total_income, social_security, student_loan,
                medical_checkup, advance_payment, total_deduction,
                net_pay, created_at, updated_at
            FROM tb_payroll 
            WHERE id = ?";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'ไม่พบข้อมูลที่ร้องขอ'
        ]);
        exit;
    }

    $payroll_data = $result->fetch_assoc();

    // แปลงข้อมูลวันที่ให้เป็นรูปแบบที่เหมาะสม
    if ($payroll_data['pay_date']) {
        $payroll_data['pay_date_formatted'] = date('d/m/Y', strtotime($payroll_data['pay_date']));
    }
    
    if ($payroll_data['start_date']) {
        $payroll_data['start_date_formatted'] = date('d/m/Y', strtotime($payroll_data['start_date']));
    }

    if ($payroll_data['created_at']) {
        $payroll_data['created_at_formatted'] = date('d/m/Y H:i:s', strtotime($payroll_data['created_at']));
    }

    // คำนวณรายรับอื่นๆ สำหรับแสดงรายละเอียด
    $other_income = [
        'shift_allowances' => [
            'shift_a' => floatval($payroll_data['shift_a_26']),
            'shift_b' => floatval($payroll_data['shift_b_45']),
            'shift_c' => floatval($payroll_data['shift_c_90']),
            'shift_d' => floatval($payroll_data['shift_d_49']),
            'shift_n' => floatval($payroll_data['shift_n_113'])
        ],
        'leave_payments' => [
            'sick' => floatval($payroll_data['sick_amount']),
            'vacation' => floatval($payroll_data['vacation_amount']),
            'covid_quarantine' => floatval($payroll_data['covid_quarantine_amount']),
            'tradition' => floatval($payroll_data['tradition_amount'])
        ],
        'allowances' => [
            'cost_of_living' => floatval($payroll_data['cost_of_living']),
            'driving' => floatval($payroll_data['driving_allowance']),
            'diligence' => floatval($payroll_data['diligence_allowance']),
            'special_diligence' => floatval($payroll_data['special_diligence']),
            'meal' => floatval($payroll_data['meal_allowance']),
            'covid_support' => floatval($payroll_data['covid_support']),
            'frozen' => floatval($payroll_data['frozen_allowance']),
            'other_diligence' => floatval($payroll_data['other_diligence'])
        ]
    ];

    // รวมรายรับเพิ่มเติม
    $payroll_data['other_income'] = $other_income;
    $payroll_data['total_shift_allowance'] = array_sum($other_income['shift_allowances']);
    $payroll_data['total_leave_payment'] = array_sum($other_income['leave_payments']);
    $payroll_data['total_allowances'] = array_sum($other_income['allowances']);

    // คำนวณข้อมูล OT
    $payroll_data['total_ot_hours'] = floatval($payroll_data['ot_1_hours']) + 
                                     floatval($payroll_data['ot_1_5_hours']) + 
                                     floatval($payroll_data['ot_2_hours']) + 
                                     floatval($payroll_data['ot_3_hours']);
    
    $payroll_data['total_ot_amount'] = floatval($payroll_data['ot_1_amount']) + 
                                      floatval($payroll_data['ot_1_5_amount']) + 
                                      floatval($payroll_data['ot_2_amount']) + 
                                      floatval($payroll_data['ot_3_amount']);

    // คำนวณข้อมูลวันลา
    $payroll_data['total_leave_days'] = floatval($payroll_data['sick_days']) + 
                                       floatval($payroll_data['vacation_days']) + 
                                       floatval($payroll_data['covid_quarantine_days']) + 
                                       floatval($payroll_data['tradition_days']);

    // แปลงตัวเลขเป็น float สำหรับการแสดงผล
    $numeric_fields = [
        'daily_wage', 'work_days', 'work_days_amount',
        'ot_1_hours', 'ot_1_amount', 'ot_1_5_hours', 'ot_1_5_amount',
        'ot_2_hours', 'ot_2_amount', 'ot_3_hours', 'ot_3_amount',
        'total_income', 'social_security', 'student_loan',
        'medical_checkup', 'advance_payment', 'total_deduction', 'net_pay'
    ];

    foreach ($numeric_fields as $field) {
        $payroll_data[$field] = floatval($payroll_data[$field]);
    }

    // ส่งข้อมูลกลับ
    echo json_encode([
        'success' => true,
        'data' => $payroll_data,
        'message' => 'ดึงข้อมูลสำเร็จ'
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log("Error in get_payroll_detail.php: " . $e->getMessage());
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาดในระบบ กรุณาลองใหม่อีกครั้ง',
        'error' => $e->getMessage() // ในการพัฒนา สามารถแสดง error details
    ]);
} finally {
    if (isset($stmt)) {
        $stmt->close();
    }
    if (isset($conn)) {
        $conn->close();
    }
}
?>