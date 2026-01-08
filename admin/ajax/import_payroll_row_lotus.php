<?php
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

if (!ini_get('date.timezone')) {
    date_default_timezone_set('Asia/Bangkok');
}

session_start();
header('Content-Type: application/json; charset=utf-8');

/* ================= JSON helpers ================= */
function json_ok($payload = [], $code = 200)
{
    http_response_code($code);
    echo json_encode(array_merge(['success' => true], $payload), JSON_UNESCAPED_UNICODE);
    exit;
}
function json_fail($code, $msg)
{
    http_response_code($code);
    echo json_encode(['success' => false, 'message' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ================= Auth ================= */
$allowed_user_types = [9999, 999, 1];
if (
    !isset($_SESSION['login']) || $_SESSION['login'] !== true ||
    !in_array((int)($_SESSION['user_type'] ?? 0), $allowed_user_types)
) {
    json_fail(403, 'ไม่มีสิทธิ์เข้าถึง');
}

/* ================= DB ================= */
require_once('../../config/connect.php');
require_once('../../function/fx_logs.php');
$conn->query("SET time_zone = '+07:00'");

/* ================= Input ================= */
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
    file_put_contents('debug_import_lotus.log', date('Y-m-d H:i:s') . " - ERROR: No rows found in payload\n", FILE_APPEND);
    json_ok(['message' => 'no data']);
}
file_put_contents('debug_import_lotus.log', date('Y-m-d H:i:s') . " - INFO: Parsed " . count($rows) . " rows to process.\n", FILE_APPEND);


/* ================= Helpers ================= */
function v($row, $k, $def = '')
{
    if (!isset($row[$k])) return $def;
    return trim((string)$row[$k]);
}

function date_only($v)
{
    if ($v === '' || $v === null) return null;

    if (preg_match('/^\d{3,6}$/', $v)) {
        $base = new DateTimeImmutable('1899-12-30', new DateTimeZone('Asia/Bangkok'));
        return $base->modify("+{$v} days")->format('Y-m-d');
    }

    if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $v, $m)) {
        return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    }

    if (strpos($v, 'T') !== false) {
        return (new DateTimeImmutable($v))->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('Y-m-d');
    }

    $ts = strtotime($v);
    return $ts ? date('Y-m-d', $ts) : null;
}

/* ================= Column list ================= */
$columns = [
    'employee_code',
    'employee_name',
    'sequence_no',
    'start_date',
    'daily_wage',
    'department',
    'account_number',
    'work_days',
    'work_days_amount',
    'covid_quarantine_days',
    'covid_quarantine_amount',
    'tradition_days',
    'tradition_amount',
    'ot_1_hours',
    'ot_1_amount',
    'ot_1_5_hours',
    'ot_1_5_amount',
    'ot_2_hours',
    'ot_2_amount',
    'ot_3_hours',
    'ot_3_amount',
    'shift_a_26',
    'shift_b_45',
    'shift_c_90',
    'shift_d_49',
    'shift_n_113',
    'shift_dn_tn_ac_amount',
    'shift_tab_bc_am_amount',
    'transport_allowance',
    'sick_days',
    'sick_amount',
    'vacation_days',
    'vacation_amount',
    'cost_of_living',
    'driving_allowance',
    'diligence_allowance_day',
    'diligence_allowance_week',
    'special_diligence',
    'meal_allowance',
    'covid_support',
    'frozen_allowance',
    'other_diligence',
    'allowance',
    'total_income',
    'social_security',
    'student_loan',
    'medical_checkup',
    'advance_payment',
    'total_deduction',
    'net_pay',
    'signature_status',
    'pay_period',
    'pay_date',
    'company_name',
    'unit_name',
    'pay_period_title',
    'pay_date_title',
    'employee_contact',
    'created_by',
    'updated_by'
];

$updateCols = array_diff($columns, ['employee_code', 'pay_period', 'created_by']);

/* ================= Build SQL ================= */
$placeholders = '(' . implode(',', array_fill(0, count($columns), '?')) . ')';
$updateSQL = implode(', ', array_map(fn($c) => "$c=VALUES($c)", $updateCols));

$sql = "
INSERT INTO tb_payroll_data (" . implode(',', $columns) . ")
VALUES %s
ON DUPLICATE KEY UPDATE
$updateSQL,
updated_at = NOW()
";

/* ================= Bulk (20 rows) ================= */
$chunkSize = 20;
$chunks = array_chunk($rows, $chunkSize);

$total = 0;

foreach ($chunks as $chunk) {
    $bind = [];
    $valuesSQL = [];

    foreach ($chunk as $row) {
        if (!v($row, 'employee_code') || !v($row, 'employee_name')) continue;

        $valuesSQL[] = $placeholders;

        foreach ($columns as $c) {
            switch ($c) {
                case 'start_date':
                case 'pay_date':
                case 'pay_period_title':
                case 'pay_date_title':
                    $bind[] = date_only(v($row, $c));
                    break;
                case 'created_by':
                case 'updated_by':
                    $bind[] = (string)($_SESSION['user_id'] ?? 0);
                    break;
                default:
                    $bind[] = v($row, $c);
            }
        }
        $total++;
    }

    if (!$valuesSQL) continue;

    // DEBUG LOG
    file_put_contents('debug_import_lotus.log', date('Y-m-d H:i:s') . " - Processing chunk of " . count($chunk) . " rows\n", FILE_APPEND);

    $finalSQL = sprintf($sql, implode(',', $valuesSQL));
    $stmt = $conn->prepare($finalSQL);
    if (!$stmt) {
        $err = "Prepare failed: " . $conn->error;
        file_put_contents('debug_import_lotus.log', "ERROR: $err\nSQL: $finalSQL\n", FILE_APPEND);
        json_fail(500, $err);
    }

    $types = str_repeat('s', count($bind));
    $stmt->bind_param($types, ...$bind);

    if (!$stmt->execute()) {
        $err = "Execute failed: " . $stmt->error;
        file_put_contents('debug_import_lotus.log', "ERROR: $err\n", FILE_APPEND);
        json_fail(500, $err);
    } else {
        file_put_contents('debug_import_lotus.log', "SUCCESS: Inserted/Updated rows. Affected: " . $stmt->affected_rows . "\n", FILE_APPEND);
    }
    $stmt->close();
}


/* ================= LOG ================= */
try {
    add_activity_log($conn, [
        'action' => 'import_bulk_success',
        'entity_type' => 'payroll_lotus',
        'entity_id' => null,
        'details' => [
            'rows' => $total,
            'mode' => 'bulk_upsert'
        ]
    ]);
} catch (Throwable $e) {
}

json_ok([
    'message' => 'import success',
    'rows' => $total,
    'mode' => 'bulk 20 rows / query'
]);
