<?php

/**
 * Bulk Import Payroll Hitachi
 * - INSERT ... ON DUPLICATE KEY UPDATE
 * - Bulk 20 rows / 1 query
 * - Expect JSON array [{...},{...}]
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

if (!ini_get('date.timezone')) {
    date_default_timezone_set('Asia/Bangkok');
}

session_start();
header('Content-Type: application/json; charset=utf-8');

/* ================= helpers ================= */

function json_ok($payload = [], $code = 200)
{
    http_response_code($code);
    echo json_encode(['success' => true] + $payload, JSON_UNESCAPED_UNICODE);
    exit;
}
function json_fail($code, $msg)
{
    http_response_code($code);
    echo json_encode(['success' => false, 'message' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function money($v)
{
    $v = str_replace(',', '', (string)$v);
    return number_format((float)$v, 2, '.', '');
}

function excel_serial_to_ymd($serial)
{
    if (!is_numeric($serial)) return null;
    $base = new DateTimeImmutable('1899-12-30', new DateTimeZone('Asia/Bangkok'));
    return $base->modify("+" . (int)$serial . " days")->format('Y-m-d');
}

function date_th($v)
{
    if ($v === '' || $v === null) return null;

    if (preg_match('/^\d{3,6}$/', $v)) {
        return excel_serial_to_ymd($v);
    }
    if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $v, $m)) {
        return "{$m[3]}-" . str_pad($m[2], 2, '0', STR_PAD_LEFT) . "-" . str_pad($m[1], 2, '0', STR_PAD_LEFT);
    }
    if (($ts = strtotime($v)) !== false) {
        return date('Y-m-d', $ts);
    }
    return null;
}

/* ================= auth ================= */

$allowed_user_types = [9999, 999, 1];
if (
    !isset($_SESSION['login']) ||
    $_SESSION['login'] !== true ||
    !in_array((int)($_SESSION['user_type'] ?? 0), $allowed_user_types)
) {
    json_fail(403, 'ไม่มีสิทธิ์เข้าถึง');
}

/* ================= db ================= */

require_once('../../config/connect.php');
require_once('../../function/fx_logs.php');

if (!($conn instanceof mysqli)) {
    json_fail(500, 'DB connection error');
}

$conn->query("SET time_zone = '+07:00'");

/* ================= input ================= */

$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    json_fail(400, 'Invalid JSON');
}

/* รองรับทั้ง single และ bulk (ปรับให้เหมือน MID) */
$rows = [];
if (isset($payload['rows']) && is_array($payload['rows'])) {
    $rows = $payload['rows'];
} elseif (is_array($payload)) {
    // Check if indexed array (bulk) OR assoc array (single)
    if (isset($payload[0]) && is_array($payload[0])) {
        $rows = $payload;
    } else {
        $rows = [$payload];
    }
}

if (empty($rows)) {
    file_put_contents('debug_import_hitachi.log', date('Y-m-d H:i:s') . " - ERROR: No rows found in payload\n", FILE_APPEND);
    json_ok(['message' => 'no data']);
}
file_put_contents('debug_import_hitachi.log', date('Y-m-d H:i:s') . " - INFO: Parsed " . count($rows) . " rows to process.\n", FILE_APPEND);

$created_by = (string)($_SESSION['user_id'] ?? '0');
$BATCH_SIZE = 20;


/* ================= column map ================= */

$columns = [
    'employee_code',
    'employee_name',
    'sequence_no',
    'start_date',
    'department',
    'daily_wage',
    'work_days',
    'work_days_amount',
    'tradition_days',
    'tradition_amount',
    'holiday_hours_to_days',
    'holiday_amount',
    'ot_1_5_hours',
    'ot_1_5_amount',
    'ot_2_hours',
    'ot_2_amount',
    'ot_3_hours',
    'ot_3_amount',
    'shift_allowance',
    'car_allowance',
    'meal_allowance',
    'transport_allowance',
    'daily_diligence',
    'monthly_diligence',
    'cost_of_living',
    'risk_allowance',
    'sick_days',
    'sick_amount',
    'vacation_days',
    'vacation_amount',
    'business_leave_days',
    'business_leave_amount',
    'other_income',
    'maternity_fee',
    'bonus_amount',
    'pay75_days',
    'pay75_amount',
    'annual_diligence',
    'total_income',
    'deduct_ss',
    'deduct_advance',
    'deduct_uniform',
    'deduct_student_loan',
    'deduct_legal',
    'deduct_withholding_tax',
    'total_deduction',
    'net_pay',
    'account_number',
    'account_ins_deduct',
    'signature_status',
    'remark',
    'extra_info',
    'income_ss_base',
    'pay_period',
    'pay_date',
    'company_name',
    'unit_name',
    'pay_period_title',
    'pay_date_title',
    'employee_contact',
    'created_by'
];

$updateCols = array_diff($columns, ['employee_code', 'pay_period', 'created_by']);

/* ================= normalize ================= */

function normalize_row(array $r, string $created_by): array
{
    return [
        $r['employee_code'] ?? '',
        $r['employee_name'] ?? '',
        $r['sequence_no'] ?? '0',
        date_th($r['start_date'] ?? null),
        $r['department'] ?? null,

        money($r['daily_wage'] ?? 0),
        $r['work_days'] ?? '0',
        money($r['work_days_amount'] ?? 0),

        $r['tradition_days'] ?? '0',
        money($r['tradition_amount'] ?? 0),

        $r['holiday_hours_to_days'] ?? '0.00',
        money($r['holiday_amount'] ?? 0),

        $r['ot_1_5_hours'] ?? '0.00',
        money($r['ot_1_5_amount'] ?? 0),
        $r['ot_2_hours'] ?? '0.00',
        money($r['ot_2_amount'] ?? 0),
        $r['ot_3_hours'] ?? '0.00',
        money($r['ot_3_amount'] ?? 0),

        money($r['shift_allowance'] ?? 0),
        money($r['car_allowance'] ?? 0),
        money($r['meal_allowance'] ?? 0),
        money($r['transport_allowance'] ?? 0),

        money($r['daily_diligence'] ?? 0),
        money($r['monthly_diligence'] ?? 0),
        money($r['cost_of_living'] ?? 0),
        money($r['risk_allowance'] ?? 0),

        $r['sick_days'] ?? '0',
        money($r['sick_amount'] ?? 0),
        $r['vacation_days'] ?? '0',
        money($r['vacation_amount'] ?? 0),

        $r['business_leave_days'] ?? '0',
        money($r['business_leave_amount'] ?? 0),

        money($r['other_income'] ?? 0),
        money($r['maternity_fee'] ?? 0),
        money($r['bonus_amount'] ?? 0),

        $r['pay75_days'] ?? '0',
        money($r['pay75_amount'] ?? 0),
        money($r['annual_diligence'] ?? 0),

        money($r['total_income'] ?? 0),

        money($r['deduct_ss'] ?? 0),
        money($r['deduct_advance'] ?? 0),
        money($r['deduct_uniform'] ?? 0),
        money($r['deduct_student_loan'] ?? 0),
        money($r['deduct_legal'] ?? 0),
        money($r['deduct_withholding_tax'] ?? 0),

        money($r['total_deduction'] ?? 0),
        money($r['net_pay'] ?? 0),

        $r['account_number'] ?? null,
        $r['account_ins_deduct'] ?? null,
        $r['signature_status'] ?? '0',
        $r['remark'] ?? null,
        $r['extra_info'] ?? null,

        money($r['income_ss_base'] ?? 0),

        $r['pay_period'] ?? '',
        date_th($r['pay_date'] ?? null),

        $r['company_name'] ?? null,
        $r['unit_name'] ?? null,
        date_th($r['pay_period_title'] ?? null),
        date_th($r['pay_date_title'] ?? null),
        $r['employee_contact'] ?? null,

        $created_by
    ];
}

/* ================= bulk upsert ================= */

function bulk_upsert(mysqli $conn, array $rows, array $columns, array $updateCols)
{
    // DEBUG LOG
    file_put_contents('debug_import_hitachi.log', date('Y-m-d H:i:s') . " - Processing batch of " . count($rows) . " rows\n", FILE_APPEND);

    $placeholders = '(' . implode(',', array_fill(0, count($columns), '?')) . ')';
    $valuesSql = implode(',', array_fill(0, count($rows), $placeholders));

    $updates = [];
    foreach ($updateCols as $c) {
        $updates[] = "$c = VALUES($c)";
    }
    $updates[] = "updated_by = VALUES(created_by)";
    $updates[] = "updated_at = NOW()";

    $sql = "
        INSERT INTO tb_payroll_hitachi (" . implode(',', $columns) . ")
        VALUES $valuesSql
        ON DUPLICATE KEY UPDATE " . implode(',', $updates);

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $err = "Prepare failed: " . $conn->error;
        file_put_contents('debug_import_hitachi.log', "ERROR: $err\n", FILE_APPEND);
        throw new Exception($err);
    }

    $bind = [];
    foreach ($rows as $r) {
        foreach ($r as $v) {
            $bind[] = $v;
        }
    }

    $types = str_repeat('s', count($bind));
    $stmt->bind_param($types, ...$bind);

    if (!$stmt->execute()) {
        $err = "Execute failed: " . $stmt->error;
        file_put_contents('debug_import_hitachi.log', "ERROR: $err\n", FILE_APPEND);
        throw new Exception($err);
    } else {
        file_put_contents('debug_import_hitachi.log', "SUCCESS: Inserted/Updated rows. Affected: " . $stmt->affected_rows . "\n", FILE_APPEND);
    }
    $stmt->close();
}


/* ================= run ================= */

try {
    $conn->begin_transaction();

    $batch = [];
    foreach ($rows as $r) {
        $batch[] = normalize_row($r, $created_by);

        if (count($batch) === $BATCH_SIZE) {
            bulk_upsert($conn, $batch, $columns, $updateCols);
            $batch = [];
        }
    }

    if ($batch) {
        bulk_upsert($conn, $batch, $columns, $updateCols);
    }

    $conn->commit();

    json_ok(['message' => 'Import สำเร็จ', 'rows' => count($rows)]);
} catch (Throwable $e) {
    $conn->rollback();
    error_log($e->getMessage());
    json_fail(500, 'Import ล้มเหลว');
} finally {
    $conn->close();
}
