<?php
// view_salary_slip.php
define('SECURE_ACCESS', true);
define('DEBUG', false);
ini_set('display_errors', DEBUG ? 1 : 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

session_start();
require_once __DIR__ . '/../config/connect.php';

// (ถ้าต้องล็อกอินก่อนดูสลิป ให้เปิดบรรทัดนี้)
// if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) { header('Location: ../view/login.php'); exit; }

/* ============ Helpers ============ */
function safe($v, $d='-'){ return ($v===null || $v==='') ? $d : $v; }
function fmt($n){
    if ($n===null || $n==='') return '0.00';
    $s = str_replace(',', '', (string)$n);
    $v = (float)$s;
    return number_format($v, 2);
}
function is_zero_like($v){
    if ($v===null || $v==='') return true;
    $s = str_replace(',', '', trim((string)$v));
    if ($s==='' || $s==='0' || $s==='0.0' || $s==='0.00' || $s==='-0' || $s==='-0.00') return true;
    return abs((float)$s) == 0.0;
}
function thai_date_long_from_any($dateStr) {
    if (empty($dateStr) || $dateStr === '0000-00-00') return '-';
    $normalized = str_replace('/', '-', trim($dateStr));
    $ts = strtotime($normalized);
    if ($ts === false) return $dateStr;
    $months = ['มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
    $d = date('d', $ts);
    $m = $months[(int)date('n', $ts) - 1];
    $y = (int)date('Y', $ts) + 543;
    return $d . ' ' . $m . ' ' . $y;
}
function format_pay_period_th($pay_period_raw) {
    if (!$pay_period_raw) return '-';
    $parts = preg_split('/\s*-\s*/', trim($pay_period_raw));
    if (count($parts) !== 2) return $pay_period_raw;
    $start = thai_date_long_from_any($parts[0]);
    $end   = thai_date_long_from_any($parts[1]);
    return $start . ' - ' . $end;
}
function fmt_bank($raw){
    $digits = preg_replace('/\D/', '', (string)$raw);
    if (strlen($digits) === 10) {
        return substr($digits,0,3).'-'.substr($digits,3,1).'-'.substr($digits,4,5).'-'.substr($digits,9,1);
    }
    return $raw === null || $raw === '' ? '-' : $raw;
}

/* ============ Inputs ============ */
$id  = isset($_GET['id'])  ? (int)$_GET['id'] : 0;
$src = isset($_GET['src']) ? strtolower(trim($_GET['src'])) : 'lotus';
if ($id <= 0) { http_response_code(400); echo 'Invalid id'; exit; }

$table = 'tb_payroll_data';
if ($src === 'hitachi') $table = 'tb_payroll_hitachi';
if ($src === 'minebea') $table = 'tb_payroll_minebea';

/* ============ Load row ============ */
$sql  = "SELECT t.*, CONCAT_WS(' ', u.user_firstname, u.user_lastname) AS created_by_name
         FROM {$table} t
         LEFT JOIN tb_user u ON u.user_id = t.created_by
         WHERE t.id = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) { http_response_code(500); echo 'Prepare failed'; exit; }
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();
$D = $res ? $res->fetch_assoc() : null;
$stmt->close();
if (!$D) { http_response_code(404); echo 'ไม่พบข้อมูล'; exit; }

/* ============ Derived values ============ */
$pay_period_th = format_pay_period_th($D['pay_period'] ?? ($D['pay_period_title'] ?? ''));
$pay_date_th   = thai_date_long_from_any($D['pay_date'] ?? '');
$acc_display   = fmt_bank($D['account_number'] ?? ($D['bank_account_no'] ?? ''));

/* ยอดรวม (ชื่อคอลัมน์ต่างกันใน minebea) */
if ($src === 'minebea') {
    $sum_income = (float)($D['total_earnings']    ?? 0);
    $sum_deduct = (float)($D['total_deductions']  ?? 0);
    $net_pay    = (float)($D['net_pay']           ?? ($sum_income - $sum_deduct));
} else {
    $sum_income = (float)($D['total_income']      ?? 0);
    $sum_deduct = (float)($D['total_deduction']   ?? 0);
    $net_pay    = (float)($D['net_pay']           ?? ($sum_income - $sum_deduct));
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Payslip</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;600;700&display=swap" rel="stylesheet">
<style>
    body{font-family:'Kanit',sans-serif;background:#95d8e5;margin:0;padding:24px;color:#222}
    .slip-wrap { background:#fff; border-radius:10px; border:1px solid #e5e7eb; padding:18px; max-width:820px; margin:0 auto; box-shadow:0 10px 24px rgba(0,0,0,.06); }
    .slip-header { text-align:center; border-bottom:2px solid #333; padding-bottom:10px; margin-bottom:14px; }
    .slip-header .company-name { font-size:18px; font-weight:700; }
    .slip-header .unit-name { font-size:12px; color:#666; }
    .slip-header .slip-title { font-size:13px; color:#666; font-weight:600; }
    .slip-info { display:grid; grid-template-columns:1fr 1fr; gap:12px; background:#f8f9fa; border:1px solid #e5e7eb; border-radius:8px; padding:10px; margin-bottom:12px; font-size:12px; }
    .info-row { display:flex; justify-content:space-between; padding:4px 0; border-bottom:1px solid #eee; }
    .info-row:last-child { border-bottom:0; }
    .slip-table { width:100%; border-collapse:collapse; font-size:12px; margin-bottom:8px; page-break-inside:auto; }
    .slip-table th { background:#333; color:#fff; padding:6px 8px; text-align:left; }
    .slip-table td { padding:6px 8px; border-bottom:1px solid #eee; }
    .section-head { text-align:center; background:#ff3333; color:#fff; font-weight:700; }
    .amount { text-align:right; font-weight:600; }
    .summary-box { background:#f0f8ff; border:2px solid #0d6efd; border-radius:8px; padding:10px; }
    .summary-row { display:flex; justify-content:space-between; padding:4px 0; border-bottom:1px solid #dee2e6; font-size:12px; }
    .summary-row:last-child { border-bottom:none; font-weight:700; color:#0d6efd; }
    .amount-words { background:#fff3cd; border:1px solid #ffeaa7; border-radius:6px; padding:6px; text-align:center; margin:8px 0; font-size:12px; font-weight:600; }
    .contact-box { background:#f8f9fa; border:1px solid #dee2e6; border-radius:6px; padding:6px; text-align:center; font-size:11px; color:#666; }
    @media print{ body{padding:0;background:#fff} .slip-wrap{box-shadow:none;border:0;max-width:100%;} }


    /* ===== Snow Effect ===== */
    #snow-canvas {
        position: fixed;
        top: 0;
        left: 0;
        width: 100vw;
        height: 100vh;
        pointer-events: none; /* ไม่บังการคลิก */
        z-index: 9999;
    }
</style>
</head>
<body>
<canvas id="snow-canvas"></canvas>

<div class="slip-wrap" id="slip">
    <div class="slip-header">
        <img src="../assets/img/logo.png" alt="" style="width:70px;height:auto;" onerror="this.style.display='none'">
        <div class="company-name"><?= htmlspecialchars(safe($D['company_name'],'S.T.M. PRO SERVICE CO., LTD.')); ?></div>
        <div class="unit-name"><?= htmlspecialchars($D['unit_name'] ?? ''); ?></div>
        <div class="slip-title">ใบจ่ายเงินเดือน / PAYSLIP</div>
    </div>

    <div class="slip-info">
        <div>
            <div class="info-row"><div>รหัสพนักงาน</div><div><strong><?= htmlspecialchars($D['employee_code']); ?></strong></div></div>
            <div class="info-row"><div>ชื่อ-นามสกุล</div><div><?= htmlspecialchars($D['employee_name']); ?></div></div>
            <div class="info-row"><div>แผนก</div><div><?= htmlspecialchars($D['department'] ?? '-'); ?></div></div>
        </div>
        <div>
            <div class="info-row"><div>งวดเงินเดือน</div><div><?= htmlspecialchars($pay_period_th); ?></div></div>
            <div class="info-row"><div>วันที่จ่าย</div><div><?= htmlspecialchars($pay_date_th); ?></div></div>
            <div class="info-row"><div>เลขที่บัญชี</div><div><?= htmlspecialchars($acc_display); ?></div></div>
        </div>
    </div>

    <?php
    /* ========== Render tables by source (โครงเดียวกับ payroll_list.php) ========== */

    function row_income($label, $qty, $amount){
        if (is_zero_like($amount)) return '';
        $qStr = ($qty===null || $qty==='') ? '-' : $qty;
        return "<tr><td>{$label}</td><td class=\"amount\">{$qStr}</td><td class=\"amount\">".fmt($amount)."</td></tr>";
    }
    function row_deduct($label, $amount){
        if (is_zero_like($amount)) return '';
        return "<tr><td>{$label}</td><td class=\"amount\">".fmt($amount)."</td></tr>";
    }

    $html_income = '';
    $html_deduct = '';

    if ($src === 'hitachi') {
        // รายได้
        $html_income .= row_income('ค่าแรง (วันทำงาน)',        $D['work_days'] ?? '',          $D['work_days_amount'] ?? '');
        $html_income .= row_income('วันหยุดประเพณี',           $D['tradition_days'] ?? '',      $D['tradition_amount'] ?? '');
        $html_income .= row_income('ชม. วันหยุด (แปลงเป็นวัน)', $D['holiday_hours_to_days'] ?? '', $D['holiday_amount'] ?? '');
        $html_income .= row_income('OT 1.5 เท่า (ชม.)',        $D['ot_1_5_hours'] ?? '',        $D['ot_1_5_amount'] ?? '');
        $html_income .= row_income('OT 2 เท่า (ชม.)',          $D['ot_2_hours'] ?? '',          $D['ot_2_amount'] ?? '');
        $html_income .= row_income('OT 3 เท่า (ชม.)',          $D['ot_3_hours'] ?? '',          $D['ot_3_amount'] ?? '');
        $html_income .= row_income('ค่ากะ',                     '-',                               $D['shift_allowance'] ?? '');
        $html_income .= row_income('ค่ารถ',                     '-',                               $D['car_allowance'] ?? '');
        $html_income .= row_income('ค่าอาหาร',                  '-',                               $D['meal_allowance'] ?? '');
        $html_income .= row_income('ค่าเดินทาง',                '-',                               $D['transport_allowance'] ?? '');
        $html_income .= row_income('เบี้ยขยันรายวัน',           '-',                               $D['daily_diligence'] ?? '');
        $html_income .= row_income('เบี้ยขยันรายเดือน',         '-',                               $D['monthly_diligence'] ?? '');
        $html_income .= row_income('ค่าครองชีพ',                '-',                               $D['cost_of_living'] ?? '');
        $html_income .= row_income('ค่าเสี่ยงภัย',               '-',                               $D['risk_allowance'] ?? '');
        $html_income .= row_income('วันลาป่วย',                 $D['sick_days'] ?? '',            $D['sick_amount'] ?? '');
        $html_income .= row_income('วันลาพักร้อน',              $D['vacation_days'] ?? '',        $D['vacation_amount'] ?? '');
        $html_income .= row_income('ลากิจจำเป็น',               $D['business_leave_days'] ?? '',  $D['business_leave_amount'] ?? '');
        $html_income .= row_income('อื่นๆ',                      '-',                               $D['other_income'] ?? '');
        $html_income .= row_income('ค่าคลอด',                    '-',                               $D['maternity_fee'] ?? '');
        $html_income .= row_income('โบนัส',                      '-',                               $D['bonus_amount'] ?? '');
        $html_income .= row_income('จ่ายค่าแรง 75% (วัน)',      $D['pay75_days'] ?? '',           $D['pay75_amount'] ?? '');
        $html_income .= row_income('(เบี้ยขยันปี)',              '-',                               $D['annual_diligence'] ?? '');

        // หัก
        $html_deduct .= row_deduct('ปกส.',           $D['deduct_ss'] ?? '');
        $html_deduct .= row_deduct('เบิกล่วงหน้า',   $D['deduct_advance'] ?? '');
        $html_deduct .= row_deduct('ค่าชุด',         $D['deduct_uniform'] ?? '');
        $html_deduct .= row_deduct('หัก / กยศ.',     $D['deduct_student_loan'] ?? '');
        $html_deduct .= row_deduct('กรมบังคับคดี',   $D['deduct_legal'] ?? '');
        $html_deduct .= row_deduct('ภงด.',           $D['deduct_withholding_tax'] ?? '');
    }
    elseif ($src === 'minebea') {
        // รายได้
        $html_income .= row_income('ค่าแรง (วันทำงาน)',        $D['work_days'] ?? '',            $D['work_amount'] ?? '');
        $html_income .= row_income('วันหยุดพิเศษ',              $D['special_holiday_days'] ?? '', $D['special_holiday_amount'] ?? '');
        $html_income .= row_income('วันหยุดประเพณี',           $D['trad_holiday_days'] ?? '',    $D['trad_holiday_amount'] ?? '');
        $html_income .= row_income('จ่าย 75% (วัน)',            $D['pay75_days'] ?? '',           $D['pay75_amount'] ?? '');
        $html_income .= row_income('จ่าย 50% (วัน)',            $D['pay50_days'] ?? '',           $D['pay50_amount'] ?? '');
        $html_income .= row_income('OT 1.0 เท่า (ชม.)',        $D['ot1_hours'] ?? '',            $D['ot1_amount'] ?? '');
        $html_income .= row_income('OT 1.5 เท่า (ชม.)',        $D['ot15_hours'] ?? '',           $D['ot15_amount'] ?? '');
        $html_income .= row_income('OT 1.5 เท่า (3.5) ชม.',    $D['ot15_35_hours'] ?? '',        $D['ot15_35_amount'] ?? '');
        $html_income .= row_income('OT 2.0 เท่า (ชม.)',        $D['ot2_hours'] ?? '',            $D['ot2_amount'] ?? '');
        $html_income .= row_income('OT 3.0 เท่า (ชม.)',        $D['ot3_hours'] ?? '',            $D['ot3_amount'] ?? '');
        $html_income .= row_income('OT 3.0 เท่า (3.5) ชม.',    $D['ot3_35_hours'] ?? '',         $D['ot3_35_amount'] ?? '');
        $html_income .= row_income('ค่ากะเช้า',                 $D['shift_morning_days'] ?? '',   $D['shift_morning_amount'] ?? '');
        $html_income .= row_income('ค่ากะบ่าย',                 $D['shift_afternoon_days'] ?? '', $D['shift_afternoon_amount'] ?? '');
        $html_income .= row_income('ค่ากะดึก',                  $D['shift_night_days'] ?? '',     $D['shift_night_amount'] ?? '');
        $html_income .= row_income('กะ A',                       $D['shift_a_days'] ?? '',         $D['shift_a_amount'] ?? '');
        $html_income .= row_income('กะ B',                       $D['shift_b_days'] ?? '',         $D['shift_b_amount'] ?? '');
        $html_income .= row_income('กะ C',                       $D['shift_c_days'] ?? '',         $D['shift_c_amount'] ?? '');
        $html_income .= row_income('ค่าอาหาร',                  '-',                               $D['meal_allowance'] ?? '');
        $html_income .= row_income('ค่าอาหาร OT',               '-',                               $D['meal_ot_allowance'] ?? '');
        $html_income .= row_income('เบี้ยขยัน/วิค',             '-',                               $D['diligence_week'] ?? '');
        $html_income .= row_income('เบี้ยขยันรายเดือน',         '-',                               $D['diligence_month'] ?? '');
        $html_income .= row_income('ค่าทำงานต่อเนื่อง',         '-',                               $D['continuous_work_allowance'] ?? '');
        $html_income .= row_income('เงินประเมิน (รายเดือน)',    '-',                               $D['evaluation_income_monthly'] ?? '');
        $html_income .= row_income('เงินพิเศษ',                 '-',                               $D['special_income'] ?? '');
        $html_income .= row_income('ค่าพลัดถิ่น',               '-',                               $D['remote_allowance'] ?? '');
        $html_income .= row_income('คืนพักร้อน',                '-',                               $D['vacation_refund'] ?? '');
        $html_income .= row_income('ลาพักร้อน',                 '-',                              $D['leave_vacation'] ?? '');
        $html_income .= row_income('ลาป่วย',                     '-',                             $D['leave_sick'] ?? '');
        $html_income .= row_income('ลากิจ',                       '-',                            $D['leave_business'] ?? '');
        $html_income .= row_income('ลาเมตราจิต',                  '-',                               $D['leave_merit'] ?? '');
        $html_income .= row_income('ลาคลอด',                     '-',                               $D['leave_maternity'] ?? '');
        $html_income .= row_income('โบนัส',                       '-',                               $D['bonus'] ?? '');
        $html_income .= row_income('Extrapay',                    '-',                               $D['extrapay'] ?? '');
        $html_income .= row_income('Incentive',                   '-',                               $D['incentive'] ?? '');
        $html_income .= row_income('Special',                     '-',                               $D['special2'] ?? '');
        $html_income .= row_income('ค่าเบี้ยประสบการณ์',        '-',                               $D['experience_allowance'] ?? '');
        $html_income .= row_income('ค่าความชำนาญ',               '-',                               $D['skill_allowance'] ?? '');
        $html_income .= row_income('ค่าเบี้ยเลี้ยง',             '-',                               $D['per_diem'] ?? '');
        $html_income .= row_income('ค่าอาหารกะดึก',               '-',                               $D['night_meal_allowance'] ?? '');
        $html_income .= row_income('ค่ากล้อง',                   '-',                               $D['camera_allowance'] ?? '');
        $html_income .= row_income('ค่ากระดาษ',                  '-',                               $D['paper_allowance'] ?? '');
        $html_income .= row_income('ค่ารถ (เดินทางเอง)',         '-',                               $D['transport_self_allowance'] ?? '');
        $html_income .= row_income('ค่าเปื้อน',                  '-',                               $D['stain_allowance'] ?? '');
        $html_income .= row_income('ค่าร้อน',                    '-',                               $D['heat_allowance'] ?? '');
        $html_income .= row_income('ค่าทักษะ',                   '-',                               $D['skill2_allowance'] ?? '');
        $html_income .= row_income('เงินเพิ่ม/อื่นๆ (รวม)',       '-',                               $D['mixed_small_additions'] ?? '');
        $html_income .= row_income('ค่าตำแหน่ง/ค่าขับรถ',        '-',                               $D['position_driver_allowance'] ?? '');
        $html_income .= row_income('ค่าความเสี่ยง/ค่ายืนเครื่อง/ค่าฝุ่น', '-',                  $D['risk_machine_dust_allowance'] ?? '');
        $html_income .= row_income('ย้อนหลัง',                    '-',                               $D['retroactive'] ?? '');

        // หัก
        $html_deduct .= row_deduct('ปกส.',            $D['deduct_ssf'] ?? '');
        $html_deduct .= row_deduct('ค่าชุด',          $D['deduct_uniform'] ?? '');
        $html_deduct .= row_deduct('ชำระคืนเบิกล่วงหน้า', $D['deduct_advance_repay'] ?? '');
        $html_deduct .= row_deduct('ชำระหนี้บังคับคดี',  $D['deduct_garnishment'] ?? '');
        $html_deduct .= row_deduct('ชำระหนี้ กยศ.',      $D['deduct_student_loan'] ?? '');
        $html_deduct .= row_deduct('หักสาย',             $D['deduct_wirecut'] ?? '');
        $html_deduct .= row_deduct('อื่นๆ',              $D['deduct_other'] ?? '');
    }
    else { // lotus (tb_payroll_data)
        $html_income .= row_income('ค่าแรง (วันทำงาน)',           $D['work_days'] ?? '',            $D['work_days_amount'] ?? '');
        $html_income .= row_income('กักตัว Covid 19',              $D['covid_quarantine_days'] ?? '',$D['covid_quarantine_amount'] ?? '');
        $html_income .= row_income('วันประเพณี',                   $D['tradition_days'] ?? '',       $D['tradition_amount'] ?? '');
        $html_income .= row_income('OT 1.0 ชม.',                   $D['ot_1_hours'] ?? '',           $D['ot_1_amount'] ?? '');
        $html_income .= row_income('OT 1.5 ชม.',                   $D['ot_1_5_hours'] ?? '',         $D['ot_1_5_amount'] ?? '');
        $html_income .= row_income('OT 2.0 ชม.',                   $D['ot_2_hours'] ?? '',           $D['ot_2_amount'] ?? '');
        $html_income .= row_income('OT 3.0 ชม.',                   $D['ot_3_hours'] ?? '',           $D['ot_3_amount'] ?? '');
        $html_income .= row_income('กะเช้า A',                     '-',                               $D['shift_a_26'] ?? '');
        $html_income .= row_income('กะบ่าย B',                     '-',                               $D['shift_b_45'] ?? '');
        $html_income .= row_income('กะบ่าย C',                     '-',                               $D['shift_c_90'] ?? '');
        $html_income .= row_income('กะบ่าย D',                     '-',                               $D['shift_d_49'] ?? '');
        $html_income .= row_income('กะกลางคืน N',                  '-',                               $D['shift_n_113'] ?? '');
        $html_income .= row_income('กะ D/N/TN/AC',                  '-',                               $D['shift_dn_tn_ac_amount'] ?? '');
        $html_income .= row_income('กะ T/AB/BC/AM',                 '-',                               $D['shift_tab_bc_am_amount'] ?? '');
        $html_income .= row_income('วันลาป่วย',                    $D['sick_days'] ?? '',            $D['sick_amount'] ?? '');
        $html_income .= row_income('วันลาพักร้อน',                 $D['vacation_days'] ?? '',        $D['vacation_amount'] ?? '');
        $html_income .= row_income('ค่าครองชีพ/วัน',              '-',                               $D['cost_of_living'] ?? '');
        $html_income .= row_income('ค่าขับรถ RT',                  '-',                               $D['driving_allowance'] ?? '');
        $html_income .= row_income('ค่าเบี้ยขยัน/วัน',             '-',                               $D['diligence_allowance_day'] ?? '');
        $html_income .= row_income('ค่าเบี้ยขยัน/วีค',             '-',                               $D['diligence_allowance_week'] ?? '');
        $html_income .= row_income('เบี้ยขยันพิเศษ',               '-',                               $D['special_diligence'] ?? '');
        $html_income .= row_income('เบี้ยเลี้ยง',                  '-',                               $D['allowance'] ?? '');
        $html_income .= row_income('เบี้ยขยันพิเศษช่วยเหลือ Covid 19', '-',                          $D['covid_support'] ?? '');
        $html_income .= row_income('Frozen',                        '-',                               $D['frozen_allowance'] ?? '');
        $html_income .= row_income('ค่าอาหาร/วัน',                 '-',                               $D['meal_allowance'] ?? '');
        $html_income .= row_income('ค่าเดินทาง',                   '-',                               $D['transport_allowance'] ?? '');

        $html_deduct .= row_deduct('ประกันสังคม',   $D['social_security'] ?? '');
        $html_deduct .= row_deduct('กยศ.',          $D['student_loan'] ?? '');
        $html_deduct .= row_deduct('หักค่าตรวจโรค/ชุด', $D['medical_checkup'] ?? '');
        $html_deduct .= row_deduct('เบิกล่วงหน้า/อื่นๆ', $D['advance_payment'] ?? '');
    }
    ?>

    <table class="slip-table">
        <thead>
            <tr><th colspan="3" class="section-head">รายได้ (INCOME)</th></tr>
            <tr>
                <th style="width:50%;">รายการ</th>
                <th style="width:20%;text-align:center;">จำนวน</th>
                <th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th>
            </tr>
        </thead>
        <tbody>
            <?= $html_income !== '' ? $html_income : '<tr><td colspan="3" class="text-center" style="color:#888;">ไม่มีรายการรายได้</td></tr>' ?>
            <tr style="background:#e3f2fd;font-weight:700;">
                <td>รวมรายได้ทั้งหมด</td>
                <td class="amount">-</td>
                <td class="amount"><?= fmt($sum_income) ?></td>
            </tr>
        </tbody>
    </table>

    <table class="slip-table">
        <thead>
            <tr><th colspan="2" class="section-head">รายการหัก (DEDUCTION)</th></tr>
            <tr>
                <th style="width:70%;">รายการ</th>
                <th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th>
            </tr>
        </thead>
        <tbody>
            <?= $html_deduct !== '' ? $html_deduct : '<tr><td>ไม่มีรายการหัก</td><td class="amount">0.00</td></tr>' ?>
            <tr style="background:#ffebee;font-weight:700;">
                <td>รวมรายการหัก</td>
                <td class="amount"><?= fmt($sum_deduct) ?></td>
            </tr>
        </tbody>
    </table>

    <div class="summary-box">
        <div class="summary-row"><div>รวมรายได้ทั้งหมด</div><div class="amount"><?= fmt($sum_income) ?> บาท</div></div>
        <div class="summary-row"><div>หัก รวมรายการหัก</div><div class="amount"><?= fmt($sum_deduct) ?> บาท</div></div>
        <div class="summary-row"><div>คงเหลือรับสุทธิ</div><div class="amount" style="color:#28a745;"><?= fmt($net_pay) ?> บาท</div></div>
    </div>

    <?php if (!empty($D['employee_contact'])): ?>
    <div class="contact-box"><strong>ติดต่อเจ้าหน้าที่ <?= htmlspecialchars($D['employee_contact']); ?></strong></div>
    <?php endif; ?>

    <div style="text-align:center;color:#888;font-size:11px;margin-top:6px;">*** สลิปนี้ออกโดยระบบอัตโนมัติ ***</div>
</div>


<script>
function animateSnow() {
    drawSnow();
    requestAnimationFrame(animateSnow);
}

// เริ่มต้น
createSnowflakes(90);
animateSnow();
</script>
</body>
</html>
