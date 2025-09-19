<?php
// admin/tutorial.php
session_start();
require_once('../config/connect.php');

// ===== Auth =====
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header('Location: ../view/login.php'); exit;
}

$userId   = (int)($_SESSION['user_id'] ?? 0);
$userType = (int)($_SESSION['user_type'] ?? 0);

// ===== Permission Matrix (เหมือน sidebar.php) =====
$PERMISSIONS = [
    9999 => ['*'], // superadmin: ทุกอย่าง
    999  => ['dashboard','users','import_excel','payroll_list','active_sessions','backup','help','contact'],
    1    => ['dashboard','import_excel','payroll_list','help','contact'],
];




?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Tutorial Center - STM Salary Slip</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="icon" href="../assets/img/logo.png" type="image/x-icon">
<style>
:root{
  --primary-red:#c70000; --primary-red-dark:#a50000; --primary-red-light:#ff2a2a;
  --sidebar-width:280px; --right-sidebar-width:320px;
  --topbar-height:70px; --content-bg:#f8f9fa; --card-shadow:0 4px 20px rgba(0,0,0,0.08);
  --border-radius:12px;
}
*{box-sizing:border-box}
body{font-family:'Kanit',sans-serif;background:var(--content-bg);margin:0;overflow-x:hidden}

/* layout เดียวกับ dashboard/backup */
.main-content{margin-left:var(--sidebar-width);margin-top:var(--topbar-height);padding:2rem;min-height:calc(100vh - var(--topbar-height))}
.tour-card{background:#fff;border-radius:var(--border-radius);box-shadow:var(--card-shadow);padding:1.25rem}
.tour-badge{font-size:.75rem;font-weight:600;padding:.25rem .5rem;border-radius:8px;background:#f8f9fa;border:1px solid #e9ecef;color:#6c757d}
.list-group-item{display:flex;align-items:center;justify-content:space-between;gap:1rem}
.list-group-item .left{display:flex;align-items:center;gap:.9rem}
.list-group-item .icon{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#fff;background:linear-gradient(135deg,var(--primary-red),var(--primary-red-dark))}
.list-group-item .title{font-weight:600}
.list-group-item .desc{font-size:.9rem;color:#6c757d;margin-top:.15rem}
.help-note{font-size:.9rem;color:#6c757d}
@media(max-width:768px){
  .main-content{margin:var(--topbar-height) 0 0 0;padding:1rem}
}
</style>
</head>
<body>

<?php include_once('widget/navbar.php'); ?>
<?php include_once('widget/sidebar.php'); ?>

<main class="main-content">

  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h2 class="mb-1">Interactive Tutorial</h2>
      <p class="text-muted mb-0">เลือกหัวข้อที่ต้องการเรียนรู้ ระบบจะพาไปยังหน้าจริงและเริ่มทัวร์อัตโนมัติ</p>
    </div>
    <span class="tour-badge"><i class="fa-solid fa-wand-magic-sparkles me-1"></i> Intro.js Enabled</span>
  </div>

  <div class="tour-card mb-4">
    <div class="d-flex align-items-center justify-content-between">
      <div class="help-note">
        <i class="fa-regular fa-lightbulb me-1"></i>
        เคล็ดลับ: ลิงก์แต่ละอันจะเปิดหน้าต่างๆพร้อมคำอธิบายการใช้งาน
      </div>
      <?php if (canAccess('dashboard')): ?>
      <a class="btn btn-outline-secondary btn-sm" href="dashboard?tour=dashboard">
        <i class="fa-solid fa-circle-play me-1"></i> เริ่มทัวร์ Dashboard ตอนนี้
      </a>
      <?php endif; ?>
    </div>
  </div>

  <div class="list-group">

    <?php if (canAccess('dashboard')): ?>
    <!-- 1. Dashboard -->
    <a class="list-group-item list-group-item-action" href="dashboard?tour=dashboard">
      <div class="left">
        <div class="icon"><i class="fa-solid fa-chart-line"></i></div>
        <div>
          <div class="title">- Dashboard</div>
          <div class="desc">ภาพรวมสถิติการใช้งาน กราฟ 7 วัน หน่วยงาน และกิจกรรมล่าสุด</div>
        </div>
      </div>
      <i class="fa-solid fa-angles-right text-muted"></i>
    </a>
    <?php endif; ?>

    <?php if (canAccess('users')): ?>
    <!-- 2. ผู้ใช้งาน -->
    <a class="list-group-item list-group-item-action" href="users?tour=users">
      <div class="left">
        <div class="icon"><i class="fa-solid fa-users"></i></div>
        <div>
          <div class="title">- ผู้ใช้งาน</div>
          <div class="desc">เพิ่ม/ลบ/แก้ไขผู้ใช้ จัดการสิทธิ์ และรีเซ็ตรหัสผ่าน</div>
        </div>
      </div>
      <i class="fa-solid fa-angles-right text-muted"></i>
    </a>
    <?php endif; ?>

    <?php if (canAccess('import_excel')): ?>
    <!-- 3. Import ข้อมูลเงินเดือน -->
    <a class="list-group-item list-group-item-action" href="import_excel?tour=import">
      <div class="left">
        <div class="icon"><i class="fa-solid fa-file-import"></i></div>
        <div>
          <div class="title">- Import ข้อมูลเงินเดือน</div>
          <div class="desc">นำเข้าไฟล์ Excel ตรวจสอบคอลัมน์ และบันทึกลงฐานข้อมูล</div>
        </div>
      </div>
      <i class="fa-solid fa-angles-right text-muted"></i>
    </a>
    <?php endif; ?>

    <?php if (canAccess('payroll_list')): ?>
    <!-- 4. รายงานเงินเดือน -->
    <a class="list-group-item list-group-item-action" href="payroll_list?tour=list">
      <div class="left">
        <div class="icon"><i class="fa-solid fa-file-lines"></i></div>
        <div>
          <div class="title">- รายงานเงินเดือน</div>
          <div class="desc">ค้นหารายงาน สรุปตามหน่วยงาน/ช่วงเวลา และส่งออกไฟล์</div>
        </div>
      </div>
      <i class="fa-solid fa-angles-right text-muted"></i>
    </a>
    <?php endif; ?>

    <?php if (canAccess('logs')): ?>
    <!-- 5. บันทึกการใช้งาน -->
    <a class="list-group-item list-group-item-action" href="logs?tour=logs">
      <div class="left">
        <div class="icon"><i class="fa-solid fa-clipboard-list"></i></div>
        <div>
          <div class="title">- บันทึกการใช้งาน</div>
          <div class="desc">ตรวจสอบประวัติการดูสลิปและกิจกรรมของผู้ใช้งาน</div>
        </div>
      </div>
      <i class="fa-solid fa-angles-right text-muted"></i>
    </a>
    <?php endif; ?>

    <?php if (canAccess('backup')): ?>
    <!-- 6. สำรองข้อมูล -->
    <a class="list-group-item list-group-item-action" href="backup?tour=backup">
      <div class="left">
        <div class="icon"><i class="fa-solid fa-database"></i></div>
        <div>
          <div class="title">- สำรองข้อมูล</div>
          <div class="desc">สำรอง/ดาวน์โหลดไฟล์ และการกู้คืน (restore) เบื้องต้น</div>
        </div>
      </div>
      <i class="fa-solid fa-angles-right text-muted"></i>
    </a>
    <?php endif; ?>

  </div><!-- /.list-group -->

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
