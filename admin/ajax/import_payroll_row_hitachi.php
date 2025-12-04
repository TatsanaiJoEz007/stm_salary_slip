<?php
/**
 * Import (Insert/Update) 1 แถว สำหรับตาราง tb_payroll_hitachi
 * - Expect JSON BODY (UTF-8) จากฝั่ง JS
 * - Unique: (employee_code, pay_period)
 * - ค่าตัวเงินใช้ string ทั้งหมดเพื่อให้เข้ากับชนิด varchar(20) ในฐานข้อมูล
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

// ===== ตั้ง timezone ฝั่ง PHP =====
if (!ini_get('date.timezone')) {
    date_default_timezone_set('Asia/Bangkok');
}

session_start();
header('Content-Type: application/json; charset=utf-8');

// ===== JSON helpers =====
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

// ===== เชื่อมต่อฐานข้อมูล =====
try {
    require_once('../../config/connect.php'); // ต้องได้ $conn = new mysqli(...)
    if (!isset($conn) || !($conn instanceof mysqli)) {
        throw new Exception('Invalid DB connection');
    }
    // ===== ตั้ง timezone ฝั่ง MySQL (กันเหนียว) =====
    @$conn->query("SET time_zone = '+07:00'");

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
    json_fail(400, 'Invalid JSON: ' . json_last_error_msg());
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
        'server_time' => date('Y-m-d H:i:s'),
    ]);
}

// ===== helpers =====
function s($k, $default = '') { // string getter
    global $data;
    $v = $data[$k] ?? $default;
    if ($v === null) return null;
    return trim((string)$v);
}
function money_str($k) {        // money normalizer (string)
    $v = s($k, '0');
    $num = (float)preg_replace('/[^\d\.\-]/', '', $v);
    return number_format($num, 2, '.', '');
}

/**
 * แปลงเลข serial ของ Excel (ระบบ 1900) เป็น 'Y-m-d'
 * - Excel base (Windows/1900): 1899-12-30
 * - ระวัง bug leap year 1900: PHP/Excel ฐานนิยมใช้ 1899-12-30 จึงโอเค
 */
function excel_serial_to_ymd($serial) {
    try {
        $serial = (int)$serial;
        if ($serial <= 0) return null;
        // guard: ช่วงค่าปกติของวันที่สมัยใหม่ 20000~60000 (ปี ~1954–2064)
        if ($serial < 10000 || $serial > 70000) {
            // อนุญาตนอกช่วงก็ได้ แต่เตือนตัวเองไว้
        }
        // base date
        $base = new DateTimeImmutable('1899-12-30', new DateTimeZone('Asia/Bangkok'));
        $dt   = $base->modify("+{$serial} days");
        return $dt ? $dt->format('Y-m-d') : null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * แปลงค่าวันที่จาก payload ให้เป็น 'Y-m-d' ตามเวลาไทย (Asia/Bangkok)
 * รองรับรูปแบบ:
 *  - (1) เลขล้วน => serial ของ Excel
 *  - (2) dd/mm/YYYY (เช่น '24/1/2023')
 *  - (3) ISO ที่มี 'T'/'Z' (เช่น '2023-01-23T17:00:00.000Z')
 *  - (4) รูปแบบที่ strtotime อ่านได้ รวมถึง 'YYYY-MM-DD'
 */
function date_only_th($k) {
    $v = s($k, '');
    if ($v === '' || $v === null) return null;

    // (1) เลขล้วน (อาจเป็น serial ของ Excel)
    if (preg_match('/^\d{3,6}$/', $v)) { // กรองความยาวทั่วไปของ serial
        $ymd = excel_serial_to_ymd($v);
        if ($ymd) return $ymd;
        // ถ้า fail ค่อยตกลงไปขั้นต่อไป
    }

    // (2) dd/mm/YYYY
    if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $v, $m)) {
        $d  = str_pad($m[1], 2, '0', STR_PAD_LEFT);
        $mo = str_pad($m[2], 2, '0', STR_PAD_LEFT);
        $y  = $m[3];
        return "$y-$mo-$d";
    }

    // (3) ISO ที่มี 'T' (อาจมี Z/offset)
    if (strpos($v, 'T') !== false) {
        try {
            $tz = new DateTimeZone('Asia/Bangkok');
            $dt = new DateTimeImmutable($v);  // parse รวม timezone/offset ถ้ามี
            $local = $dt->setTimezone($tz);
            return $local->format('Y-m-d');
        } catch (Throwable $e) {
            // ตกไปใช้ strtotime
        }
    }

    // (4) รูปแบบอื่นที่ strtotime อ่านได้ (รวมถึง 'YYYY-MM-DD')
    $ts = strtotime($v);
    if ($ts !== false) {
        $dt = new DateTimeImmutable('@'.$ts); // UTC timestamp
        $dt = $dt->setTimezone(new DateTimeZone('Asia/Bangkok'));
        return $dt->format('Y-m-d');
    }

    // รูปแบบไม่รองรับ: คืนค่าวัตถุดิบ
    return $v;
}

// ========== NEW: ผู้ที่ทำการ import ==========
$created_by = (string)($_SESSION['user_id'] ?? '0'); // bind เป็น 's'

// ===== ตรวจข้อมูลจำเป็น =====
foreach (['employee_code', 'employee_name'] as $f) {
    if (s($f) === '') {
        json_fail(400, "ข้อมูล {$f} ไม่ครบถ้วน");
    }
}

// ===== เตรียมฟิลด์ทั้งหมด =====
$employee_code = s('employee_code');
$employee_name = s('employee_name');

$sequence_no   = s('sequence_no', '0');
// --- FIX: normalize start_date เพื่อไม่ให้ถอย 1 วัน ---
$start_date    = date_only_th('start_date');

$department    = s('department');

$daily_wage        = money_str('daily_wage');
$work_days         = s('work_days', '0');
$work_days_amount  = money_str('work_days_amount');

$tradition_days    = s('tradition_days', '0');
$tradition_amount  = money_str('tradition_amount');

$holiday_hours_to_days = s('holiday_hours_to_days', '0.00');
$holiday_amount        = money_str('holiday_amount');

$ot_1_5_hours   = s('ot_1_5_hours', '0.00');
$ot_1_5_amount  = money_str('ot_1_5_amount');
$ot_2_hours     = s('ot_2_hours', '0.00');
$ot_2_amount    = money_str('ot_2_amount');
$ot_3_hours     = s('ot_3_hours', '0.00');
$ot_3_amount    = money_str('ot_3_amount');

$shift_allowance     = money_str('shift_allowance');
$car_allowance       = money_str('car_allowance');
$meal_allowance      = money_str('meal_allowance');
$transport_allowance = money_str('transport_allowance');

$daily_diligence   = money_str('daily_diligence');
$monthly_diligence = money_str('monthly_diligence');
$cost_of_living    = money_str('cost_of_living');
$risk_allowance    = money_str('risk_allowance');

$sick_days       = s('sick_days', '0');
$sick_amount     = money_str('sick_amount');
$vacation_days   = s('vacation_days', '0');
$vacation_amount = money_str('vacation_amount');
$business_leave_days   = s('business_leave_days', '0');
$business_leave_amount = money_str('business_leave_amount');

$other_income   = money_str('other_income');
$maternity_fee  = money_str('maternity_fee');
$bonus_amount   = money_str('bonus_amount');

$pay75_days   = s('pay75_days', '0');
$pay75_amount = money_str('pay75_amount');

$annual_diligence = money_str('annual_diligence');
$total_income     = money_str('total_income');

$deduct_ss              = money_str('deduct_ss');
$deduct_advance         = money_str('deduct_advance');
$deduct_uniform         = money_str('deduct_uniform');
$deduct_student_loan    = money_str('deduct_student_loan');
$deduct_legal           = money_str('deduct_legal');
$deduct_withholding_tax = money_str('deduct_withholding_tax');

$total_deduction = money_str('total_deduction');
$net_pay         = money_str('net_pay');

$account_number      = s('account_number');
$account_ins_deduct  = s('account_ins_deduct');
$signature_status    = s('signature_status', '0');
$remark              = s('remark');
$extra_info          = s('extra_info');
$income_ss_base      = money_str('income_ss_base');

$pay_period    = s('pay_period');           // YYYY-MM
// --- กันเหนียว: normalize pay_date ให้เหมือนกัน ---
$pay_date      = date_only_th('pay_date');  // เดิมใช้ s('pay_date') ?: null
$company_name  = s('company_name');
$unit_name     = s('unit_name') ?: s('company_department'); // fallback
$employee_contact = s('employee_contact') ?: s('contact_person'); // fallback

// --- กันเหนียว: normalize title dates ด้วย ---
$pay_period_title = s('pay_period_title');
if ($pay_period_title === '' && preg_match('/^\d{4}-\d{2}$/', $pay_period)) {
    $pay_period_title = $pay_period . '-01';
} else {
    // เผื่อส่งมาเป็น dd/mm/yyyy หรือ ISO
    $tmp = date_only_th('pay_period_title');
    if (!empty($tmp)) $pay_period_title = $tmp;
}
$pay_date_title = date_only_th('pay_date_title') ?: ($pay_date ?: null);

// ===== ตรวจว่ามีอยู่แล้วหรือยัง =====
try {
    $check_sql = "SELECT id FROM tb_payroll_hitachi WHERE employee_code = ? AND pay_period = ? LIMIT 1";
    if (!$check_stmt = $conn->prepare($check_sql)) {
        throw new Exception('Prepare check failed: ' . $conn->error);
    }
    $check_stmt->bind_param("ss", $employee_code, $pay_period);
    $check_stmt->execute();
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
            'department' => $department,
            'daily_wage' => $daily_wage,
            'work_days' => $work_days,
            'work_days_amount' => $work_days_amount,
            'tradition_days' => $tradition_days,
            'tradition_amount' => $tradition_amount,
            'holiday_hours_to_days' => $holiday_hours_to_days,
            'holiday_amount' => $holiday_amount,
            'ot_1_5_hours' => $ot_1_5_hours,
            'ot_1_5_amount' => $ot_1_5_amount,
            'ot_2_hours' => $ot_2_hours,
            'ot_2_amount' => $ot_2_amount,
            'ot_3_hours' => $ot_3_hours,
            'ot_3_amount' => $ot_3_amount,
            'shift_allowance' => $shift_allowance,
            'car_allowance' => $car_allowance,
            'meal_allowance' => $meal_allowance,
            'transport_allowance' => $transport_allowance,
            'daily_diligence' => $daily_diligence,
            'monthly_diligence' => $monthly_diligence,
            'cost_of_living' => $cost_of_living,
            'risk_allowance' => $risk_allowance,
            'sick_days' => $sick_days,
            'sick_amount' => $sick_amount,
            'vacation_days' => $vacation_days,
            'vacation_amount' => $vacation_amount,
            'business_leave_days' => $business_leave_days,
            'business_leave_amount' => $business_leave_amount,
            'other_income' => $other_income,
            'maternity_fee' => $maternity_fee,
            'bonus_amount' => $bonus_amount,
            'pay75_days' => $pay75_days,
            'pay75_amount' => $pay75_amount,
            'annual_diligence' => $annual_diligence,
            'total_income' => $total_income,
            'deduct_ss' => $deduct_ss,
            'deduct_advance' => $deduct_advance,
            'deduct_uniform' => $deduct_uniform,
            'deduct_student_loan' => $deduct_student_loan,
            'deduct_legal' => $deduct_legal,
            'deduct_withholding_tax' => $deduct_withholding_tax,
            'total_deduction' => $total_deduction,
            'net_pay' => $net_pay,
            'account_number' => $account_number,
            'account_ins_deduct' => $account_ins_deduct,
            'signature_status' => $signature_status,
            'remark' => $remark,
            'extra_info' => $extra_info,
            'income_ss_base' => $income_ss_base,
            // เมตา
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
        foreach ($update_map as $col => $_) { $set_parts[] = "$col = ?"; }
        $sql = "UPDATE tb_payroll_hitachi SET ".implode(', ', $set_parts).", updated_at = NOW()
                WHERE employee_code = ? AND pay_period = ?";
        if (!$stmt = $conn->prepare($sql)) {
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
                'entity_type' => 'payroll_hitachi',
                'entity_id'   => null,
                'details'     => [
                    'result_action'  => 'updated',
                    'employee_code'  => $employee_code,
                    'employee_name'  => $employee_name,
                    'pay_period'     => $pay_period,
                    'unit_name'      => $unit_name,
                    'company_name'   => $company_name,
                    'net_pay'        => $net_pay
                ]
            ]);
        } catch (Throwable $ex) { /* swallow log error */ }

        json_ok(['message' => 'อัพเดทข้อมูลสำเร็จ', 'action' => 'updated']);

    } else {
        // ========================== INSERT ==========================
        $insert_cols = [
            'employee_code','employee_name','sequence_no','start_date','department',
            'daily_wage','work_days','work_days_amount',
            'tradition_days','tradition_amount',
            'holiday_hours_to_days','holiday_amount',
            'ot_1_5_hours','ot_1_5_amount','ot_2_hours','ot_2_amount','ot_3_hours','ot_3_amount',
            'shift_allowance','car_allowance','meal_allowance','transport_allowance',
            'daily_diligence','monthly_diligence','cost_of_living','risk_allowance',
            'sick_days','sick_amount','vacation_days','vacation_amount',
            'business_leave_days','business_leave_amount',
            'other_income','maternity_fee','bonus_amount',
            'pay75_days','pay75_amount','annual_diligence',
            'total_income',
            'deduct_ss','deduct_advance','deduct_uniform','deduct_student_loan',
            'deduct_legal','deduct_withholding_tax',
            'total_deduction','net_pay',
            'account_number','account_ins_deduct','signature_status','remark','extra_info',
            'income_ss_base',
            'pay_period','pay_date',
            'company_name','unit_name','pay_period_title','pay_date_title','employee_contact',
            // ===== NEW: คนที่ import =====
            'created_by'
        ];

        $insert_vals = [
            $employee_code,$employee_name,$sequence_no,$start_date,$department,
            $daily_wage,$work_days,$work_days_amount,
            $tradition_days,$tradition_amount,
            $holiday_hours_to_days,$holiday_amount,
            $ot_1_5_hours,$ot_1_5_amount,$ot_2_hours,$ot_2_amount,$ot_3_hours,$ot_3_amount,
            $shift_allowance,$car_allowance,$meal_allowance,$transport_allowance,
            $daily_diligence,$monthly_diligence,$cost_of_living,$risk_allowance,
            $sick_days,$sick_amount,$vacation_days,$vacation_amount,
            $business_leave_days,$business_leave_amount,
            $other_income,$maternity_fee,$bonus_amount,
            $pay75_days,$pay75_amount,$annual_diligence,
            $total_income,
            $deduct_ss,$deduct_advance,$deduct_uniform,$deduct_student_loan,
            $deduct_legal,$deduct_withholding_tax,
            $total_deduction,$net_pay,
            $account_number,$account_ins_deduct,$signature_status,$remark,$extra_info,
            $income_ss_base,
            $pay_period,$pay_date,
            $company_name,$unit_name,$pay_period_title,$pay_date_title,$employee_contact,
            // created_by
            $created_by
        ];

        $cols = implode(', ', $insert_cols);
        $placeholders = implode(', ', array_fill(0, count($insert_cols), '?'));
        $sql = "INSERT INTO tb_payroll_hitachi ($cols) VALUES ($placeholders)";

        if (!$stmt = $conn->prepare($sql)) {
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
                'entity_type' => 'payroll_hitachi',
                'entity_id'   => $newId,
                'details'     => [
                    'result_action'  => 'inserted',
                    'employee_code'  => $employee_code,
                    'employee_name'  => $employee_name,
                    'pay_period'     => $pay_period,
                    'unit_name'      => $unit_name,
                    'company_name'   => $company_name,
                    'net_pay'        => $net_pay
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
            'entity_type' => 'payroll_hitachi',
            'entity_id'   => null,
            'details'     => [
                'employee_code' => $employee_code ?? null,
                'employee_name' => $employee_name ?? null,
                'pay_period'    => $pay_period ?? null,
                'error'         => $e->getMessage()
            ]
        ]);
    } catch (Throwable $ex) { /* ignore */ }

    error_log("Import Payroll Hitachi Error: ".$e->getMessage()." in ".$e->getFile()." on line ".$e->getLine());
    json_fail(500, $e->getMessage());
} finally {
    if (isset($conn) && ($conn instanceof mysqli)) {
        $conn->close();
    }
}
