<?php

/**
 * Import (Insert/Update) BULK สำหรับตาราง tb_payroll_minebea (โปรไฟล์ MID)
 * - Unique: (employee_code, pay_period)
 * - map payload เหมือนโค้ดเดิมทุกบรรทัด
 * - INSERT ... ON DUPLICATE KEY UPDATE
 * - bulk 20 row / query
 * - behavior เดิม 100%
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
function json_ok($payload = [], $code = 200)
{
    http_response_code($code);
    echo json_encode(array_merge(['success' => true], $payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function json_fail($code, $msg)
{
    http_response_code($code);
    echo json_encode(['success' => false, 'message' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------------- DB ---------------- */
require_once('../../config/connect.php');
require_once('../../function/fx_logs.php');
$conn->query("SET time_zone = '+07:00'");
$conn->set_charset('utf8mb4');

/* ---------------- auth ---------------- */
$allowed_user_types = [9999, 999, 1];
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true || !in_array((int)($_SESSION['user_type'] ?? 0), $allowed_user_types)) {
    json_fail(403, 'ไม่มีสิทธิ์เข้าถึง');
}

/* ---------------- read JSON ---------------- */
$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    json_fail(400, 'Invalid JSON');
}

/* รองรับทั้ง single และ bulk */

/* รองรับทั้ง single และ bulk */
$rows = [];
if (isset($payload['rows']) && is_array($payload['rows'])) {
    $rows = $payload['rows'];
} elseif (is_array($payload)) {
    // Check if indexed array (bulk) OR assoc array (single)
    // If it has numeric key 0, assume bulk list
    if (isset($payload[0]) && is_array($payload[0])) {
        $rows = $payload;
    } else {
        $rows = [$payload];
    }
}
if (!$rows) {
    file_put_contents('debug_import.log', "ERROR: No rows found in payload\n", FILE_APPEND);
    json_ok(['message' => 'no data']);
}
file_put_contents('debug_import.log', "INFO: Parsed " . count($rows) . " rows to process.\n", FILE_APPEND);

/* ---------------- helpers (เดิมทั้งหมด) ---------------- */
function g($row, $keys, $default = '')
{
    foreach ((array)$keys as $k) {
        if (array_key_exists($k, $row) && $row[$k] !== null && $row[$k] !== '') {
            return is_string($row[$k]) ? trim($row[$k]) : $row[$k];
        }
    }
    return $default;
}
function money_str_v($v)
{
    if ($v === '' || $v === null) $v = '0';
    $num = (float)preg_replace('/[^\d\.\-]/', '', (string)$v);
    return number_format($num, 2, '.', '');
}
function excel_serial_to_ymd($serial)
{
    if (!is_numeric($serial)) return null;
    $base = new DateTimeImmutable('1899-12-30', new DateTimeZone('Asia/Bangkok'));
    return $base->modify("+{$serial} days")->format('Y-m-d');
}
function date_only_th_v($v)
{
    if ($v === '' || $v === null) return null;
    if (preg_match('/^\d{3,6}$/', $v)) return excel_serial_to_ymd($v);
    if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $v, $m)) {
        return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    }
    if (strpos($v, 'T') !== false) {
        return (new DateTimeImmutable($v))->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('Y-m-d');
    }
    $ts = strtotime($v);
    return $ts ? date('Y-m-d', $ts) : null;
}
function keep_bank_format_v($input)
{
    $s = (string)$input;
    $s = str_replace(["\u{2013}", "\u{2014}"], '-', $s);
    $s = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $s);
    return trim($s);
}

/* ================= columns (ตาม map เดิม 100%) ================= */
$columns = [
    'pay_period',
    'employee_code',
    'employee_name',
    'department',
    'start_work_date',
    'daily_wage',
    'work_days',
    'work_amount',
    'special_holiday_days',
    'special_holiday_amount',
    'trad_holiday_days',
    'trad_holiday_amount',
    'pay75_days',
    'pay75_amount',
    'pay50_days',
    'pay50_amount',
    'ot1_hours',
    'ot1_amount',
    'ot15_hours',
    'ot15_amount',
    'ot15_35_hours',
    'ot15_35_amount',
    'ot2_hours',
    'ot2_amount',
    'ot3_hours',
    'ot3_amount',
    'ot3_35_hours',
    'ot3_35_amount',
    'shift_morning_days',
    'shift_morning_amount',
    'shift_afternoon_days',
    'shift_afternoon_amount',
    'shift_night_days',
    'shift_night_amount',
    'shift_a_days',
    'shift_a_amount',
    'shift_b_days',
    'shift_b_amount',
    'shift_c_days',
    'shift_c_amount',
    'meal_allowance',
    'meal_ot_allowance',
    'diligence_week',
    'diligence_month',
    'continuous_work_allowance',
    'evaluation_income_monthly',
    'special_income',
    'remote_allowance',
    'vacation_refund',
    'leave_vacation',
    'leave_sick',
    'leave_business',
    'leave_merit',
    'leave_maternity',
    'bonus',
    'extrapay',
    'incentive',
    'special2',
    'experience_allowance',
    'skill_allowance',
    'per_diem',
    'night_meal_allowance',
    'camera_allowance',
    'paper_allowance',
    'transport_self_allowance',
    'stain_allowance',
    'heat_allowance',
    'skill2_allowance',
    'mixed_small_additions',
    'position_driver_allowance',
    'risk_machine_dust_allowance',
    'retroactive',
    'total_earnings',
    'deduct_ssf',
    'deduct_uniform',
    'deduct_advance_repay',
    'deduct_garnishment',
    'deduct_student_loan',
    'deduct_wirecut',
    'deduct_other',
    'total_deductions',
    'net_pay',
    'bank_account_no',
    'pay_date',
    'company_name',
    'unit_name',
    'pay_period_title',
    'pay_date_title',
    'employee_contact',
    'created_by',
    'updated_by'
];

/* ================= UPSERT SQL ================= */
$rowPH = '(' . implode(',', array_fill(0, count($columns), '?')) . ')';
$updates = [];
foreach ($columns as $c) {
    if (in_array($c, ['employee_code', 'pay_period', 'created_by'])) continue;
    $updates[] = "`$c` = VALUES(`$c`)";
}
$updates[] = "`updated_at` = NOW()";

$sqlTpl = "
INSERT INTO tb_payroll_minebea (`" . implode('`,`', $columns) . "`)
VALUES %s
ON DUPLICATE KEY UPDATE " . implode(', ', $updates);

/* ================= BULK ================= */
$BULK = 20;
$total = 0;

foreach (array_chunk($rows, $BULK) as $chunk) {
    $bind = [];
    $valuesSQL = [];

    foreach ($chunk as $r) {
        if (!g($r, ['employee_code']) || !g($r, ['employee_name']) || !g($r, ['pay_period'])) continue;

        $valuesSQL[] = $rowPH;

        /* ===== map payload เดิมทุกบรรทัด ===== */
        $created_by = (string)($_SESSION['user_id'] ?? '0');
        $updated_by = $created_by;

        $map = [
            'pay_period'    => g($r, ['pay_period']),
            'employee_code' => g($r, ['employee_code', 'code', 'emp_code']),
            'employee_name' => g($r, ['employee_name', 'name', 'fullname']),
            'department'    => trim(g($r, ['department', 'dept', 'section', 'department_name'], g($r, ['unit_name', 'unit', 'unit_department'], ''))),
            'start_work_date' => date_only_th_v(g($r, ['start_work_date', 'start_date'])),

            'daily_wage' => money_str_v(g($r, ['daily_wage', 'wage_per_day'])),
            'work_days'  => g($r, ['work_days', 'days_worked'], '0'),
            'work_amount' => money_str_v(g($r, ['work_amount', 'work_days_amount'])),

            'special_holiday_days'   => g($r, ['special_holiday_days', 'special_days'], '0'),
            'special_holiday_amount' => money_str_v(g($r, ['special_holiday_amount', 'special_amount'])),
            'trad_holiday_days'      => g($r, ['trad_holiday_days', 'tradition_days', 'holiday_days'], '0'),
            'trad_holiday_amount'    => money_str_v(g($r, ['trad_holiday_amount', 'tradition_amount', 'holiday_amount'])),

            'pay75_days' => g($r, ['pay75_days'], '0'),
            'pay75_amount' => money_str_v(g($r, ['pay75_amount'])),
            'pay50_days' => g($r, ['pay50_days'], '0'),
            'pay50_amount' => money_str_v(g($r, ['pay50_amount'])),

            'ot1_hours' => g($r, ['ot1_hours', 'ot_1_hours'], '0'),
            'ot1_amount' => money_str_v(g($r, ['ot1_amount', 'ot_1_amount'])),
            'ot15_hours' => g($r, ['ot15_hours', 'ot_1_5_hours', 'ot1_5_hours'], '0'),
            'ot15_amount' => money_str_v(g($r, ['ot15_amount', 'ot_1_5_amount', 'ot1_5_amount'])),
            'ot15_35_hours' => g($r, ['ot15_35_hours', 'ot_1_5_35_hours'], '0'),
            'ot15_35_amount' => money_str_v(g($r, ['ot15_35_amount', 'ot_1_5_35_amount'])),
            'ot2_hours' => g($r, ['ot2_hours', 'ot_2_hours'], '0'),
            'ot2_amount' => money_str_v(g($r, ['ot2_amount', 'ot_2_amount'])),
            'ot3_hours' => g($r, ['ot3_hours', 'ot_3_hours'], '0'),
            'ot3_amount' => money_str_v(g($r, ['ot3_amount', 'ot_3_amount'])),
            'ot3_35_hours' => g($r, ['ot3_35_hours', 'ot_3_35_hours'], '0'),
            'ot3_35_amount' => money_str_v(g($r, ['ot3_35_amount', 'ot_3_35_amount'])),

            'shift_morning_days' => g($r, ['shift_morning_days'], '0'),
            'shift_morning_amount' => money_str_v(g($r, ['shift_morning_amount'])),
            'shift_afternoon_days' => g($r, ['shift_afternoon_days'], '0'),
            'shift_afternoon_amount' => money_str_v(g($r, ['shift_afternoon_amount'])),
            'shift_night_days' => g($r, ['shift_night_days'], '0'),
            'shift_night_amount' => money_str_v(g($r, ['shift_night_amount'])),

            'shift_a_days' => g($r, ['shift_a_days'], '0'),
            'shift_a_amount' => money_str_v(g($r, ['shift_a_amount'])),
            'shift_b_days' => g($r, ['shift_b_days'], '0'),
            'shift_b_amount' => money_str_v(g($r, ['shift_b_amount'])),
            'shift_c_days' => g($r, ['shift_c_days'], '0'),
            'shift_c_amount' => money_str_v(g($r, ['shift_c_amount'])),

            'meal_allowance' => money_str_v(g($r, ['meal_allowance', 'lunch_allowance'])),
            'meal_ot_allowance' => money_str_v(g($r, ['meal_ot_allowance', 'meal_ot'])),
            'diligence_week' => money_str_v(g($r, ['diligence_week', 'weekly_diligence'])),
            'diligence_month' => money_str_v(g($r, ['diligence_month', 'monthly_diligence'])),

            'continuous_work_allowance' => money_str_v(g($r, ['continuous_work_allowance'])),
            'evaluation_income_monthly' => money_str_v(g($r, ['evaluation_income_monthly', 'evaluation_income'])),
            'special_income' => money_str_v(g($r, ['special_income', 'special'])),
            'remote_allowance' => money_str_v(g($r, ['remote_allowance'])),
            'vacation_refund' => money_str_v(g($r, ['vacation_refund'])),

            'leave_vacation' => money_str_v(g($r, ['leave_vacation', 'vacation_amount'])),
            'leave_sick' => money_str_v(g($r, ['leave_sick', 'sick_amount'])),
            'leave_business' => money_str_v(g($r, ['leave_business', 'business_leave_amount'])),
            'leave_merit' => money_str_v(g($r, ['leave_merit'])),
            'leave_maternity' => money_str_v(g($r, ['leave_maternity', 'maternity_fee'])),

            'bonus' => money_str_v(g($r, ['bonus', 'bonus_amount'])),
            'extrapay' => money_str_v(g($r, ['extrapay'])),
            'incentive' => money_str_v(g($r, ['incentive'])),
            'special2' => money_str_v(g($r, ['special2', 'special_2'])),

            'experience_allowance' => money_str_v(g($r, ['experience_allowance'])),
            'skill_allowance' => money_str_v(g($r, ['skill_allowance'])),
            'per_diem' => money_str_v(g($r, ['per_diem', 'allowance'])),
            'night_meal_allowance' => money_str_v(g($r, ['night_meal_allowance'])),
            'camera_allowance' => money_str_v(g($r, ['camera_allowance'])),
            'paper_allowance' => money_str_v(g($r, ['paper_allowance'])),
            'transport_self_allowance' => money_str_v(g($r, ['transport_self_allowance'])),
            'stain_allowance' => money_str_v(g($r, ['stain_allowance'])),
            'heat_allowance' => money_str_v(g($r, ['heat_allowance'])),
            'skill2_allowance' => money_str_v(g($r, ['skill2_allowance', 'skill_2_allowance'])),
            'mixed_small_additions' => g($r, ['mixed_small_additions'], ''),
            'position_driver_allowance' => money_str_v(g($r, ['position_driver_allowance', 'driving_allowance'])),
            'risk_machine_dust_allowance' => money_str_v(g($r, ['risk_machine_dust_allowance', 'risk_allowance'])),

            'retroactive' => money_str_v(g($r, ['retroactive', 'backpay'])),
            'total_earnings' => money_str_v(g($r, ['total_earnings', 'total_income', 'income_total'])),

            'deduct_ssf' => money_str_v(g($r, ['deduct_ssf', 'social_security', 'deduct_ss'])),
            'deduct_uniform' => money_str_v(g($r, ['deduct_uniform'])),
            'deduct_advance_repay' => money_str_v(g($r, ['deduct_advance_repay', 'advance_payment', 'deduct_advance'])),
            'deduct_garnishment' => money_str_v(g($r, ['deduct_garnishment', 'deduct_legal'])),
            'deduct_student_loan' => money_str_v(g($r, ['deduct_student_loan', 'student_loan'])),
            'deduct_wirecut' => money_str_v(g($r, ['deduct_wirecut'])),
            'deduct_other' => money_str_v(g($r, ['deduct_other'])),
            'total_deductions' => money_str_v(g($r, ['total_deductions', 'total_deduction'])),
            'net_pay' => money_str_v(g($r, ['net_pay'])),

            'bank_account_no' => keep_bank_format_v(g($r, ['bank_account_no', 'account_number'])),
            'pay_date' => date_only_th_v(g($r, ['pay_date'])),
            'company_name' => g($r, ['company_name']),
            'unit_name' => g($r, ['unit_name']),
            'pay_period_title' => g($r, ['pay_period_title']),
            'pay_date_title' => g($r, ['pay_date_title']),
            'employee_contact' => g($r, ['employee_contact', 'contact_person']),
            'created_by' => $created_by,
            'updated_by' => $updated_by,
        ];

        foreach ($columns as $c) $bind[] = $map[$c] ?? null;
        $total++;
    }

    if (!$valuesSQL) continue;


    // DEBUG LOG
    file_put_contents('debug_import.log', date('Y-m-d H:i:s') . " - Processing chunk of " . count($chunk) . " rows\n", FILE_APPEND);

    $sql = sprintf($sqlTpl, implode(',', $valuesSQL));

    // Log SQL (caution: large size)
    // file_put_contents('debug_import.log', "SQL: " . substr($sql, 0, 500) . "...\n", FILE_APPEND);

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $err = "Prepare failed: " . $conn->error;
        file_put_contents('debug_import.log', "ERROR: $err\nSQL: $sql\n", FILE_APPEND);
        json_fail(500, $err);
    }

    $stmt->bind_param(str_repeat('s', count($bind)), ...$bind);

    if (!$stmt->execute()) {
        $err = "Execute failed: " . $stmt->error;
        file_put_contents('debug_import.log', "ERROR: $err\n", FILE_APPEND);
        json_fail(500, $err);
    } else {
        file_put_contents('debug_import.log', "SUCCESS: Inserted/Updated rows. Affected: " . $stmt->affected_rows . "\n", FILE_APPEND);
    }
    $stmt->close();
}

json_ok([
    'message' => 'import success',
    'rows' => $total,
    'bulk' => 20
]);
