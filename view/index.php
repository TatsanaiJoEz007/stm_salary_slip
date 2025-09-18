<?php
// ===== Boot & DB =====
define('SECURE_ACCESS', true);
define('DEBUG', true);                 // ตั้งเป็น true ชั่วคราวถ้าต้องการเห็น error บนหน้า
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

/**
 * ค้นหาจากทั้ง tb_payroll_data และ tb_payroll_hitachi
 * คืน associative array ของแถวที่เจอ โดยแนบคีย์ '_source_table' มาด้วย
 */
function find_latest_payroll(mysqli $conn, string $emp_code, string $account_digits) {
    $tables = [
        'tb_payroll_data'    => [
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
    ];

    foreach ($tables as $tbl => $meta) {
        if (!$stmt = $conn->prepare($meta['sql'])) {
            throw new Exception("Prepare failed ($tbl): " . $conn->error);
        }
        $stmt->bind_param('ss', $emp_code, $account_digits);
        if (!$stmt->execute()) {
            $stmt->close();
            throw new Exception("Execute failed ($tbl): " . $stmt->error);
        }
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if ($row) {
            $row['_source_table'] = $tbl; // บอกแหล่งที่มา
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
                // บันทึก logs เฉพาะเมื่อเจอข้อมูล
                logSalarySlipCheck($employee_data);
            }
        } catch (Throwable $e) {
            error_log("index.php search error: " . $e->getMessage());
            $error_message = DEBUG ? ("[DEBUG] " . $e->getMessage())
                                   : "เกิดข้อผิดพลาดในการตรวจสอบข้อมูล กรุณาลองใหม่อีกครั้ง";
        }
    }
}

/** util: thai date */
function thai_date_ui($date) {
    if (empty($date) || $date === '0000-00-00') return '-';
    return date('d/m/Y', strtotime($date));
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ระบบตรวจสอบสลิปเงินเดือนพนักงาน - S.T.M.</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="icon" href="../assets/img/logo.png" type="image/x-icon">
<style>
    *{margin:0;padding:0;box-sizing:border-box}
    body{font-family:'Kanit',Arial,sans-serif;background:#fff;min-height:100vh;padding:20px}
    .container{max-width:500px;margin:50px auto;background:#fff;border-radius:20px;box-shadow:0 20px 40px rgba(0,0,0,.1);overflow:hidden;border:1px solid #e0e0e0}
    .header{background:#fff;padding:30px 30px 20px;text-align:center}
    .logo{width:200px;height:auto;margin-bottom:20px}
    .title{color:#333;font-size:18px;font-weight:600;margin-bottom:10px}
    .subtitle{color:#666;font-size:14px;margin-bottom:20px}
    .search-form{padding:20px 30px 30px}
    .form-group{margin-bottom:20px}
    .form-label{display:block;color:#333;font-weight:500;margin-bottom:8px;font-size:14px}
    .form-input{width:100%;padding:15px;border:2px solid #e0e0e0;border-radius:12px;font-size:16px;transition:.3s;background:#fafafa}
    .form-input:focus{outline:none;border-color:#ff3333;background:#fff;box-shadow:0 0 0 3px rgba(255,51,51,.1)}
    .bank-account-input{font-family:monospace;letter-spacing:1px}
    .search-btn{width:100%;padding:15px;background:#ff3333;color:#fff;border:none;border-radius:12px;font-size:16px;font-weight:600;cursor:pointer;transition:.3s}
    .search-btn:hover{background:#e62e2e;transform:translateY(-2px);box-shadow:0 5px 15px rgba(255,51,51,.3)}
    .clear-btn{width:100%;padding:10px;background:#6c757d;color:#fff;border:none;border-radius:8px;font-size:14px;margin-top:10px}
    .clear-btn:hover{background:#5a6268}
    .error-message{background:#fee;color:#d63031;padding:12px;border-radius:8px;margin-bottom:20px;border-left:4px solid #d63031}
    .success-message{background:#eefff0;color:#00b74a;padding:12px;border-radius:8px;margin-bottom:20px;border-left:4px solid #00b74a}
    .employee-info{background:#f8f9fa;padding:20px;border-radius:12px;margin-top:20px;border:1px solid #e9ecef}
    .company-unit-info{background:#e3f2fd;padding:12px;border-radius:8px;margin-bottom:15px;border-left:4px solid #2196f3}
    .company-unit-info .info-label{font-weight:600;color:#1976d2;font-size:13px}
    .company-unit-info .info-value{color:#1976d2;font-size:14px;font-weight:500}
    .info-row{display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid #e9ecef}
    .info-row:last-child{border-bottom:none}
    .info-label{font-weight:500;color:#333;font-size:14px}
    .info-value{color:#666;font-size:14px;text-align:right}
    .amount{font-weight:600;color:#00b74a}
    .view-slip-btn{width:100%;padding:12px;background:#28a745;color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:500;cursor:pointer;margin-top:15px}
    .view-slip-btn:hover{background:#218838}
    .search-help{background:#f8f9fa;border:1px solid #dee2e6;border-radius:8px;padding:12px;margin-bottom:20px;font-size:13px;color:#666}
    .search-help strong{color:#333}
    @media (max-width:480px){.container{margin:20px auto;border-radius:15px}.header{padding:20px 20px 15px}.search-form{padding:15px 20px 25px}.logo{width:150px}}
</style>
</head>
<body>
<div class="container">
    <div class="header">
        <img src="/stm_salary_slip/assets/img/logo.png" alt="logo" class="logo" style="width:300px" onerror="this.style.display='none'">
        <div class="title">ระบบตรวจสอบสลิปเงินเดือนพนักงาน</div>
        <div class="subtitle">กรุณากรอกรหัสพนักงานและเลขบัญชีธนาคารให้ครบถ้วนเพื่อตรวจสอบสลิปเงินเดือน</div>
    </div>

    <div class="search-form" id="searchSection">
        <div class="search-help">
            <strong>วิธีการตรวจสอบสลิปเงินเดือน:</strong><br>
            • กรอก <strong>รหัสพนักงาน</strong> และ <strong>เลขบัญชีธนาคาร</strong> ให้ครบทั้งคู่<br>
            • ระบบจะตรวจสอบความถูกต้องของข้อมูลทั้งคู่เพื่อความปลอดภัย
        </div>

        <?php if ($error_message): ?>
            <div class="error-message"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <?php if ($employee_data): ?>
            <div class="success-message">พบข้อมูลพนักงานเรียบร้อยแล้ว</div>
        <?php endif; ?>

        <form method="POST" action="" id="searchForm" autocomplete="off" novalidate>
            <div class="form-group">
                <label for="employee_code" class="form-label">รหัสพนักงาน <span style="color:red">*</span></label>
                <input type="text" id="employee_code" name="employee_code" class="form-input"
                       placeholder="เช่น STM1234"
                       value="<?php echo htmlspecialchars($search_employee_code); ?>" required>
            </div>

            <div class="form-group">
                <label for="account_number" class="form-label">เลขบัญชีธนาคาร <span style="color:red">*</span></label>
                <input type="text" id="account_number" name="account_number" class="form-input bank-account-input"
                       placeholder="กรอกเลขบัญชี (รูปแบบ xxx-x-xxxxx-x)"
                       value="<?php echo htmlspecialchars($search_account); ?>" maxlength="14" required>
            </div>

            <button type="submit" class="search-btn">ตรวจสอบข้อมูล</button>
            <button type="button" class="clear-btn" onclick="clearForm()">ล้างข้อมูล</button>
        </form>

        <?php if ($employee_data): ?>
            <?php
                // ตัดสินใจ src จากตารางที่พบ
                $src = (isset($employee_data['_source_table']) && strpos($employee_data['_source_table'], 'hitachi') !== false)
                    ? 'hitachi' : 'lotus';
            ?>
            <div class="employee-info">
                <div class="company-unit-info">
                    <div style="margin-bottom:5px;">
                        <span class="info-label">บริษัท:</span>
                        <span class="info-value" style="font-weight:600"><?php echo htmlspecialchars($employee_data['company_name'] ?? 'ไม่ระบุ'); ?></span>
                    </div>
                    <div>
                        <span class="info-label">หน่วยงาน:</span>
                        <span class="info-value" style="font-weight:600"><?php echo htmlspecialchars($employee_data['unit_name'] ?? 'ไม่ระบุ'); ?></span>
                    </div>
                </div>

                <div class="info-row"><span class="info-label">รหัสพนักงาน:</span><span class="info-value" style="font-weight:600;color:#333"><?php echo htmlspecialchars($employee_data['employee_code']); ?></span></div>
                <div class="info-row"><span class="info-label">ชื่อ-นามสกุล:</span><span class="info-value"><?php echo htmlspecialchars($employee_data['employee_name']); ?></span></div>
                <div class="info-row"><span class="info-label">เลขบัญชีธนาคาร:</span><span class="info-value"><?php echo htmlspecialchars($employee_data['account_number'] ?? '-'); ?></span></div>
                <div class="info-row"><span class="info-label">แผนก:</span><span class="info-value"><?php echo htmlspecialchars($employee_data['department'] ?? '-'); ?></span></div>
                <div class="info-row"><span class="info-label">งวดเงินเดือน:</span><span class="info-value"><?php echo htmlspecialchars($employee_data['pay_period'] ?? ($employee_data['pay_period_title'] ?? '-')); ?></span></div>
                <div class="info-row"><span class="info-label">วันที่จ่าย:</span><span class="info-value"><?php echo thai_date_ui($employee_data['pay_date'] ?? null); ?></span></div>
                <div class="info-row"><span class="info-label">รวมรายได้:</span><span class="info-value amount"><?php echo number_format((float)($employee_data['total_income'] ?? 0), 2); ?> บาท</span></div>
                <div class="info-row"><span class="info-label">รวมหัก:</span><span class="info-value"><?php echo number_format((float)($employee_data['total_deduction'] ?? 0), 2); ?> บาท</span></div>
                <div class="info-row"><span class="info-label">เงินเดือนสุทธิ:</span><span class="info-value amount"><?php echo number_format((float)($employee_data['net_pay'] ?? 0), 2); ?> บาท</span></div>

                <button type="button" class="view-slip-btn"
                        onclick="viewDetailedSlip(<?php echo (int)$employee_data['id']; ?>, '<?php echo $src; ?>')">
                    ดูสลิปเงินเดือนแบบละเอียด
                </button>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
// Format เลขบัญชี xxx-x-xxxxx-x
function formatBankAccount(input){
    const raw = input.value.replace(/[^0-9]/g,'').slice(0,10); // เอาแค่ 10 หลัก
    let f='';
    if(raw.length>0) f += raw.substring(0, Math.min(3, raw.length));
    if(raw.length>3) f += '-' + raw.substring(3, Math.min(4, raw.length));
    if(raw.length>4) f += '-' + raw.substring(4, Math.min(9, raw.length));
    if(raw.length>9) f += '-' + raw.substring(9, 10);
    input.value = f;
    input.setSelectionRange(input.value.length, input.value.length);
}
document.getElementById('account_number').addEventListener('input', function(){ formatBankAccount(this); });

// Validate ก่อน submit
document.getElementById('searchForm').addEventListener('submit', function(e){
    const emp = document.getElementById('employee_code').value.trim();
    const acc = document.getElementById('account_number').value.trim();
    if(!emp || !acc){
        e.preventDefault(); alert('กรุณากรอกรหัสพนักงานและเลขบัญชีธนาคารให้ครบถ้วน'); return false;
    }
    const digits = acc.replace(/[^0-9]/g,'');
    if(digits.length < 10){
        e.preventDefault(); alert('เลขบัญชีธนาคารต้องมี 10 หลัก'); return false;
    }
});

// ล้างฟอร์ม
function clearForm(){
    document.getElementById('searchForm').reset();
    document.getElementById('employee_code').focus();
}

// เปิดสลิปแบบละเอียด พร้อม src (lotus/hitachi)
function viewDetailedSlip(id, src){
    src = src || 'lotus';
    window.open('view_salary_slip.php?id=' + encodeURIComponent(id) + '&src=' + encodeURIComponent(src),
                '_blank', 'width=900,height=700,scrollbars=yes');
}

// Autofocus
window.addEventListener('DOMContentLoaded', () => {
    const acc = document.getElementById('account_number');
    if(acc.value) formatBankAccount(acc);
    document.getElementById('employee_code').focus();
});
</script>
</body>
</html>
