<?php
/**
 * Import (Insert/Update) 1 แถว สำหรับตาราง tb_payroll_minebea (โปรไฟล์ MID)
 * - Unique: (employee_code, pay_period)
 * - ค่าตัวเงินเก็บเป็น string (varchar) ใน DB แต่จะ format เป็นทศนิยม 2 ตำแหน่ง
 * - ใช้ UPSERT: INSERT ... ON DUPLICATE KEY UPDATE
 * - ปรับให้ bank_account_no "คงรูปแบบจากไฟล์" (เช่น 025-8-18071-2) โดยไม่บังคับแพทเทิร์น
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

if (!ini_get('date.timezone')) {
    date_default_timezone_set('Asia/Bangkok');
}

session_start();
header('Content-Type: application/json; charset=utf-8');

/* ---------------- JSON helpers ---------------- */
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

/* ---------------- DB connect & logs ---------------- */
try {
    require_once('../../config/connect.php'); // expect $conn = new mysqli(...)
    if (!isset($conn) || !($conn instanceof mysqli)) throw new Exception('Invalid DB connection');
    @$conn->query("SET time_zone = '+07:00'");
    // ตั้ง charset และโหมดเข้มงวดเพื่อกันการตัดค่าเงียบ ๆ
    @$conn->set_charset('utf8mb4');
    @$conn->query("SET sql_mode = 'STRICT_TRANS_TABLES'");
    require_once('../../function/fx_logs.php');
} catch (Throwable $e) {
    json_fail(500, 'Database connection failed');
}

/* ---------------- auth ---------------- */
$allowed_user_types = [9999, 999, 1];
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true || !in_array((int)($_SESSION['user_type'] ?? 0), $allowed_user_types)) {
    json_fail(403, 'ไม่มีสิทธิ์เข้าถึง');
}

/* ---------------- method ---------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_fail(405, 'Method not allowed');
}

/* ---------------- read JSON ---------------- */
$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    json_fail(400, 'Invalid JSON: ' . json_last_error_msg());
}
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

/* ---------------- helpers ---------------- */
function g($keys, $default = '') { // get with alias list
    global $data;
    foreach ((array)$keys as $k) {
        if (array_key_exists($k, $data) && $data[$k] !== null && $data[$k] !== '') {
            return is_string($data[$k]) ? trim($data[$k]) : $data[$k];
        }
    }
    return $default;
}
function money_str($keys, $default = '0') { // normalize string money "1234.50"
    $v = g($keys, $default);
    if ($v === '' || $v === null) $v = '0';
    // เก็บเป็นสตริงทศนิยม 2 ตำแหน่งใน DB
    $num = (float)preg_replace('/[^\d\.\-]/', '', (string)$v);
    return number_format($num, 2, '.', '');
}
function excel_serial_to_ymd($serial) {
    try {
        $serial = (int)$serial;
        if ($serial <= 0) return null;
        $base = new DateTimeImmutable('1899-12-30', new DateTimeZone('Asia/Bangkok'));
        $dt   = $base->modify("+{$serial} days");
        return $dt ? $dt->format('Y-m-d') : null;
    } catch (Throwable $e) { return null; }
}
function date_only_th($keys) {
    $v = g($keys, '');
    if ($v === '' || $v === null) return null;
    if (preg_match('/^\d{3,6}$/', $v)) { // excel serial
        $ymd = excel_serial_to_ymd($v);
        if ($ymd) return $ymd;
    }
    if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $v, $m)) {
        $d  = str_pad($m[1], 2, '0', STR_PAD_LEFT);
        $mo = str_pad($m[2], 2, '0', STR_PAD_LEFT);
        return $m[3] . "-$mo-$d";
    }
    if (strpos($v, 'T') !== false) {
        try {
            $dt = new DateTimeImmutable($v);
            return $dt->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('Y-m-d');
        } catch (Throwable $e) {}
    }
    $ts = strtotime($v);
    if ($ts !== false) {
        return (new DateTimeImmutable('@'.$ts))->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('Y-m-d');
    }
    return $v; // fallback raw
}

/**
 * คง “รูปแบบจากไฟล์” ของเลขที่บัญชี:
 * - แปลง en/em dash เป็น '-'
 * - ลบอักขระล่องหน/zero-width
 * - trim ช่องว่างหัวท้าย
 * - ไม่บังคับแพทเทิร์น, ไม่ล้างขีด
 */
function keep_bank_format($input) {
    $s = (string)$input;
    // แทน en/em dash ด้วย '-' ปกติ
    $s = str_replace(["\u{2013}", "\u{2014}"], '-', $s);
    // ตัด zero-width chars
    $s = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $s);
    // trim
    $s = trim($s);
    return $s;
}

/* ---------------- required fields ---------------- */
$employee_code = g(['employee_code','code','emp_code']);
$employee_name = g(['employee_name','name','fullname']);
$pay_period    = g(['pay_period','period']); // อาจเป็น 'YYYY-MM' หรือสตริงช่วงงวด

if ($employee_code === '' || $employee_name === '' || $pay_period === '') {
    json_fail(400, 'ข้อมูลจำเป็นไม่ครบ: employee_code, employee_name, pay_period');
}

/* ---------------- resolve department (MID) ---------------- */
$department = g(['department','dept','section','department_name'], '');
if ($department === '') {
    $department = g(['unit_name','unit','unit_department'], '');
}
$department = is_string($department) ? trim($department) : (string)$department;

/* ---------------- session users ---------------- */
$created_by = (string)($_SESSION['user_id'] ?? '0');
$updated_by = $created_by;

/* ---------------- map payload -> table columns ---------------- */
$cols = [
    'pay_period'    => $pay_period,
    'employee_code' => $employee_code,
    'employee_name' => $employee_name,
    'department'    => $department,

    'start_work_date' => date_only_th(['start_work_date','start_date']),

    'daily_wage'  => money_str(['daily_wage','wage_per_day']),
    'work_days'   => (string)g(['work_days','days_worked'],'0'),
    'work_amount' => money_str(['work_amount','work_days_amount']),

    'special_holiday_days'   => (string)g(['special_holiday_days','special_days'],'0'),
    'special_holiday_amount' => money_str(['special_holiday_amount','special_amount']),
    'trad_holiday_days'      => (string)g(['trad_holiday_days','tradition_days','holiday_days'],'0'),
    'trad_holiday_amount'    => money_str(['trad_holiday_amount','tradition_amount','holiday_amount']),

    'pay75_days'   => (string)g(['pay75_days'],'0'),
    'pay75_amount' => money_str(['pay75_amount']),
    'pay50_days'   => (string)g(['pay50_days'],'0'),
    'pay50_amount' => money_str(['pay50_amount']),

    'ot1_hours'    => (string)g(['ot1_hours','ot_1_hours'],'0'),
    'ot1_amount'   => money_str(['ot1_amount','ot_1_amount']),
    'ot15_hours'   => (string)g(['ot15_hours','ot_1_5_hours','ot1_5_hours'],'0'),
    'ot15_amount'  => money_str(['ot15_amount','ot_1_5_amount','ot1_5_amount']),
    'ot15_35_hours'=> (string)g(['ot15_35_hours','ot_1_5_35_hours'],'0'),
    'ot15_35_amount'=> money_str(['ot15_35_amount','ot_1_5_35_amount']),
    'ot2_hours'    => (string)g(['ot2_hours','ot_2_hours'],'0'),
    'ot2_amount'   => money_str(['ot2_amount','ot_2_amount']),
    'ot3_hours'    => (string)g(['ot3_hours','ot_3_hours'],'0'),
    'ot3_amount'   => money_str(['ot3_amount','ot_3_amount']),
    'ot3_35_hours' => (string)g(['ot3_35_hours','ot_3_35_hours'],'0'),
    'ot3_35_amount'=> money_str(['ot3_35_amount','ot_3_35_amount']),

    'shift_morning_days'   => (string)g(['shift_morning_days'],'0'),
    'shift_morning_amount' => money_str(['shift_morning_amount']),
    'shift_afternoon_days'   => (string)g(['shift_afternoon_days'],'0'),
    'shift_afternoon_amount' => money_str(['shift_afternoon_amount']),
    'shift_night_days'   => (string)g(['shift_night_days'],'0'),
    'shift_night_amount' => money_str(['shift_night_amount']),

    'shift_a_days'   => (string)g(['shift_a_days'],'0'),
    'shift_a_amount' => money_str(['shift_a_amount']),
    'shift_b_days'   => (string)g(['shift_b_days'],'0'),
    'shift_b_amount' => money_str(['shift_b_amount']),
    'shift_c_days'   => (string)g(['shift_c_days'],'0'),
    'shift_c_amount' => money_str(['shift_c_amount']),

    'meal_allowance'     => money_str(['meal_allowance','lunch_allowance']),
    'meal_ot_allowance'  => money_str(['meal_ot_allowance','meal_ot']),
    'diligence_week'     => money_str(['diligence_week','weekly_diligence']),
    'diligence_month'    => money_str(['diligence_month','monthly_diligence']),
    'continuous_work_allowance'   => money_str(['continuous_work_allowance']),
    'evaluation_income_monthly'   => money_str(['evaluation_income_monthly','evaluation_income']),
    'special_income'     => money_str(['special_income','special']),
    'remote_allowance'   => money_str(['remote_allowance']),
    'vacation_refund'    => money_str(['vacation_refund']),

    'leave_vacation'  => money_str(['leave_vacation','vacation_amount']),
    'leave_sick'      => money_str(['leave_sick','sick_amount']),
    'leave_business'  => money_str(['leave_business','business_leave_amount']),
    'leave_merit'     => money_str(['leave_merit']),
    'leave_maternity' => money_str(['leave_maternity','maternity_fee']),

    'bonus'     => money_str(['bonus','bonus_amount']),
    'extrapay'  => money_str(['extrapay']),
    'incentive' => money_str(['incentive']),
    'special2'  => money_str(['special2','special_2']),

    'experience_allowance' => money_str(['experience_allowance']),
    'skill_allowance'      => money_str(['skill_allowance']),
    'per_diem'             => money_str(['per_diem','allowance']),
    'night_meal_allowance' => money_str(['night_meal_allowance']),
    'camera_allowance'     => money_str(['camera_allowance']),
    'paper_allowance'      => money_str(['paper_allowance']),
    'transport_self_allowance' => money_str(['transport_self_allowance']),
    'stain_allowance'      => money_str(['stain_allowance']),
    'heat_allowance'       => money_str(['heat_allowance']),
    'skill2_allowance'     => money_str(['skill2_allowance','skill_2_allowance']),
    'mixed_small_additions'=> g(['mixed_small_additions'],''),
    'position_driver_allowance' => money_str(['position_driver_allowance','driving_allowance']),
    'risk_machine_dust_allowance' => money_str(['risk_machine_dust_allowance','risk_allowance']),

    'retroactive'     => money_str(['retroactive','backpay']),
    'total_earnings'  => money_str(['total_earnings','total_income','income_total']),

    'deduct_ssf'              => money_str(['deduct_ssf','social_security','deduct_ss']),
    'deduct_uniform'          => money_str(['deduct_uniform']),
    'deduct_advance_repay'    => money_str(['deduct_advance_repay','advance_payment','deduct_advance']),
    'deduct_garnishment'      => money_str(['deduct_garnishment','deduct_legal']),
    'deduct_student_loan'     => money_str(['deduct_student_loan','student_loan']),
    'deduct_wirecut'          => money_str(['deduct_wirecut']),
    'deduct_other'            => money_str(['deduct_other']),
    'total_deductions'        => money_str(['total_deductions','total_deduction']),
    'net_pay'                 => money_str(['net_pay']),

    // ====== คงรูปแบบเลขบัญชีตามไฟล์ ======
    'bank_account_no' => keep_bank_format(g(['bank_account_no','account_number'])),

    'pay_date'        => date_only_th(['pay_date']),
    'company_name'    => g(['company_name']),
    'unit_name'       => g(['unit_name']),
    'pay_period_title'=> g(['pay_period_title']),
    'pay_date_title'  => g(['pay_date_title']),
    'employee_contact'=> g(['employee_contact','contact_person']),

    'created_by' => $created_by,
    'updated_by' => $updated_by,
];

/* ---------------- UPSERT SQL ---------------- */
$colNames = array_keys($cols);
$placeholders = implode(', ', array_fill(0, count($colNames), '?'));

$updates = [];
foreach ($colNames as $c) {
    if (in_array($c, ['created_by'])) continue;                // ไม่เขียนทับ created_by ตอน update
    if (in_array($c, ['pay_period','employee_code'])) continue; // อย่าอัปเดต key
    $updates[] = "`$c` = VALUES(`$c`)";
}
$updates[] = "`updated_at` = NOW()";

$sql = "INSERT INTO tb_payroll_minebea (`".implode('`,`', $colNames)."`)
        VALUES ($placeholders)
        ON DUPLICATE KEY UPDATE ".implode(', ', $updates);

try {
    if (!$stmt = $conn->prepare($sql)) {
        throw new Exception('Prepare failed: ' . $conn->error);
    }
    $vals = array_values($cols);
    $types = str_repeat('s', count($vals));
    if (!$stmt->bind_param($types, ...$vals)) {
        throw new Exception('Bind parameters failed');
    }
    if (!$stmt->execute()) {
        throw new Exception('Execute failed: ' . $stmt->error);
    }
    $affected  = $stmt->affected_rows;        // INSERT=1, UPDATE=2 (MariaDB อาจคืนค่าแตกต่าง)
    $upsert_id = $conn->insert_id ?: null;
    $stmt->close();

    $action = ($affected === 1) ? 'inserted' : 'updated';

    try {
        add_activity_log($conn, [
            'action'      => 'import_row_success',
            'entity_type' => 'payroll_minebea',
            'entity_id'   => $upsert_id,
            'details'     => [
                'result_action'  => $action,
                'employee_code'  => $cols['employee_code'],
                'employee_name'  => $cols['employee_name'],
                'pay_period'     => $cols['pay_period'],
                'unit_name'      => $cols['unit_name'],
                'department'     => $cols['department'],
                'company_name'   => $cols['company_name'],
                'net_pay'        => $cols['net_pay'],
                'bank_account_no'=> $cols['bank_account_no'],
            ]
        ]);
    } catch (Throwable $ex) {}

    json_ok([
        'message' => ($action === 'inserted' ? 'เพิ่มข้อมูลสำเร็จ' : 'อัปเดตข้อมูลสำเร็จ'),
        'action'  => $action,
        'id'      => $upsert_id
    ]);

} catch (Throwable $e) {

    try {
        add_activity_log($conn, [
            'action'      => 'import_row_failed',
            'entity_type' => 'payroll_minebea',
            'entity_id'   => null,
            'details'     => [
                'employee_code' => $employee_code ?? null,
                'employee_name' => $employee_name ?? null,
                'pay_period'    => $pay_period ?? null,
                'error'         => $e->getMessage()
            ]
        ]);
    } catch (Throwable $ex) {}

    error_log("Import Payroll MID Error: ".$e->getMessage()." in ".$e->getFile()." on line ".$e->getLine());
    json_fail(500, $e->getMessage());

} finally {
    if (isset($conn) && ($conn instanceof mysqli)) $conn->close();
}
