<?php
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

session_start();

// ===== JSON response helpers =====
function json_ok($payload = [], $code = 200) {
    http_response_code($code);
    echo json_encode(array_merge(['success' => true], $payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function json_fail($code, $msg, $extra = []) {
    http_response_code($code);
    echo json_encode(array_merge(['success' => false, 'message' => $msg], $extra), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

// ===== เชื่อมต่อฐานข้อมูล =====
try {
    require_once('../../config/connect.php'); // ได้ $conn = new mysqli(...)
    if (!isset($conn) || !($conn instanceof mysqli)) {
        throw new Exception('Invalid DB connection object');
    }
    require_once('../../function/fx_logs.php'); // ฟังก์ชันบันทึกกิจกรรม
} catch (Throwable $e) {
    json_fail(500, 'Database connection failed');
}

// ===== ตรวจสิทธิ์ (Admin และผู้ใช้ที่ได้รับอนุญาต) =====
$allowed_user_types = [9999, 999, 1];
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true || !in_array((int)($_SESSION['user_type'] ?? 0), $allowed_user_types)) {
    json_fail(403, 'ไม่มีสิทธิ์เข้าถึง');
}

// ===== ต้องเป็น POST =====
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_fail(405, 'Method not allowed');
}

// ===== รับ JSON =====
$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    json_fail(400, 'Invalid JSON data: ' . json_last_error_msg());
}

// connection test (payload ว่าง)
if (empty($data)) {
    json_ok([
        'message' => 'Connection test successful',
        'session_info' => [
            'user_id'   => $_SESSION['user_id'] ?? 'not set',
            'user_type' => $_SESSION['user_type'] ?? 'not set',
            'user_name' => $_SESSION['user_firstname'] ?? 'not set',
        ],
        'server_info' => [
            'php_version' => phpversion(),
            'server_time' => date('Y-m-d H:i:s')
        ]
    ]);
}

try {
    // ===== NEW: ผู้ที่ทำการ import =====
    $created_by = (string)($_SESSION['user_id'] ?? '0'); // bind เป็น 's'

    // ===== ตรวจข้อมูลจำเป็น =====
    foreach (['employee_code', 'employee_name'] as $f) {
        if (!isset($data[$f]) || trim((string)$data[$f]) === '') {
            throw new Exception("ข้อมูล {$f} ไม่ครบถ้วน");
        }
    }

    // ===== รับข้อมูลหลักจาก payload =====
    $employee_code = trim((string)($data['employee_code'] ?? ''));
    $employee_name = trim((string)($data['employee_name'] ?? ''));
    $sequence_no   = trim((string)($data['sequence_no']   ?? '0'));
    $daily_wage    = trim((string)($data['daily_wage']    ?? '0'));
    $work_days     = trim((string)($data['work_days']     ?? '0'));
    $work_days_amount = trim((string)($data['work_days_amount'] ?? '0'));
    $total_income  = trim((string)($data['total_income']  ?? '0'));
    $total_deduction = trim((string)($data['total_deduction'] ?? '0'));
    $net_pay       = trim((string)($data['net_pay']       ?? '0'));
    $account_number = trim((string)($data['account_number'] ?? ''));
    $department    = trim((string)($data['department']    ?? ''));
    $pay_period    = trim((string)($data['pay_period']    ?? date('Y-m')));
    $pay_date      = trim((string)($data['pay_date']      ?? date('Y-m-d')));

    $start_date = isset($data['start_date']) && trim((string)$data['start_date']) !== ''
        ? trim((string)$data['start_date'])
        : null;

    // ===== OT =====
    $ot_1_hours     = trim((string)($data['ot_1_hours']     ?? '0'));
    $ot_1_amount    = trim((string)($data['ot_1_amount']    ?? '0'));
    $ot_1_5_hours   = trim((string)($data['ot_1_5_hours']   ?? '0'));
    $ot_1_5_amount  = trim((string)($data['ot_1_5_amount']  ?? '0'));
    $ot_2_hours     = trim((string)($data['ot_2_hours']     ?? '0'));
    $ot_2_amount    = trim((string)($data['ot_2_amount']    ?? '0'));
    $ot_3_hours     = trim((string)($data['ot_3_hours']     ?? '0'));
    $ot_3_amount    = trim((string)($data['ot_3_amount']    ?? '0'));

    // ===== หัก =====
    $social_security = trim((string)($data['social_security'] ?? '0'));
    $student_loan    = trim((string)($data['student_loan']    ?? '0'));
    $advance_payment = trim((string)($data['advance_payment'] ?? '0'));
    $medical_checkup = trim((string)($data['medical_checkup'] ?? '0'));

    // ===== เบี้ย/สวัสดิการย่อย =====
    $shift_a_26  = trim((string)($data['shift_a_26']  ?? '0'));
    $shift_b_45  = trim((string)($data['shift_b_45']  ?? '0'));
    $shift_c_90  = trim((string)($data['shift_c_90']  ?? '0'));
    $shift_d_49  = trim((string)($data['shift_d_49']  ?? '0'));
    $shift_n_113 = trim((string)($data['shift_n_113'] ?? '0'));

    $cost_of_living      = trim((string)($data['cost_of_living']      ?? '0'));
    $driving_allowance   = trim((string)($data['driving_allowance']   ?? '0'));
    $diligence_allowance_day  = trim((string)($data['diligence_allowance_day']  ?? ($data['diligence_allowance'] ?? '0')));
    $diligence_allowance_week = trim((string)($data['diligence_allowance_week'] ?? ($data['weekly_diligence']    ?? '0')));

    $special_diligence   = trim((string)($data['special_diligence']   ?? '0'));
    $meal_allowance      = trim((string)($data['meal_allowance']      ?? ($data['lunch_allowance'] ?? '0')));
    $covid_support       = trim((string)($data['covid_support']       ?? '0'));
    $frozen_allowance    = trim((string)($data['frozen_allowance']    ?? '0'));
    $other_diligence     = trim((string)($data['other_diligence']     ?? '0'));
    $allowance           = trim((string)($data['allowance']           ?? '0'));

    // คอลัมน์ใหม่
    $shift_dn_tn_ac_amount  = trim((string)($data['shift_dn_tn_ac_amount']  ?? '0'));
    $shift_tab_bc_am_amount = trim((string)($data['shift_tab_bc_am_amount'] ?? '0'));
    $transport_allowance    = trim((string)($data['transport_allowance']    ?? '0'));

    // วันลา
    $sick_days        = trim((string)($data['sick_days']        ?? ($data['sick_day'] ?? '0')));
    $sick_amount      = trim((string)($data['sick_amount']      ?? '0'));
    $vacation_days    = trim((string)($data['vacation_days']    ?? '0'));
    $vacation_amount  = trim((string)($data['vacation_amount']  ?? '0'));

    // โควิด/ประเพณี
    $covid_quarantine_days   = trim((string)($data['covid_quarantine_days']   ?? '0'));
    $covid_quarantine_amount = trim((string)($data['covid_quarantine_amount'] ?? '0'));
    $tradition_days          = trim((string)($data['tradition_days']          ?? '0'));
    $tradition_amount        = trim((string)($data['tradition_amount']        ?? '0'));

    // ลงชื่อ
    $signature_status = trim((string)($data['signature_status'] ?? '0'));

    // ฟิลด์หัวเอกสาร/บริษัท
    $company_name     = trim((string)($data['company_name'] ?? ''));
    $unit_name        = trim((string)($data['unit_name'] ?? ($data['company_department'] ?? '')));
    $employee_contact = trim((string)($data['employee_contact'] ?? ($data['contact_person'] ?? '')));

    // titles
    $pay_period_title = isset($data['pay_period_title']) && trim((string)$data['pay_period_title']) !== ''
        ? trim((string)$data['pay_period_title'])
        : (preg_match('/^\d{4}-\d{2}$/', $pay_period) ? ($pay_period . '-01') : null);

    $pay_date_title = isset($data['pay_date_title']) && trim((string)$data['pay_date_title']) !== ''
        ? trim((string)$data['pay_date_title'])
        : ($pay_date ?: null);

    // ===== ตรวจว่ามีอยู่แล้วหรือยัง =====
    $check_sql = "SELECT id FROM tb_payroll_data WHERE employee_code = ? AND pay_period = ? LIMIT 1";
    if (!$check_stmt = $conn->prepare($check_sql)) {
        throw new Exception('Prepare check failed: ' . $conn->error);
    }
    $check_stmt->bind_param("ss", $employee_code, $pay_period);
    if (!$check_stmt->execute()) {
        throw new Exception('Execute check failed: ' . $check_stmt->error);
    }
    $check_stmt->store_result();
    $exists = $check_stmt->num_rows > 0;
    $check_stmt->free_result();
    $check_stmt->close();

    if ($exists) {
        // ========================== UPDATE ==========================
        $update_map = [
            'employee_name' => $employee_name,
            'sequence_no' => $sequence_no,
            'start_date' => $start_date,
            'daily_wage' => $daily_wage,
            'department' => $department,
            'account_number' => $account_number,

            'work_days' => $work_days,
            'work_days_amount' => $work_days_amount,

            'covid_quarantine_days' => $covid_quarantine_days,
            'covid_quarantine_amount' => $covid_quarantine_amount,
            'tradition_days' => $tradition_days,
            'tradition_amount' => $tradition_amount,

            'ot_1_hours' => $ot_1_hours,
            'ot_1_amount' => $ot_1_amount,
            'ot_1_5_hours' => $ot_1_5_hours,
            'ot_1_5_amount' => $ot_1_5_amount,
            'ot_2_hours' => $ot_2_hours,
            'ot_2_amount' => $ot_2_amount,
            'ot_3_hours' => $ot_3_hours,
            'ot_3_amount' => $ot_3_amount,

            'shift_a_26' => $shift_a_26,
            'shift_b_45' => $shift_b_45,
            'shift_c_90' => $shift_c_90,
            'shift_d_49' => $shift_d_49,
            'shift_n_113' => $shift_n_113,

            'shift_dn_tn_ac_amount'  => $shift_dn_tn_ac_amount,
            'shift_tab_bc_am_amount' => $shift_tab_bc_am_amount,
            'transport_allowance'    => $transport_allowance,

            'sick_days'       => $sick_days,
            'sick_amount'     => $sick_amount,
            'vacation_days'   => $vacation_days,
            'vacation_amount' => $vacation_amount,

            'cost_of_living' => $cost_of_living,
            'driving_allowance' => $driving_allowance,

            'diligence_allowance_day'  => $diligence_allowance_day,
            'diligence_allowance_week' => $diligence_allowance_week,

            'special_diligence' => $special_diligence,
            'meal_allowance'    => $meal_allowance,
            'covid_support'     => $covid_support,
            'frozen_allowance'  => $frozen_allowance,
            'other_diligence'   => $other_diligence,
            'allowance'         => $allowance,

            'total_income' => $total_income,
            'social_security' => $social_security,
            'student_loan' => $student_loan,
            'medical_checkup' => $medical_checkup,
            'advance_payment' => $advance_payment,
            'total_deduction' => $total_deduction,
            'net_pay' => $net_pay,
            'signature_status' => $signature_status,

            'pay_date' => $pay_date,

            'company_name' => $company_name,
            'unit_name' => $unit_name,
            'pay_period_title' => $pay_period_title,
            'pay_date_title' => $pay_date_title,
            'employee_contact' => $employee_contact,

            // ===== NEW: คนอัปเดต =====
            'updated_by' => $created_by,
        ];

        $set_parts = [];
        foreach (array_keys($update_map) as $col) $set_parts[] = "$col = ?";
        $update_sql = "UPDATE tb_payroll_data SET " . implode(', ', $set_parts) . ", updated_at = NOW()
                       WHERE employee_code = ? AND pay_period = ?";

        if (!$stmt = $conn->prepare($update_sql)) {
            throw new Exception('Update prepare failed: ' . $conn->error);
        }

        $binds = array_values($update_map);
        $binds[] = $employee_code;
        $binds[] = $pay_period;
        $types = str_repeat('s', count($binds));
        if (!$stmt->bind_param($types, ...$binds)) {
            throw new Exception('Bind parameters failed for UPDATE');
        }

        if (!$stmt->execute()) {
            throw new Exception('ไม่สามารถอัพเดทข้อมูลได้: ' . $stmt->error);
        }
        $stmt->close();

        // ===== LOG: UPDATE สำเร็จ =====
        try {
            add_activity_log($conn, [
                'action'      => 'import_row_success',
                'entity_type' => 'payroll_lotus',
                'entity_id'   => null,
                'details'     => [
                    'result_action' => 'updated',
                    'employee_code' => $employee_code,
                    'employee_name' => $employee_name,
                    'pay_period'    => $pay_period,
                    'unit_name'     => $unit_name,
                    'company_name'  => $company_name,
                    'net_pay'       => $net_pay
                ]
            ]);
        } catch (Throwable $ex) { /* swallow log error */ }

        json_ok(['message' => 'อัพเดทข้อมูลสำเร็จ', 'action' => 'updated']);

    } else {
        // ========================== INSERT ==========================
        $insert_cols = [
            'employee_code','employee_name','sequence_no','start_date','daily_wage','department','account_number',
            'work_days','work_days_amount',

            'covid_quarantine_days','covid_quarantine_amount',
            'tradition_days','tradition_amount',

            'ot_1_hours','ot_1_amount','ot_1_5_hours','ot_1_5_amount',
            'ot_2_hours','ot_2_amount','ot_3_hours','ot_3_amount',

            'shift_a_26','shift_b_45','shift_c_90','shift_d_49','shift_n_113',

            'shift_dn_tn_ac_amount','shift_tab_bc_am_amount','transport_allowance',

            'sick_days','sick_amount','vacation_days','vacation_amount',

            'cost_of_living','driving_allowance',
            'diligence_allowance_day','diligence_allowance_week',
            'special_diligence','meal_allowance','covid_support','frozen_allowance','other_diligence','allowance',

            'total_income','social_security','student_loan','medical_checkup','advance_payment','total_deduction',
            'net_pay','signature_status','pay_period','pay_date',

            'company_name','unit_name','pay_period_title','pay_date_title','employee_contact',

            // ===== NEW: คนที่ import =====
            'created_by'
        ];

        $insert_vals = [
            $employee_code, $employee_name, $sequence_no, $start_date, $daily_wage, $department, $account_number,
            $work_days, $work_days_amount,

            $covid_quarantine_days, $covid_quarantine_amount,
            $tradition_days, $tradition_amount,

            $ot_1_hours, $ot_1_amount, $ot_1_5_hours, $ot_1_5_amount,
            $ot_2_hours, $ot_2_amount, $ot_3_hours, $ot_3_amount,

            $shift_a_26, $shift_b_45, $shift_c_90, $shift_d_49, $shift_n_113,

            $shift_dn_tn_ac_amount, $shift_tab_bc_am_amount, $transport_allowance,

            $sick_days, $sick_amount, $vacation_days, $vacation_amount,

            $cost_of_living, $driving_allowance,
            $diligence_allowance_day, $diligence_allowance_week,
            $special_diligence, $meal_allowance, $covid_support, $frozen_allowance, $other_diligence, $allowance,

            $total_income, $social_security, $student_loan, $medical_checkup, $advance_payment, $total_deduction,
            $net_pay, $signature_status, $pay_period, $pay_date,

            $company_name, $unit_name, $pay_period_title, $pay_date_title, $employee_contact,

            // created_by
            $created_by
        ];

        $cols = implode(', ', $insert_cols);
        $placeholders = implode(', ', array_fill(0, count($insert_cols), '?'));
        $insert_sql = "INSERT INTO tb_payroll_data ($cols) VALUES ($placeholders)";

        if (!$stmt = $conn->prepare($insert_sql)) {
            throw new Exception('Insert prepare failed: ' . $conn->error);
        }

        $types = str_repeat('s', count($insert_vals));
        if (!$stmt->bind_param($types, ...$insert_vals)) {
            throw new Exception('Bind parameters failed for INSERT');
        }

        if (!$stmt->execute()) {
            throw new Exception('ไม่สามารถเพิ่มข้อมูลได้: ' . $stmt->error);
        }

        $newId = $conn->insert_id;
        $stmt->close();

        // ===== LOG: INSERT สำเร็จ =====
        try {
            add_activity_log($conn, [
                'action'      => 'import_row_success',
                'entity_type' => 'payroll_lotus',
                'entity_id'   => $newId,
                'details'     => [
                    'result_action' => 'inserted',
                    'employee_code' => $employee_code,
                    'employee_name' => $employee_name,
                    'pay_period'    => $pay_period,
                    'unit_name'     => $unit_name,
                    'company_name'  => $company_name,
                    'net_pay'       => $net_pay
                ]
            ]);
        } catch (Throwable $ex) { /* swallow log error */ }

        json_ok(['message' => 'เพิ่มข้อมูลสำเร็จ', 'action' => 'inserted', 'id' => $newId]);
    }

} catch (Throwable $e) {
    // ===== LOG: ล้มเหลว =====
    try {
        add_activity_log($conn, [
            'action'      => 'import_row_failed',
            'entity_type' => 'payroll_lotus',
            'entity_id'   => null,
            'details'     => [
                'employee_code' => $employee_code ?? null,
                'employee_name' => $employee_name ?? null,
                'pay_period'    => $pay_period ?? null,
                'error'         => $e->getMessage()
            ]
        ]);
    } catch (Throwable $ex) { /* ignore */ }

    error_log("Import Payroll Error: ".$e->getMessage()." in ".$e->getFile()." on line ".$e->getLine());
    json_fail(500, $e->getMessage());
} finally {
    if (isset($conn) && ($conn instanceof mysqli)) {
        $conn->close();
    }
}
