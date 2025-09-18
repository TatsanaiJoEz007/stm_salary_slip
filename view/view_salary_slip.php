<?php
// ===== BOOT & DB =====
session_start();
require_once __DIR__ . '/../config/connect.php';
mysqli_set_charset($conn, 'utf8mb4');

// ===== INPUT =====
$id  = isset($_GET['id'])  ? (int)$_GET['id'] : 0;
$src = isset($_GET['src']) ? strtolower(trim($_GET['src'])) : 'lotus';
$table = ($src === 'hitachi') ? 'tb_payroll_hitachi' : 'tb_payroll_data';

// ===== HELPERS =====
function safe($v,$d='-'){ return ($v===null||$v==='')?$d:htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
function fmt($n){ return number_format((float)($n??0),2); }
function nz($v){ return $v!==null && $v!=='' && is_numeric($v) && abs((float)$v)>1e-9; }
function firstNonNull($arr,$keys){ foreach($keys as $k){ if(isset($arr[$k])&&$arr[$k]!==''&&$arr[$k]!==null) return $arr[$k]; } return null; }
function thai_date($date){
    if(empty($date)||$date=='0000-00-00') return '-';
    $m=['01'=>'มกราคม','02'=>'กุมภาพันธ์','03'=>'มีนาคม','04'=>'เมษายน','05'=>'พฤษภาคม','06'=>'มิถุนายน','07'=>'กรกฎาคม','08'=>'สิงหาคม','09'=>'กันยายน','10'=>'ตุลาคม','11'=>'พฤศจิกายน','12'=>'ธันวาคม'];
    [$y,$mm,$dd]=explode('-',$date); return (int)$dd.' '.($m[$mm]??$mm).' '.((int)$y+543);
}
function thai_text_money_simple($amount){
    $n=(float)($amount??0); $b=floor($n); $s=round(($n-$b)*100);
    return $s>0 ? number_format($b).' บาท '.$s.' สตางค์' : number_format($b).' บาทถ้วน';
}

// ===== MAPS (ให้ตรง payroll_list.php) =====
$labelMap=[
 'work_days_amount'=>'ค่าแรง','workdays_amount'=>'ค่าแรง',
 'ot_1_amount'=>'โอที 1.0 เท่า','ot1_amount'=>'โอที 1.0 เท่า',
 'ot_1_5_amount'=>'โอที 1.5 เท่า','ot15_amount'=>'โอที 1.5 เท่า',
 'ot_2_amount'=>'โอที 2.0 เท่า','ot_3_amount'=>'โอที 3.0 เท่า',
 'tradition_amount'=>'วันหยุดประเพณี','holiday_amount'=>'วันหยุด',
 'meal_allowance'=>'ค่าอาหาร','transport_allowance'=>'ค่าเดินทาง/ขนส่ง','driving_allowance'=>'ค่าเดินทาง/ขนส่ง',
 'daily_diligence'=>'เบี้ยขยัน (รายวัน)','monthly_diligence'=>'เบี้ยขยัน (รายเดือน)','diligence_allowance'=>'เบี้ยขยัน',
 'special_diligence'=>'เบี้ยขยันพิเศษ','special_allowance'=>'เงินพิเศษ',
 'cost_of_living'=>'ค่าครองชีพ','living_allowance'=>'ค่าครองชีพ',
 'car_allowance'=>'ค่ารถ','shift_allowance'=>'ค่ากะ','frozen_allowance'=>'FROZEN',
 'bonus'=>'โบนัส','incentive'=>'อินเซนทีฟ','other_income'=>'รายได้อื่นๆ',
 'shift_a_26'=>'ค่ากะเช้า A','shift_b_45'=>'ค่ากะบ่าย B','shift_c_90'=>'ค่ากะบ่าย C','shift_d_49'=>'ค่ากะบ่าย D','shift_n_113'=>'ค่ากะบ่าย N',
 'shift_dn_tn_ac_amount'=>'ค่ากะ D/N/TN/AC','shift_tab_bc_am_amount'=>'ค่ากะ T/AB/BC/AM',
 'deduct_ss'=>'ประกันสังคม','social_security'=>'ประกันสังคม','deduct_student_loan'=>'กยศ.','student_loan'=>'กยศ.',
 'deduct_advance'=>'เบิกล่วงหน้า','advance_payment'=>'เบิกล่วงหน้า','deduct_uniform'=>'หักชุดยูนิฟอร์ม','deduct_legal'=>'หักทางกฎหมาย',
 'deduct_withholding_tax'=>'ภาษีหัก ณ ที่จ่าย','withholding_tax'=>'ภาษีหัก ณ ที่จ่าย','tax'=>'ภาษี','other_deduction'=>'หักอื่นๆ'
];
$qtyMap=[
 'work_days_amount'=>['work_days','workday'],
 'workdays_amount'=>['work_days','workday'],
 'ot_1_amount'=>['ot_1_hours','ot1_hours'],
 'ot1_amount'=>['ot_1_hours','ot1_hours'],
 'ot_1_5_amount'=>['ot_1_5_hours','ot15_hours'],
 'ot15_amount'=>['ot_1_5_hours','ot15_hours'],
 'ot_2_amount'=>['ot_2_hours'],'ot_3_amount'=>['ot_3_hours'],
 'tradition_amount'=>['tradition_days','holiday_days'],'holiday_amount'=>['holiday_days'],
];
$incomeKeys=[
 'work_days_amount','workdays_amount',
 'ot_1_amount','ot1_amount','ot_1_5_amount','ot15_amount','ot_2_amount','ot_3_amount',
 'tradition_amount','holiday_amount',
 'meal_allowance','transport_allowance','driving_allowance',
 'daily_diligence','monthly_diligence','diligence_allowance','special_diligence','special_allowance',
 'cost_of_living','living_allowance','car_allowance','shift_allowance','frozen_allowance',
 'bonus','incentive','other_income',
 'shift_a_26','shift_b_45','shift_c_90','shift_d_49','shift_n_113',
 'shift_dn_tn_ac_amount','shift_tab_bc_am_amount'
];
$deductionKeys=['deduct_ss','social_security','deduct_student_loan','student_loan','deduct_advance','advance_payment','deduct_uniform','deduct_legal','deduct_withholding_tax','withholding_tax','tax','other_deduction'];

// ===== LOAD ROW =====
$employee=null; $error='';
if($id>0){
    if($stmt=$conn->prepare("SELECT * FROM {$table} WHERE id=? LIMIT 1")){
        $stmt->bind_param('i',$id); $stmt->execute();
        $res=$stmt->get_result(); $employee=$res?$res->fetch_assoc():null; $stmt->close();
    }else{ $error='ไม่สามารถเตรียมคำสั่งฐานข้อมูลได้'; }
}else{ $error='ไม่พบ ID ของสลิปเงินเดือน'; }
$conn->close();

// ===== BUILD ROWS =====
$incomeRows=''; $deductionRows=''; $totalIncome=(float)($employee['total_income']??0); $totalDed=(float)($employee['total_deduction']??0);
if($employee){
    $dynIncome=[]; foreach($employee as $k=>$v){ if(preg_match('/_allowance$/',$k) && !in_array($k,$incomeKeys,true)) $dynIncome[]=$k; }
    foreach(array_merge($incomeKeys,$dynIncome) as $k){
        $amount=(float)($employee[$k]??0); if(!nz($amount)) continue;
        $qty=null; if(isset($qtyMap[$k])){ $q=firstNonNull($employee,$qtyMap[$k]); if($q!==null && $q!=='') $qty = is_numeric($q)?(float)$q:$q; }
        $label=$labelMap[$k]??str_replace('_',' ',$k);
        $qtyStr=($qty===null||$qty==='')?'-':(is_numeric($qty)?(fmod($qty,1)==0?number_format($qty,0):number_format($qty,2)):safe($qty));
        $incomeRows.='<tr><td>'.safe($label).'</td><td class="amount">'.$qtyStr.'</td><td class="amount">'.fmt($amount).'</td></tr>';
    }
    if(!nz($totalIncome)){ $totalIncome=0.0; foreach(array_merge($incomeKeys,$dynIncome) as $k){ $v=(float)($employee[$k]??0); if(nz($v)) $totalIncome+=$v; } }

    $dynDed=[]; foreach($employee as $k=>$v){ if(preg_match('/^deduct_/',$k) && !in_array($k,$deductionKeys,true)) $dynDed[]=$k; }
    foreach(array_merge($deductionKeys,$dynDed) as $k){
        $amount=(float)($employee[$k]??0); if(!nz($amount)) continue;
        $label=$labelMap[$k]??str_replace('_',' ',$k);
        $deductionRows.='<tr><td>'.safe($label).'</td><td class="amount">'.fmt($amount).'</td></tr>';
    }
    if(!nz($totalDed)){ $totalDed=0.0; foreach(array_merge($deductionKeys,$dynDed) as $k){ $v=(float)($employee[$k]??0); if(nz($v)) $totalDed+=$v; } }
}
$netPay = $employee ? ( nz($employee['net_pay']??null) ? (float)$employee['net_pay'] : ($totalIncome-$totalDed) ) : 0.00;

// filename
$empLabel = $employee ? (preg_replace('/\s+/','',safe($employee['employee_code'].'-'.$employee['employee_name']))) : 'payslip';
$periodLabel = $employee ? safe($employee['pay_period'],'') : date('Y-m');
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>สลิปเงินเดือน - <?php echo $employee? safe($employee['employee_name']) : 'ไม่พบข้อมูล'; ?></title>
<link rel="icon" href="../assets/img/logo.png" type="image/x-icon">
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<style>
  :root{ --b:#e5e7eb; --shadow:0 4px 20px rgba(0,0,0,.08); }
  *{ box-sizing:border-box; }
  body{ font-family:'Kanit',Arial,sans-serif; background:#f5f5f5; margin:0; color:#333; }
  .bar{ position:fixed; top:16px; left:50%; transform:translateX(-50%); z-index:1000; display:flex; gap:8px; }
  .btn{ border:0; border-radius:10px; padding:10px 16px; font-weight:600; color:#fff; cursor:pointer; box-shadow:var(--shadow) }
  .btn-gray{ background:#6c757d } .btn-gray:hover{ background:#545b62 }
  .btn-blue{ background:#0d6efd } .btn-blue:hover{ background:#0b5ed7 }
  .btn-green{ background:#28a745 } .btn-green:hover{ background:#218838 }

  /* ---- Slip (เหมือน payroll_list.php) ---- */
  .screen-wrap{ max-width:820px; margin:80px auto 24px; padding:0 12px; }
  .slip-wrap{ background:#fff; border:1px solid var(--b); border-radius:12px; padding:18px; max-width:730px; margin:0 auto; box-shadow:var(--shadow); }
  .slip-header{ text-align:center; border-bottom:2px solid #333; padding-bottom:10px; margin-bottom:14px; }
  .slip-header .company-name{ font-size:18px; font-weight:700; }
  .slip-header .unit-name{ font-size:12px; color:#666; }
  .slip-header .slip-title{ font-size:13px; color:#666; font-weight:600; }
  .slip-info{ display:grid; grid-template-columns:1fr 1fr; gap:12px; background:#f8f9fa; border:1px solid var(--b); border-radius:8px; padding:10px; margin-bottom:12px; font-size:12px; }
  .info-row{ display:flex; justify-content:space-between; padding:4px 0; border-bottom:1px solid #eee; }
  .info-row:last-child{ border-bottom:0; }
  .slip-table{ width:100%; border-collapse:collapse; font-size:12px; margin-bottom:8px; }
  .slip-table th{ background:#333; color:#fff; padding:6px 8px; text-align:left; }
  .slip-table td{ padding:6px 8px; border-bottom:1px solid #eee; }
  .section-head{ text-align:center; background:#ff3333; color:#fff; font-weight:700; }
  .amount{ text-align:right; font-weight:600; }
  .summary-box{ background:#f0f8ff; border:2px solid #0d6efd; border-radius:8px; padding:10px; }
  .summary-row{ display:flex; justify-content:space-between; padding:4px 0; border-bottom:1px solid #dee2e6; font-size:12px; }
  .summary-row:last-child{ border-bottom:none; font-weight:700; color:#0d6efd; }
  .amount-words{ background:#fff3cd; border:1px solid #ffeaa7; border-radius:6px; padding:6px; text-align:center; margin:8px 0; font-size:12px; font-weight:600; }
  .contact-box{ background:#f8f9fa; border:1px solid #dee2e6; border-radius:6px; padding:6px; text-align:center; font-size:11px; color:#666; }
  .foot{ text-align:center; color:#888; font-size:11px; margin-top:6px; }

  /* โหมดพิมพ์/ทำ PDF: ตัด margin จอ และบังคับสีเหมือนหน้าจอ */
  .pdf-print body{ background:#fff !important; }
  .pdf-print .screen-wrap{ margin:0; padding:0; }
  .pdf-print .slip-wrap{ margin:0 auto; box-shadow:none; }

  @media print{
    @page{ size:A4; margin:10mm; }
    *{ -webkit-print-color-adjust:exact !important; print-color-adjust:exact !important; color-adjust:exact !important; }
    body{ background:#fff; }
    .bar{ display:none !important; }
    .screen-wrap{ margin:0; padding:0; }
    .slip-wrap{ box-shadow:none; }
    .slip-wrap,.slip-info,.slip-table,.summary-box{ page-break-inside:avoid; break-inside:avoid; }
  }
</style>
</head>
<body>

<div class="bar">
  <button class="btn btn-gray" onclick="window.close()">ปิดหน้าต่าง</button>
  <button class="btn btn-blue" onclick="printSlip()">พิมพ์</button>
  <button class="btn btn-green" id="btnPdf" onclick="downloadPDF()">ดาวน์โหลด PDF</button>
</div>

<div class="screen-wrap">
  <?php if($error): ?>
    <div class="slip-wrap" style="text-align:center;color:#dc3545;font-size:18px;padding:40px 0;"><?php echo safe($error,'เกิดข้อผิดพลาด'); ?></div>
  <?php elseif($employee): ?>
    <!-- ใช้ #slip เป็นพื้นที่ที่จะ print/pdf (หลีกเลี่ยง margin หน้าจอ) -->
    <div id="slip" class="slip-wrap">
      <div class="slip-header">
        <img src="../assets/img/logo.png" alt="" style="width:70px;height:auto" onerror="this.style.display='none'">
        <div class="company-name"><?php echo safe($employee['company_name'] ?? 'S.T.M. PRO SERVICE CO.,LTD.'); ?></div>
        <div class="unit-name"><?php echo safe($employee['unit_name'] ?? ''); ?></div>
        <div class="slip-title">ใบจ่ายเงินเดือน / PAYSLIP</div>
      </div>

      <div class="slip-info">
        <div>
          <div class="info-row"><div>รหัสพนักงาน</div><div><strong><?php echo safe($employee['employee_code']); ?></strong></div></div>
          <div class="info-row"><div>ชื่อ-นามสกุล</div><div><?php echo safe($employee['employee_name']); ?></div></div>
          <div class="info-row"><div>แผนก</div><div><?php echo safe($employee['department'] ?? '-'); ?></div></div>
        </div>
        <div>
          <div class="info-row"><div>งวดเงินเดือน</div><div><?php echo safe($employee['pay_period'] ?? '-'); ?></div></div>
          <div class="info-row"><div>วันที่จ่าย</div><div><?php echo thai_date($employee['pay_date'] ?? ''); ?></div></div>
          <div class="info-row"><div>เลขบัญชี</div><div><?php echo safe($employee['account_number'] ?? '-'); ?></div></div>
        </div>
      </div>

      <table class="slip-table">
        <thead>
          <tr><th colspan="3" class="section-head">รายได้ (INCOME)</th></tr>
          <tr><th style="width:50%;">รายการ</th><th style="width:20%;text-align:center;">จำนวน</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
        </thead>
        <tbody>
          <?php echo $incomeRows ?: '<tr><td colspan="3" style="text-align:center;color:#888;">ไม่มีรายการรายได้ที่มากกว่า 0</td></tr>'; ?>
          <tr style="background:#e3f2fd;font-weight:700;"><td>รวมรายได้ทั้งหมด</td><td class="amount">-</td><td class="amount"><strong><?php echo fmt($totalIncome); ?></strong></td></tr>
        </tbody>
      </table>

      <table class="slip-table">
        <thead>
          <tr><th colspan="2" class="section-head">รายการหัก (DEDUCTION)</th></tr>
          <tr><th style="width:70%;">รายการ</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
        </thead>
        <tbody>
          <?php echo $deductionRows ?: '<tr><td>ไม่มีรายการหัก</td><td class="amount">0.00</td></tr>'; ?>
          <tr style="background:#ffebee;font-weight:700;"><td>รวมรายการหัก</td><td class="amount"><strong><?php echo fmt($totalDed); ?></strong></td></tr>
        </tbody>
      </table>

      <div class="summary-box">
        <div class="summary-row"><div>รวมรายได้ทั้งหมด</div><div class="amount"><?php echo fmt($totalIncome); ?> บาท</div></div>
        <div class="summary-row"><div>หัก รวมรายการหัก</div><div class="amount"><?php echo fmt($totalDed); ?> บาท</div></div>
        <div class="summary-row"><div>คงเหลือรับสุทธิ</div><div class="amount" style="color:#28a745;"><?php echo fmt($netPay); ?> บาท</div></div>
      </div>

      <div class="amount-words">จำนวนเงิน (ตัวอักษร): <?php echo thai_text_money_simple($netPay); ?></div>
      <?php if(!empty($employee['employee_contact'])): ?>
        <div class="contact-box"><strong>ติดต่อเจ้าหน้าที่ <?php echo safe($employee['employee_contact']); ?></strong></div>
      <?php endif; ?>
      <div class="foot">*** สลิปนี้ออกโดยระบบอัตโนมัติ ***</div>
    </div>
  <?php endif; ?>
</div>

<script>
// ป้องกันคลิกขวา/ชอร์ตคัท (ถ้าไม่ต้องการเอาออกได้)
document.addEventListener('contextmenu', e => e.preventDefault());
document.addEventListener('keydown', e=>{
  if (e.keyCode===123 || (e.ctrlKey&&e.shiftKey&&e.keyCode===73) || (e.ctrlKey&&e.keyCode===85)) e.preventDefault();
});

// เปิดโหมดพิมพ์/ PDF ให้สไตล์เหมือนกันทุกช่องทาง
function togglePdfPrint(on){ document.documentElement.classList.toggle('pdf-print', on); }

// พิมพ์ (เหมือนพรีวิว)
function printSlip(){
  togglePdfPrint(true);
  window.print();
  setTimeout(()=>togglePdfPrint(false), 200);
}

// ดาวน์โหลด PDF – เลือกเฉพาะ #slip (ไม่มี margin บน/ล่างจากหน้าจอ)
async function downloadPDF(){
  const target = document.getElementById('slip');
  const btn = document.getElementById('btnPdf');
  btn.disabled = true; btn.textContent = 'กำลังสร้าง PDF...';
  togglePdfPrint(true);

  const filename = "<?php echo $empLabel . '_' . $periodLabel; ?>".replace(/\s+/g,'') + '.pdf';
  const opt = {
    margin: 10,                                     // 10pt ≈ 3.5mm
    filename,
    image:       { type:'jpeg', quality:0.98 },
    html2canvas: { scale:2, useCORS:true, scrollY:0 },
    jsPDF:       { unit:'pt', format:'a4', orientation:'portrait' },
    pagebreak:   { mode:['css'] }
  };

  try {
    await html2pdf().set(opt).from(target).save();
  } finally {
    togglePdfPrint(false);
    btn.disabled = false; btn.textContent = 'ดาวน์โหลด PDF';
  }
}
</script>
</body>
</html>
