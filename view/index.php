<?php
// ===== Boot & DB =====
define('SECURE_ACCESS', true);
define('DEBUG', true);
ini_set('display_errors', DEBUG ? 1 : 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../config/connect.php';
require_once __DIR__ . '/../function/fx_logs_check_salary.php';

session_start();

// ===== State =====
$employee_data = null;
$search_employee_code = '';
$search_account = '';
$error_message = '';

// ===== Helper =====
function clean_account($s) {
    return preg_replace('/[^0-9]/', '', $s ?? '');
}

/** 🔍 ค้นหา payroll จากทุกตาราง */
function find_latest_payroll(mysqli $conn, string $emp_code, string $account_digits) {
    $tables = [
        'tb_payroll_data' => [
            'sql' => "SELECT * FROM tb_payroll_data
                      WHERE employee_code = ?
                        AND REPLACE(IFNULL(account_number,''), '-', '') = ?
                      ORDER BY pay_period DESC
                      LIMIT 1"
        ],
        'tb_payroll_hitachi' => [
            'sql' => "SELECT * FROM tb_payroll_hitachi
                      WHERE employee_code = ?
                        AND REPLACE(IFNULL(account_number,''), '-', '') = ?
                      ORDER BY pay_period DESC
                      LIMIT 1"
        ],
        'tb_payroll_minebea' => [
            'sql' => "SELECT * FROM tb_payroll_minebea
                      WHERE employee_code = ?
                        AND REPLACE(IFNULL(bank_account_no,''), '-', '') = ?
                      ORDER BY pay_period DESC
                      LIMIT 1"
        ],
    ];

    foreach ($tables as $tbl => $meta) {
        $stmt = $conn->prepare($meta['sql']);
        if (!$stmt) throw new Exception("Prepare failed ($tbl): " . $conn->error);
        $stmt->bind_param('ss', $emp_code, $account_digits);
        if (!$stmt->execute()) throw new Exception("Execute failed ($tbl): " . $stmt->error);
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        if ($row) {
            $row['_source_table'] = $tbl;
            return $row;
        }
    }
    return null;
}

// ===== Handle Submit =====
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['employee_code'], $_POST['account_number'])) {

    $search_employee_code = trim($_POST['employee_code']);
    $search_account       = trim($_POST['account_number']);

    if ($search_employee_code === '' || $search_account === '') {
        $error_message = "กรุณากรอกรหัสพนักงานและเลขบัญชีธนาคารให้ครบถ้วน";
    } else {
        try {
            $acc_digits = clean_account($search_account);
            if (strlen($acc_digits) < 10) {
                throw new Exception('เลขบัญชีธนาคารต้องมีอย่างน้อย 10 หลัก');
            }

            $employee_data = find_latest_payroll($conn, $search_employee_code, $acc_digits);

            if (!$employee_data) {
                $error_message =
                    "ข้อมูลไม่ตรงกัน! รหัสพนักงาน: " . htmlspecialchars($search_employee_code) .
                    " และเลขบัญชี: " . htmlspecialchars($search_account) .
                    " ไม่ตรงกับข้อมูลในระบบ";
            } else {
                // ✨ FIX: ปรับให้มี account_number เสมอ (กรณี Minebea ใช้ bank_account_no)
                if (empty($employee_data['account_number']) && !empty($employee_data['bank_account_no'])) {
                    $employee_data['account_number'] = $employee_data['bank_account_no'];
                }
                // เผื่อบางตารางใช้ pay_period_title
                if (empty($employee_data['pay_period']) && !empty($employee_data['pay_period_title'])) {
                    $employee_data['pay_period'] = $employee_data['pay_period_title'];
                }
                // เรียก log หลังปรับโครงสร้างข้อมูลให้เป็นคีย์มาตรฐาน
                logSalarySlipCheck($employee_data);
            }
        } catch (Throwable $e) {
            error_log("index.php search error: " . $e->getMessage());
            $error_message = DEBUG ? ("[DEBUG] " . $e->getMessage())
                                   : "เกิดข้อผิดพลาดในการตรวจสอบข้อมูล กรุณาลองใหม่อีกครั้ง";
        }
    }
}

/** 🗓️ แปลงวันที่เป็นแบบยาวไทย เช่น 10 พฤศจิกายน 2568 */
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

/** 🗓️ แปลงงวดเงินเดือนเป็นแบบยาวไทย */
function format_pay_period_th($pay_period_raw) {
    if (!$pay_period_raw) return '-';
    $parts = preg_split('/\s*-\s*/', trim($pay_period_raw));
    if (count($parts) !== 2) return $pay_period_raw;
    $start = thai_date_long_from_any($parts[0]);
    $end   = thai_date_long_from_any($parts[1]);
    return $start . ' - ' . $end;
}

/** 💳 ฟอร์แมตเลขบัญชี */
function fmt_bank($raw){
    $digits = preg_replace('/\D/', '', (string)$raw);
    if (strlen($digits) === 10) {
        return substr($digits,0,3).'-'.substr($digits,3,1).'-'.substr($digits,4,5).'-'.substr($digits,9,1);
    }
    return $raw === null || $raw === '' ? '-' : $raw;
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ระบบตรวจสอบสลิปเงินเดือนพนักงาน - S.T.M.</title>

<!-- Fonts & Favicon -->
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;600&display=swap" rel="stylesheet">
<link rel="icon" href="../assets/img/logo.png" type="image/x-icon">

<!-- Bootstrap & html2pdf (สำหรับ Modal Slip) -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js" defer></script>

<style>
    body{font-family:'Kanit',sans-serif;background:#95d8e5;min-height:100vh;padding:20px}
    .container{max-width:500px;margin:50px auto;background:#fff;border-radius:20px;box-shadow:0 20px 40px rgba(0,0,0,.1);border:1px solid #e0e0e0;overflow:hidden}
    .header{text-align:center;padding:30px}
    .logo{width:220px;margin-bottom:10px}
    .title{font-weight:600;font-size:18px;color:#333}
    .subtitle{color:#777;font-size:14px;margin-bottom:10px}
    .search-form{padding:20px 30px}
    .form-input{width:100%;padding:12px;border:2px solid #ddd;border-radius:10px;font-size:15px}
    .search-btn{background:#ff3333;color:#fff;border:none;border-radius:10px;padding:12px;width:100%;font-size:16px;font-weight:600;margin-top:5px}
    .clear-btn{background:#6c757d;color:#fff;border:none;border-radius:8px;padding:10px;width:100%;font-size:14px;margin-top:8px}
    .error-message{background:#fee;color:#d63031;padding:12px;border-left:4px solid #d63031;border-radius:8px;margin-bottom:15px}
    .success-message{background:#eefff0;color:#00b74a;padding:12px;border-left:4px solid #00b74a;border-radius:8px;margin-bottom:15px}
    .employee-info{background:#f8f9fa;border:1px solid #e9ecef;border-radius:10px;padding:20px;margin-top:20px}
    .info-row{display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid #eee}
    .info-label{font-weight:500;color:#333}
    .info-value{color:#555;text-align:right}
    .amount{font-weight:600;color:#212529}
    .view-slip-btn{background:#28a745;color:#fff;border:none;border-radius:8px;padding:10px;width:100%;font-size:15px;margin-top:15px}
    .search-help{background:#f8f9fa;border:1px solid #dee2e6;border-radius:8px;padding:12px;margin-bottom:20px;font-size:13px;color:#666}
    .search-help strong{color:#333}

    /* ===== Slip inside modal (เหมือน payroll_list.php) ===== */
    .slip-wrap { background:#fff; border-radius:10px; border:1px solid #e5e7eb; padding:18px; max-width:730px; margin:0 auto; }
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
    .slip-table tr { page-break-inside:avoid; page-break-after:auto; }
    .section-head { text-align:center; background:#ff3333; color:#fff; font-weight:700; }
    .amount { text-align:right; font-weight:600; }
    .summary-box { background:#f0f8ff; border:2px solid #0d6efd; border-radius:8px; padding:10px; }
    .summary-row { display:flex; justify-content:space-between; padding:4px 0; border-bottom:1px solid #dee2e6; font-size:12px; }
    .summary-row:last-child { border-bottom:none; font-weight:700; color:#0d6efd; }
    .amount-words { background:#fff3cd; border:1px solid #ffeaa7; border-radius:6px; padding:6px; text-align:center; margin:8px 0; font-size:12px; font-weight:600; }
    .contact-box { background:#f8f9fa; border:1px solid #dee2e6; border-radius:6px; padding:6px; text-align:center; font-size:11px; color:#666; }
    @media (max-width: 768px) { .slip-info { grid-template-columns:1fr; } }

    .support-fab {
      position: fixed; right: 22px; bottom: 22px; z-index: 1050;
      background: #0d6efd; color: #fff; border: none;
      padding: 12px 16px; border-radius: 999px;
      box-shadow: 0 10px 25px rgba(13,110,253,.35);
      display: flex; align-items: center; gap: 8px; font-weight: 600;
    }
    .support-fab:hover { filter: brightness(1.05); }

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


<div class="container">
    <div class="header">
        <img src="/stm_salary_slip/assets/img/logo.png" alt="logo" class="logo">
        <div class="title">ระบบตรวจสอบสลิปเงินเดือนพนักงาน</div>
        <div class="subtitle">กรุณากรอกรหัสพนักงานและเลขบัญชีธนาคารให้ครบถ้วนเพื่อตรวจสอบ</div>
    </div>

    <div class="search-form">
        <form method="POST" id="searchForm">
            <div class="search-help">
                <strong>วิธีการตรวจสอบสลิปเงินเดือน:</strong><br>
                • กรอก <strong>รหัสพนักงาน</strong> และ <strong>เลขบัญชีธนาคาร</strong> ให้ครบทั้งคู่<br>
                • ระบบจะตรวจสอบความถูกต้องของข้อมูลทั้งคู่เพื่อความปลอดภัย
            </div>

            <?php if ($error_message): ?><div class="error-message"><?= $error_message ?></div><?php endif; ?>
            <?php if ($employee_data): ?><div class="success-message">พบข้อมูลพนักงานเรียบร้อยแล้ว</div><?php endif; ?>

            <label>รหัสพนักงาน <span style="color:red">*</span></label>
            <input type="text" name="employee_code" class="form-input" placeholder="เช่น STM1234" value="<?= htmlspecialchars($search_employee_code) ?>" required>
            <label>เลขบัญชีธนาคาร <span style="color:red">*</span></label>
            <input type="text" name="account_number" id="account_number" class="form-input"  placeholder="กรอกเลขบัญชี (รูปแบบ xxx-x-xxxxx-x)" value="<?= htmlspecialchars($search_account) ?>" maxlength="14" required>
            <button type="submit" class="search-btn">ตรวจสอบข้อมูล</button>
            <button type="button" class="clear-btn" onclick="document.getElementById('searchForm').reset();">ล้างข้อมูล</button>
        </form>

        <?php if ($employee_data): ?>
            <?php
                // ระบุ src
                $src = 'lotus';
                if (stripos($employee_data['_source_table'], 'hitachi') !== false) $src = 'hitachi';
                elseif (stripos($employee_data['_source_table'], 'minebea') !== false) $src = 'minebea';

                $src_label = ($src === 'minebea') ? 'MID' : strtoupper($src);

                // ยอดรวม
                if ($src === 'minebea') {
                    $sum_income = (float)($employee_data['total_earnings']    ?? 0);
                    $sum_deduct = (float)($employee_data['total_deductions'] ?? 0);
                    $net_salary = (float)($employee_data['net_pay']          ?? ($sum_income - $sum_deduct));
                } else {
                    $sum_income = (float)($employee_data['total_income']     ?? 0);
                    $sum_deduct = (float)($employee_data['total_deduction']  ?? 0);
                    $net_salary = (float)($employee_data['net_pay']          ?? ($sum_income - $sum_deduct));
                }

                $pp_raw = $employee_data['pay_period'] ?? ($employee_data['pay_period_title'] ?? '');
                $pp_th  = $pp_raw ? format_pay_period_th($pp_raw) : '-';
                $pay_date_th = thai_date_long_from_any($employee_data['pay_date'] ?? '');
            ?>
            <div class="employee-info">
                <div class="info-row"><span class="info-label">รหัสพนักงาน:</span><span class="info-value"><?= htmlspecialchars($employee_data['employee_code']) ?></span></div>
                <div class="info-row"><span class="info-label">ชื่อ-นามสกุล:</span><span class="info-value"><?= htmlspecialchars($employee_data['employee_name']) ?></span></div>
                <div class="info-row"><span class="info-label">เลขบัญชีธนาคาร:</span><span class="info-value"><?= htmlspecialchars(fmt_bank($employee_data['account_number'] ?? ($employee_data['bank_account_no'] ?? '-'))) ?></span></div>
                <div class="info-row"><span class="info-label">แผนก:</span><span class="info-value"><?= htmlspecialchars($employee_data['department'] ?? '-') ?></span></div>
                <div class="info-row"><span class="info-label">งวดเงินเดือน:</span><span class="info-value"><?= htmlspecialchars($pp_th) ?></span></div>
                <div class="info-row"><span class="info-label">วันที่จ่าย:</span><span class="info-value"><?= htmlspecialchars($pay_date_th) ?></span></div>
                <div class="info-row"><span class="info-label">รวมรายได้:</span><span class="info-value amount"><?= number_format($sum_income,2) ?> บาท</span></div>
                <div class="info-row"><span class="info-label">รวมหัก:</span><span class="info-value"><?= number_format($sum_deduct,2) ?> บาท</span></div>
                <div class="info-row"><span class="info-label">เงินเดือนสุทธิ:</span><span class="info-value amount"><?= number_format($net_salary,2) ?> บาท</span></div>

                <!-- เปลี่ยนปุ่มให้เปิด Modal Slip -->
                <button type="button" class="view-slip-btn" onclick="openSlipFromIndex();">ดูสลิปเงินเดือนแบบละเอียด</button>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ================= Modal: Slip (เหมือน payroll_list.php) ================= -->
<div class="modal fade" id="slipModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-success text-white d-flex justify-content-between align-items-center">
                <h5 class="modal-title m-0">
                    <i class="fas fa-file-invoice-dollar me-2"></i>สลิปเงินเดือน
                    <span class="badge bg-dark badge-src" id="slipSrcBadge">-</span>
                </h5>
                <div class="d-flex align-items-center gap-2">
                    <button class="btn btn-warning btn-sm" id="btnPdfSlip">
                        <i class="fas fa-file-download me-1"></i>ดาวน์โหลด PDF
                    </button>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            <div class="modal-body">
                <div id="slipContent" class="slip-wrap"></div>
            </div>
        </div>
    </div>
</div>

<!-- Icons (สำหรับปุ่มใน modal header) -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>

<script>
// ======= ติดค่าให้ JS ใช้งาน =======
<?php if ($employee_data): ?>
window.latestEmployeeData = <?php echo json_encode($employee_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
window.latestSrc = "<?php echo $src; ?>";
window.latestSrcLabel = "<?php echo $src_label; ?>";
<?php else: ?>
window.latestEmployeeData = null;
window.latestSrc = null;
<?php endif; ?>

// ===== Helpers (เหมือน payroll_list.php) =====
function fmt(n){
    if (n===null || n===undefined || n==='') return '0.00';
    const s = String(n).replace(/,/g,'').trim();
    const v = parseFloat(s);
    if (isNaN(v)) return String(n);
    return v.toLocaleString('th-TH', {minimumFractionDigits:2, maximumFractionDigits:2});
}
function safe(v, d='-'){ return (v===null||v===undefined||v==='') ? d : v; }
function thaiDate(iso){
    if(!iso) return '-';
    const d = new Date(iso);
    if (isNaN(d)) return iso;
    const thMonths = ['มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
    return d.getDate() + ' ' + thMonths[d.getMonth()] + ' ' + (d.getFullYear()+543);
}
function isZeroLike(v){
    if (v===null || v===undefined) return true;
    const s = String(v).replace(/,/g,'').trim();
    if (s==='') return true;
    if (s==='0' || s==='0.0' || s==='0.00' || s==='-0.00' || s==='-0' ) return true;
    const num = Number(s);
    return (!isFinite(num) ? false : Math.abs(num) === 0);
}
function numberToThaiTextSimple(amount){
    const s = String(amount ?? '0').replace(/,/g,'');
    const n = parseFloat(s || 0) || 0;
    const baht = Math.floor(n);
    const satang = Math.round((n - baht) * 100);
    return satang>0 ? (baht.toLocaleString('th-TH')+' บาท '+satang+' สตางค์') : (baht.toLocaleString('th-TH')+' บาทถ้วน');
}
// "2025/11/01 - 2025/11/30" -> "1 พฤศจิกายน 2568 - 30 พฤศจิกายน 2568"
function formatPayPeriodThai(periodStr){
    if(!periodStr) return '';
    const parts = String(periodStr).split('-');
    if(parts.length < 2) return periodStr;

    function parseYMD(dstr){
        const s = dstr.trim().replace(/\//g,'-');
        const m = s.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if(!m) return null;
        const y = parseInt(m[1],10), mo = parseInt(m[2],10), d = parseInt(m[3],10);
        if(isNaN(y)||isNaN(mo)||isNaN(d)) return null;
        return { y, mo, d };
    }
    const thMonths = ['มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
    const left  = parseYMD(parts[0]);
    const right = parseYMD(parts[1]);
    if(!left || !right) return periodStr;

    const leftStr  = `${left.d} ${thMonths[left.mo-1]} ${left.y + 543}`;
    const rightStr = `${right.d} ${thMonths[right.mo-1]} ${right.y + 543}`;
    return `${leftStr} - ${rightStr}`;
}

// ====== ส่วนเรนเดอร์สลิป (คัดลอกจาก payroll_list.php) ======
function renderSlipHeader(d){
    return `
        <div class="slip-header">
            <img src="../assets/img/logo.png" alt="" style="width:70px;height:auto;" onerror="this.style.display='none'">
            <div class="company-name">${safe(d.company_name,'S.T.M. PRO SERVICE CO.,LTD.')}</div>
            <div class="unit-name">${safe(d.unit_name,'')}</div>
            <div class="slip-title">ใบจ่ายเงินเดือน / PAYSLIP</div>
        </div>

        <div class="slip-info">
            <div>
                <div class="info-row"><div>รหัสพนักงาน</div><div><strong>${safe(d.employee_code)}</strong></div></div>
                <div class="info-row"><div>ชื่อ-นามสกุล</div><div>${safe(d.employee_name)}</div></div>
                <div class="info-row"><div>วันเริ่มงาน</div><div>${d.start_date ? thaiDate(d.start_date) : (d.start_work_date ? thaiDate(d.start_work_date) : '-')}</div></div>
                <div class="info-row"><div>แผนก</div><div>${safe(d.department,'-')}</div></div>
            </div>
            <div>
                <div class="info-row"><div>งวดเงินเดือน</div><div>${formatPayPeriodThai(d.pay_period) || safe(d.pay_period,'-')}</div></div>
                <div class="info-row"><div>วันที่จ่าย</div><div>${d.pay_date ? thaiDate(d.pay_date) : '-'}</div></div>
                <div class="info-row"><div>เลขที่บัญชี</div><div>${safe(d.account_number || d.bank_account_no,'-')}</div></div>
            </div>
        </div>
    `;
}
function rowIncome(label, qty, amount){
    if (isZeroLike(amount)) return '';
    const qStr = (qty===undefined || qty===null || String(qty).trim()==='') ? '-' : qty;
    return `<tr><td>${label}</td><td class="amount">${qStr}</td><td class="amount">${fmt(amount)}</td></tr>`;
}
function rowDeduct(label, amount){
    if (isZeroLike(amount)) return '';
    return `<tr><td>${label}</td><td class="amount">${fmt(amount)}</td></tr>`;
}

// Lotus
function renderSlipLotus(d){
    const header = renderSlipHeader(d);
    const dailyWage = safe(d.daily_wage,'-');

    let incomeRows = '';
    incomeRows += rowIncome('ค่าแรง (วันทำงาน)',           d.work_days,                 d.work_days_amount);
    incomeRows += rowIncome('กักตัว Covid 19',             d.covid_quarantine_days,     d.covid_quarantine_amount);
    incomeRows += rowIncome('วันประเพณี',                  d.tradition_days,            d.tradition_amount);
    incomeRows += rowIncome('OT 1.0 ชม.',                  d.ot_1_hours,                d.ot_1_amount);
    incomeRows += rowIncome('OT 1.5 ชม.',                  d.ot_1_5_hours,              d.ot_1_5_amount);
    incomeRows += rowIncome('OT 2.0 ชม.',                  d.ot_2_hours,                d.ot_2_amount);
    incomeRows += rowIncome('OT 3.0 ชม.',                  d.ot_3_hours,                d.ot_3_amount);

    incomeRows += rowIncome('กะเช้า A',                    '-',                         d.shift_a_26);
    incomeRows += rowIncome('กะบ่าย B',                    '-',                         d.shift_b_45);
    incomeRows += rowIncome('กะบ่าย C',                    '-',                         d.shift_c_90);
    incomeRows += rowIncome('กะบ่าย D',                    '-',                         d.shift_d_49);
    incomeRows += rowIncome('กะกลางคืน N',                 '-',                         d.shift_n_113);
    incomeRows += rowIncome('กะ D/N/TN/AC',                 '-',                         d.shift_dn_tn_ac_amount);
    incomeRows += rowIncome('กะ T/AB/BC/AM',                '-',                         d.shift_tab_bc_am_amount);

    incomeRows += rowIncome('วันลาป่วย',                   d.sick_days,                 d.sick_amount);
    incomeRows += rowIncome('วันลาพักร้อน',                d.vacation_days,             d.vacation_amount);

    incomeRows += rowIncome('ค่าครองชีพ/วัน',             '-',                         d.cost_of_living);
    incomeRows += rowIncome('ค่าขับรถ RT',                 '-',                         d.driving_allowance);
    incomeRows += rowIncome('ค่าเบี้ยขยัน/วัน',            '-',                         d.diligence_allowance_day);
    incomeRows += rowIncome('ค่าเบี้ยขยัน/วีค',            '-',                         d.diligence_allowance_week);
    incomeRows += rowIncome('เบี้ยขยันพิเศษ',              '-',                         d.special_diligence);
    incomeRows += rowIncome('เบี้ยเลี้ยง',                 '-',                         d.allowance);
    incomeRows += rowIncome('เบี้ยขยันพิเศษช่วยเหลือ Covid 19', '-',                   d.covid_support);
    incomeRows += rowIncome('Frozen',                       '-',                         d.frozen_allowance);
    incomeRows += rowIncome('ค่าอาหาร/วัน',                '-',                         d.meal_allowance);
    incomeRows += rowIncome('ค่าเดินทาง',                  '-',                         d.transport_allowance);

    let deductRows = '';
    deductRows += rowDeduct('ประกันสังคม',  d.social_security);
    deductRows += rowDeduct('กยศ.',         d.student_loan);
    deductRows += rowDeduct('หักค่าตรวจโรค/ชุด', d.medical_checkup);
    deductRows += rowDeduct('เบิกล่วงหน้า/อื่นๆ', d.advance_payment);

    const totalIncome = d.total_income;
    const totalDeduct = d.total_deduction;
    const netPay      = d.net_pay;

    return `
        ${header}
        <div class="slip-info" style="margin-top:-8px; margin-bottom:8px;">
          <div><div class="info-row"><div>ค่าแรง (บาท/วัน)</div><div>${dailyWage}</div></div></div>
          <div><div class="info-row"><div>ผู้ติดต่อ</div><div>${safe(d.employee_contact,'-')}</div></div></div>
        </div>

        <table class="slip-table">
          <thead>
            <tr><th colspan="3" class="section-head">รายได้ (INCOME)</th></tr>
            <tr><th style="width:50%;">รายการ</th><th style="width:20%;text-align:center;">จำนวน</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
          </thead>
          <tbody>
            ${incomeRows || `<tr><td colspan="3" class="text-center text-muted">ไม่มีรายการรายได้</td></tr>`}
            <tr style="background:#e3f2fd;font-weight:700;"><td>รวมรายได้ทั้งหมด</td><td class="amount">-</td><td class="amount">${fmt(totalIncome)}</td></tr>
          </tbody>
        </table>

        <table class="slip-table">
          <thead>
            <tr><th colspan="2" class="section-head">รายการหัก (DEDUCTION)</th></tr>
            <tr><th style="width:70%;">รายการ</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
          </thead>
          <tbody>
            ${deductRows || `<tr><td>ไม่มีรายการหัก</td><td class="amount">0.00</td></tr>`}
            <tr style="background:#ffebee;font-weight:700;"><td>รวมรายการหัก</td><td class="amount">${fmt(totalDeduct)}</td></tr>
          </tbody>
        </table>

        <div class="summary-box">
            <div class="summary-row"><div>รวมรายได้ทั้งหมด</div><div class="amount">${fmt(totalIncome)} บาท</div></div>
            <div class="summary-row"><div>หัก รวมรายการหัก</div><div class="amount">${fmt(totalDeduct)} บาท</div></div>
            <div class="summary-row"><div>คงเหลือรับสุทธิ</div><div class="amount" style="color:#28a745;">${fmt(netPay)} บาท</div></div>
        </div>

        <div class="amount-words">จำนวนเงิน (ตัวอักษร): ${numberToThaiTextSimple(netPay)}</div>
        ${d.employee_contact ? `<div class="contact-box"><strong>ติดต่อเจ้าหน้าที่ ${d.employee_contact}</strong></div>` : ``}
        <div style="text-align:center;color:#888;font-size:11px;margin-top:6px;">*** สลิปนี้ออกโดยระบบอัตโนมัติ ***</div>
    `;
}

// Hitachi
function renderSlipHitachi(d){
    const header = renderSlipHeader(d);
    const dailyWage = safe(d.daily_wage,'-');

    let incomeRows = '';
    incomeRows += rowIncome('ค่าแรง (วันทำงาน)',          d.work_days,               d.work_days_amount);
    incomeRows += rowIncome('วันหยุดประเพณี',             d.tradition_days,          d.tradition_amount);
    incomeRows += rowIncome('ชม. วันหยุด (แปลงเป็นวัน)',  d.holiday_hours_to_days,   d.holiday_amount);
    incomeRows += rowIncome('OT 1.5 เท่า (ชม.)',          d.ot_1_5_hours,            d.ot_1_5_amount);
    incomeRows += rowIncome('OT 2 เท่า (ชม.)',            d.ot_2_hours,              d.ot_2_amount);
    incomeRows += rowIncome('OT 3 เท่า (ชม.)',            d.ot_3_hours,              d.ot_3_amount);

    incomeRows += rowIncome('ค่ากะ',                       '-',                       d.shift_allowance);
    incomeRows += rowIncome('ค่ารถ',                       '-',                       d.car_allowance);
    incomeRows += rowIncome('ค่าอาหาร',                    '-',                       d.meal_allowance);
    incomeRows += rowIncome('ค่าเดินทาง',                  '-',                       d.transport_allowance);
    incomeRows += rowIncome('เบี้ยขยันรายวัน',             '-',                       d.daily_diligence);
    incomeRows += rowIncome('เบี้ยขยันรายเดือน',           '-',                       d.monthly_diligence);
    incomeRows += rowIncome('ค่าครองชีพ',                  '-',                       d.cost_of_living);
    incomeRows += rowIncome('ค่าเสี่ยงภัย',                 '-',                       d.risk_allowance);

    incomeRows += rowIncome('วันลาป่วย',                   d.sick_days,               d.sick_amount);
    incomeRows += rowIncome('วันลาพักร้อน',                d.vacation_days,           d.vacation_amount);
    incomeRows += rowIncome('ลากิจจำเป็น',                 d.business_leave_days,     d.business_leave_amount);

    incomeRows += rowIncome('อื่นๆ',                        '-',                       d.other_income);
    incomeRows += rowIncome('ค่าคลอด',                      '-',                       d.maternity_fee);
    incomeRows += rowIncome('โบนัส',                        '-',                       d.bonus_amount);
    incomeRows += rowIncome('จ่ายค่าแรง 75% (วัน)',        d.pay75_days,              d.pay75_amount);
    incomeRows += rowIncome('(เบี้ยขยันปี)',                '-',                       d.annual_diligence);

    let deductRows = '';
    deductRows += rowDeduct('ปกส.',              d.deduct_ss);
    deductRows += rowDeduct('เบิกล่วงหน้า',      d.deduct_advance);
    deductRows += rowDeduct('ค่าชุด',            d.deduct_uniform);
    deductRows += rowDeduct('หัก / กยศ.',        d.deduct_student_loan);
    deductRows += rowDeduct('กรมบังคับคดี',      d.deduct_legal);
    deductRows += rowDeduct('ภงด.',              d.deduct_withholding_tax);

    const totalIncome = d.total_income;
    const totalDeduct = d.total_deduction;
    const netPay      = d.net_pay;

    return `
        ${header}
        <div class="slip-info" style="margin-top:-8px; margin-bottom:8px;">
          <div>
            <div class="info-row"><div>ค่าแรง (บาท/วัน)</div><div>${dailyWage}</div></div>
            <div class="info-row"><div>รายได้หักปกส.</div><div>${fmt(d.income_ss_base)}</div></div>
          </div>
          <div>
            <div class="info-row"><div>เลขบัญชี (หักประกัน)</div><div>${safe(d.account_ins_deduct,'-')}</div></div>
          </div>
        </div>

        <table class="slip-table">
          <thead>
            <tr><th colspan="3" class="section-head">รายได้ (INCOME)</th></tr>
            <tr><th style="width:50%;">รายการ</th><th style="width:20%;text-align:center;">จำนวน (วัน/ชม.)</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
          </thead>
          <tbody>
            ${incomeRows || `<tr><td colspan="3" class="text-center text-muted">ไม่มีรายการรายได้</td></tr>`}
            <tr style="background:#e3f2fd;font-weight:700;"><td>รวมรับ</td><td class="amount">-</td><td class="amount">${fmt(totalIncome)}</td></tr>
          </tbody>
        </table>

        <table class="slip-table">
          <thead>
            <tr><th colspan="2" class="section-head">รายการหัก (DEDUCTION)</th></tr>
            <tr><th style="width:70%;">รายการ</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
          </thead>
          <tbody>
            ${deductRows || `<tr><td>ไม่มีรายการหัก</td><td class="amount">0.00</td></tr>`}
            <tr style="background:#ffebee;font-weight:700;"><td>รวมหัก</td><td class="amount">${fmt(totalDeduct)}</td></tr>
          </tbody>
        </table>

        <div class="summary-box">
          <div class="summary-row"><div>รวมรับ</div><div class="amount">${fmt(totalIncome)} บาท</div></div>
          <div class="summary-row"><div>รวมหัก</div><div class="amount">${fmt(totalDeduct)} บาท</div></div>
          <div class="summary-row"><div>สุทธิรับเงิน</div><div class="amount" style="color:#28a745;">${fmt(netPay)} บาท</div></div>
        </div>

        <div class="amount-words">จำนวนเงิน (ตัวอักษร): ${numberToThaiTextSimple(netPay)}</div>
        ${d.employee_contact ? `<div class="contact-box"><strong>ติดต่อเจ้าหน้าที่ ${d.employee_contact}</strong></div>` : ``}
        <div style="text-align:center;color:#888;font-size:11px;margin-top:6px;">*** สลิปนี้ออกโดยระบบอัตโนมัติ ***</div>
    `;
}

// Minebea
function renderSlipMinebea(d){
    const header = renderSlipHeader(d);
    const dailyWage = safe(d.daily_wage,'-');

    let incomeRows = '';
    incomeRows += rowIncome('ค่าแรง (วันทำงาน)',          d.work_days,              d.work_amount);
    incomeRows += rowIncome('วันหยุดพิเศษ',                d.special_holiday_days,   d.special_holiday_amount);
    incomeRows += rowIncome('วันหยุดประเพณี',             d.trad_holiday_days,      d.trad_holiday_amount);
    incomeRows += rowIncome('จ่าย 75% (วัน)',             d.pay75_days,             d.pay75_amount);
    incomeRows += rowIncome('จ่าย 50% (วัน)',             d.pay50_days,             d.pay50_amount);

    incomeRows += rowIncome('OT 1.0 เท่า (ชม.)',         d.ot1_hours,              d.ot1_amount);
    incomeRows += rowIncome('OT 1.5 เท่า (ชม.)',         d.ot15_hours,             d.ot15_amount);
    incomeRows += rowIncome('OT 1.5 เท่า (3.5) ชม.',     d.ot15_35_hours,          d.ot15_35_amount);
    incomeRows += rowIncome('OT 2.0 เท่า (ชม.)',         d.ot2_hours,              d.ot2_amount);
    incomeRows += rowIncome('OT 3.0 เท่า (ชม.)',         d.ot3_hours,              d.ot3_amount);
    incomeRows += rowIncome('OT 3.0 เท่า (3.5) ชม.',     d.ot3_35_hours,           d.ot3_35_amount);

    incomeRows += rowIncome('ค่ากะเช้า',                  d.shift_morning_days,     d.shift_morning_amount);
    incomeRows += rowIncome('ค่ากะบ่าย',                  d.shift_afternoon_days,   d.shift_afternoon_amount);
    incomeRows += rowIncome('ค่ากะดึก',                   d.shift_night_days,       d.shift_night_amount);
    incomeRows += rowIncome('กะ A',                        d.shift_a_days,           d.shift_a_amount);
    incomeRows += rowIncome('กะ B',                        d.shift_b_days,           d.shift_b_amount);
    incomeRows += rowIncome('กะ C',                        d.shift_c_days,           d.shift_c_amount);

    incomeRows += rowIncome('ค่าอาหาร',                   '-',                      d.meal_allowance);
    incomeRows += rowIncome('ค่าอาหาร OT',                '-',                      d.meal_ot_allowance);
    incomeRows += rowIncome('เบี้ยขยัน/วิค',              '-',                      d.diligence_week);
    incomeRows += rowIncome('เบี้ยขยันรายเดือน',          '-',                      d.diligence_month);
    incomeRows += rowIncome('ค่าทำงานต่อเนื่อง',          '-',                      d.continuous_work_allowance);
    incomeRows += rowIncome('เงินประเมิน (รายเดือน)',     '-',                      d.evaluation_income_monthly);
    incomeRows += rowIncome('เงินพิเศษ',                  '-',                      d.special_income);
    incomeRows += rowIncome('ค่าพลัดถิ่น',                '-',                      d.remote_allowance);
    incomeRows += rowIncome('คืนพักร้อน',                 '-',                      d.vacation_refund);

    incomeRows += rowIncome('ลาพักร้อน',                  '-',         d.leave_vacation);
    incomeRows += rowIncome('ลาป่วย',                      '-',             d.leave_sick);
    incomeRows += rowIncome('ลากิจ',                        '-',         d.leave_business);
    incomeRows += rowIncome('ลาเมตราจิต',                   '-',            d.leave_merit);
    incomeRows += rowIncome('ลาคลอด',                      '-',        d.leave_maternity);

    incomeRows += rowIncome('โบนัส',                        '-',                      d.bonus);
    incomeRows += rowIncome('Extrapay',                     '-',                      d.extrapay);
    incomeRows += rowIncome('Incentive',                    '-',                      d.incentive);
    incomeRows += rowIncome('Special',                      '-',                      d.special2);
    incomeRows += rowIncome('ค่าเบี้ยประสบการณ์',         '-',                      d.experience_allowance);
    incomeRows += rowIncome('ค่าความชำนาญ',                '-',                      d.skill_allowance);
    incomeRows += rowIncome('ค่าเบี้ยเลี้ยง',              '-',                      d.per_diem);
    incomeRows += rowIncome('ค่าอาหารกะดึก',                '-',                      d.night_meal_allowance);
    incomeRows += rowIncome('ค่ากล้อง',                    '-',                      d.camera_allowance);
    incomeRows += rowIncome('ค่ากระดาษ',                   '-',                      d.paper_allowance);
    incomeRows += rowIncome('ค่ารถ (เดินทางเอง)',          '-',                      d.transport_self_allowance);
    incomeRows += rowIncome('ค่าเปื้อน',                   '-',                      d.stain_allowance);
    incomeRows += rowIncome('ค่าร้อน',                     '-',                      d.heat_allowance);
    incomeRows += rowIncome('ค่าทักษะ',                    '-',                      d.skill2_allowance);
    incomeRows += rowIncome('เงินเพิ่ม/อื่นๆ (รวม)',        '-',                      d.mixed_small_additions);
    incomeRows += rowIncome('ค่าตำแหน่ง/ค่าขับรถ',         '-',                      d.position_driver_allowance);
    incomeRows += rowIncome('ค่าความเสี่ยง/ค่ายืนเครื่อง/ค่าฝุ่น', '-',             d.risk_machine_dust_allowance);
    incomeRows += rowIncome('ย้อนหลัง',                     '-',                      d.retroactive);

    let deductRows = '';
    deductRows += rowDeduct('ปกส.',              d.deduct_ssf);
    deductRows += rowDeduct('ค่าชุด',            d.deduct_uniform);
    deductRows += rowDeduct('ชำระคืนเงินเบิกล่วงหน้า', d.deduct_advance_repay);
    deductRows += rowDeduct('ชำระหนี้บังคับคดี', d.deduct_garnishment);
    deductRows += rowDeduct('ชำระหนี้ กยศ.',     d.deduct_student_loan);
    deductRows += rowDeduct('หักสาย',            d.deduct_wirecut);
    deductRows += rowDeduct('อื่นๆ',             d.deduct_other);

    const totalIncome = d.total_earnings;
    const totalDeduct = d.total_deductions;
    const netPay      = d.net_pay;

    return `
        ${header}
        <div class="slip-info" style="margin-top:-8px; margin-bottom:8px;">
          <div>
            <div class="info-row"><div>ค่าแรง (บาท/วัน)</div><div>${dailyWage}</div></div>
          </div>
          <div>
            <div class="info-row"><div>ผู้ติดต่อ</div><div>${safe(d.employee_contact,'-')}</div></div>
          </div>
        </div>

        <table class="slip-table">
          <thead>
            <tr><th colspan="3" class="section-head">รายได้ (INCOME)</th></tr>
            <tr><th style="width:50%;">รายการ</th><th style="width:20%;text-align:center;">จำนวน</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
          </thead>
          <tbody>
            ${incomeRows || `<tr><td colspan="3" class="text-center text-muted">ไม่มีรายการรายได้</td></tr>`}
            <tr style="background:#e3f2fd;font-weight:700;"><td>รวมรับ</td><td class="amount">-</td><td class="amount">${fmt(totalIncome)}</td></tr>
          </tbody>
        </table>

        <table class="slip-table">
          <thead>
            <tr><th colspan="2" class="section-head">รายการหัก (DEDUCTION)</th></tr>
            <tr><th style="width:70%;">รายการ</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
          </thead>
          <tbody>
            ${deductRows || `<tr><td>ไม่มีรายการหัก</td><td class="amount">0.00</td></tr>`}
            <tr style="background:#ffebee;font-weight:700;"><td>รวมหัก</td><td class="amount">${fmt(totalDeduct)}</td></tr>
          </tbody>
        </table>

        <div class="summary-box">
          <div class="summary-row"><div>รวมรับ</div><div class="amount">${fmt(totalIncome)} บาท</div></div>
          <div class="summary-row"><div>รวมหัก</div><div class="amount">${fmt(totalDeduct)} บาท</div></div>
          <div class="summary-row"><div>สุทธิรับเงิน</div><div class="amount" style="color:#28a745;">${fmt(netPay)} บาท</div></div>
        </div>

        <div class="amount-words">จำนวนเงิน (ตัวอักษร): ${numberToThaiTextSimple(netPay)}</div>
        ${d.employee_contact ? `<div class="contact-box"><strong>ติดต่อเจ้าหน้าที่ ${d.employee_contact}</strong></div>` : ``}
        <div style="text-align:center;color:#888;font-size:11px;margin-top:6px;">*** สลิปนี้ออกโดยระบบอัตโนมัติ ***</div>
    `;
}

function renderSlipHTMLBySrc(d, src){
    const s = (src||'').toLowerCase();
    if (s === 'hitachi') return renderSlipHitachi(d);
    if (s === 'minebea') return renderSlipMinebea(d);
    return renderSlipLotus(d);
}

// ===== เปิด Modal จากหน้า index (ไม่เรียก AJAX) =====
async function openSlipFromIndex(){
    if(!window.latestEmployeeData || !window.latestSrc){
        alert('ไม่พบข้อมูลสลิป กรุณาค้นหาใหม่อีกครั้ง');
        return;
    }
    const d = window.latestEmployeeData;
    const src = window.latestSrc;

    const badgeText = window.latestSrcLabel || (window.latestSrc || '').toUpperCase();
    document.getElementById('slipSrcBadge').textContent = badgeText;

    const wrap = document.getElementById('slipContent');
    wrap.innerHTML = renderSlipHTMLBySrc(d, src);
    wrap.dataset.emp    = `${safe(d.employee_code,'')}-${(safe(d.employee_name,'')).replace(/\s+/g,'')}`;
    wrap.dataset.period = safe(d.pay_period,'');

    new bootstrap.Modal(document.getElementById('slipModal')).show();
}

// ดาวน์โหลด PDF จากโมดัล
document.addEventListener('DOMContentLoaded', ()=>{
    const btn = document.getElementById('btnPdfSlip');
    if(btn){
        btn.addEventListener('click', ()=>{
            const el = document.getElementById('slipContent');

            // ใส่ class ชั่วคราวเพื่อลดช่องว่างด้านบน
            el.classList.add('exporting');

            const emp   = el.dataset.emp || 'payslip';
            const period= el.dataset.period || new Date().toISOString().slice(0,7);
            const filename = `${emp}_${period}.pdf`;

            const opt = {
                margin:       [8,8,8,8],
                filename,
                image:        { type: 'jpeg', quality: 0.98 },
                html2canvas:  { scale: 2, useCORS: true, scrollY: 0 }, // กันผลจากการ scroll
                jsPDF:        { unit: 'mm', format: 'a4', orientation: 'portrait' },
                pagebreak:    { mode: ['css','legacy'] }
            };
            html2pdf().set(opt).from(el).save().then(()=>{
            el.classList.remove('exporting');            // เอาคืนหลังเสร็จ
            }).catch(()=>{
            el.classList.remove('exporting');
            });
        });
    }
});

// ===== formatter เลขบัญชี input =====
document.getElementById('account_number').addEventListener('input', e=>{
  const raw=e.target.value.replace(/[^0-9]/g,'').slice(0,10);
  let f='';
  if(raw.length>0) f+=raw.substring(0,3);
  if(raw.length>3) f+='-'+raw.substring(3,4);
  if(raw.length>4) f+='-'+raw.substring(4,9);
  if(raw.length>9) f+='-'+raw.substring(9,10);
  e.target.value=f;
});
</script>

<!-- ================= ปุ่มลอยแจ้งปัญหา ================= -->
<button type="button" class="support-fab" onclick="openSupportModal()">
  <i class="fa-solid fa-headset"></i> เจ้าหน้าที่บริการ
</button>

<!-- ================= Modal แจ้งปัญหา ================= -->
<div class="modal fade" id="supportModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title m-0"><i class="fa-solid fa-circle-exclamation me-2"></i>แจ้งปัญหาการใช้งาน</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">หัวข้อปัญหา <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="pb_title" placeholder="เช่น เปิดสลิปไม่ได้ / ข้อมูลไม่อัปเดต" maxlength="255">
        </div>
        <div class="mb-3">
          <label class="form-label">คำอธิบายปัญหา <span class="text-danger">*</span></label>
          <textarea class="form-control" id="pb_description" rows="5" placeholder="อธิบายอาการ/ช่วงเวลาที่พบ/รหัสพนักงาน/เลขงวด ฯลฯ"></textarea>
        </div>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">รหัสพนักงาน (ถ้ามี)</label>
            <input type="text" class="form-control" id="pb_employee_code" placeholder="เช่น STM1234">
          </div>
          <div class="col-md-6">
            <label class="form-label">ช่องทางติดต่อกลับ (ถ้ามี)</label>
            <input type="text" class="form-control" id="pb_contact" placeholder="เบอร์โทร/อีเมล">
          </div>
        </div>
        <div class="small text-muted mt-3">
          ระบบจะส่งข้อมูลบริบทเบื้องต้น (หน้าเพจ/เบราว์เซอร์/IP) ไปด้วยเพื่อช่วยวิเคราะห์ปัญหา
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">ปิด</button>
        <button class="btn btn-primary" id="pb_submit_btn">
          <i class="fa-solid fa-paper-plane me-1"></i>ส่งเรื่อง
        </button>
      </div>
    </div>
  </div>
</div>

<script>
function openSupportModal(){
  try{
    if (window.latestEmployeeData) {
      const d = window.latestEmployeeData;
      document.getElementById('pb_employee_code').value = d.employee_code || '';
    }
  }catch(e){}
  new bootstrap.Modal(document.getElementById('supportModal')).show();
}

document.getElementById('pb_submit_btn').addEventListener('click', async ()=>{
  const btn = document.getElementById('pb_submit_btn');
  const title = document.getElementById('pb_title').value.trim();
  const description = document.getElementById('pb_description').value.trim();
  const employee_code = document.getElementById('pb_employee_code').value.trim();
  const contact = document.getElementById('pb_contact').value.trim();
  const src = (window.latestSrc || '').toString();
  const page_url = location.href;

  if (!title || !description) {
    Swal.fire({
      icon: 'warning',
      title: 'กรุณากรอกข้อมูลให้ครบ',
      text: 'ต้องกรอกหัวข้อปัญหาและคำอธิบาย',
      confirmButtonText: 'ตกลง'
    });
    return;
  }

  btn.disabled = true; 
  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>กำลังส่ง...';

  try{
    const form = new FormData();
    form.append('title', title);
    form.append('description', description);
    form.append('employee_code', employee_code);
    form.append('contact', contact);
    form.append('src', src);
    form.append('page_url', page_url);

    const res = await fetch('../admin/ajax/report_problem.php', { method:'POST', body: form });
    const data = await res.json();
    if (!data.success) throw new Error(data.message || 'ส่งข้อมูลไม่สำเร็จ');

    // เคลียร์ฟอร์มและปิดโมดัล
    document.getElementById('pb_title').value = '';
    document.getElementById('pb_description').value = '';
    const modalEl = document.getElementById('supportModal');
    bootstrap.Modal.getInstance(modalEl).hide();

    Swal.fire({
      icon: 'success',
      title: 'ส่งเรื่องเรียบร้อย!',
      text: 'เลขที่อ้างอิง: ' + data.problem_id,
      confirmButtonText: 'ตกลง'
    });

  }catch(err){
    Swal.fire({
      icon: 'error',
      title: 'เกิดข้อผิดพลาด',
      text: err.message || 'ไม่สามารถส่งข้อมูลได้',
      confirmButtonText: 'ตกลง'
    });
  }finally{
    btn.disabled = false; 
    btn.innerHTML = '<i class="fa-solid fa-paper-plane me-1"></i>ส่งเรื่อง';
  }
});
</script>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>


<script>
/* ===== Snow Falling Effect ===== */
const canvas = document.getElementById('snow-canvas');
const ctx = canvas.getContext('2d');

let width, height;
let snowflakes = [];

function resizeCanvas() {
    width = canvas.width = window.innerWidth;
    height = canvas.height = window.innerHeight;
}
window.addEventListener('resize', resizeCanvas);
resizeCanvas();

function createSnowflakes(count = 80) {
    snowflakes = [];
    for (let i = 0; i < count; i++) {
        snowflakes.push({
            x: Math.random() * width,
            y: Math.random() * height,
            r: Math.random() * 3 + 1,
            d: Math.random() + 0.5,
            vx: Math.random() * 0.5 - 0.25
        });
    }
}

function drawSnow() {
    ctx.clearRect(0, 0, width, height);
    ctx.fillStyle = 'rgba(255,255,255,0.9)';
    ctx.beginPath();

    for (let f of snowflakes) {
        ctx.moveTo(f.x, f.y);
        ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
    }

    ctx.fill();
    updateSnow();
}

function updateSnow() {
    for (let f of snowflakes) {
        f.y += f.d;
        f.x += f.vx;

        if (f.y > height) {
            f.y = -5;
            f.x = Math.random() * width;
        }
        if (f.x > width) f.x = 0;
        if (f.x < 0) f.x = width;
    }
}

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
