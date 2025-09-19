<?php
// admin/help.php
session_start();
require_once('../config/connect.php');

// ===== Auth =====
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header('Location: ../view/login.php'); exit;
}

$userId   = (int)($_SESSION['user_id'] ?? 0);
$userType = (int)($_SESSION['user_type'] ?? 0);


?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Help & Developer Contact - STM Salary Slip</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="icon" href="../assets/img/logo.png" type="image/x-icon">
<style>
:root{
  --primary-red:#c70000; --primary-red-dark:#a50000;
  --sidebar-width:280px; --topbar-height:70px;
  --content-bg:#f8f9fa; --card-shadow:0 4px 20px rgba(0,0,0,0.08);
  --border-radius:12px;
}
*{box-sizing:border-box}
body{font-family:'Kanit',sans-serif;background:var(--content-bg);margin:0;overflow-x:hidden}
.main-content{margin-left:var(--sidebar-width);margin-top:var(--topbar-height);padding:2rem;min-height:calc(100vh - var(--topbar-height));background:linear-gradient(135deg,#f8f9fa 0%, #e9ecef 100%)}
.page-header{background:#fff;border-radius:var(--border-radius);padding:2rem;margin-bottom:2rem;box-shadow:var(--card-shadow);border-left:4px solid var(--primary-red);display:flex;justify-content:space-between;align-items:center;gap:1rem}
.card-info{background:#fff;border-radius:var(--border-radius);box-shadow:var(--card-shadow)}
.card-info .card-body{padding:1.5rem}
.contact-list{list-style:none;padding:0;margin:0}
.contact-list li{display:flex;align-items:center;gap:.8rem;padding:.6rem 0;border-bottom:1px dashed #eee}
.contact-list li:last-child{border-bottom:none}
.contact-icon{width:38px;height:38px;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#fff;background:linear-gradient(135deg,var(--primary-red),var(--primary-red-dark))}
.contact-text{display:flex;flex-direction:column}
.contact-text .label{font-size:.85rem;color:#6c757d;line-height:1}
.contact-text .value{font-weight:600}
.actions a{white-space:nowrap}
@media(max-width:768px){
  .main-content{margin:var(--topbar-height) 0 0 0;padding:1rem}
}
</style>
</head>
<body>

<?php include_once('widget/navbar.php'); ?>
<?php include_once('widget/sidebar.php'); ?>

<main class="main-content">
  <!-- Header -->
  <div class="page-header">
    <div>
      <h2 class="mb-1"><i class="fa-solid fa-circle-info me-2 text-primary"></i>Help & Developer Contact</h2>
      <p class="text-muted mb-0">ข้อมูลผู้พัฒนาและช่องทางติดต่อสำหรับระบบ STM Salary Slip</p>
    </div>
  </div>

  <!-- Content -->
  <div class="card card-info">
    <div class="card-body">
      <div class="d-flex align-items-center mb-3" style="gap:1rem">
        <div class="contact-icon"><i class="fa-solid fa-user-gear"></i></div>
        <div>
          <h4 class="mb-0">ผู้พัฒนา: <span class="text-danger fw-bold">DevJoe</span></h4>
          <small class="text-muted">ติดต่อได้ตามช่องทางด้านล่าง หากพบปัญหา/ข้อเสนอแนะ</small>
        </div>
      </div>

      <ul class="contact-list">
        <li>
          <div class="contact-icon"><i class="fa-solid fa-phone"></i></div>
          <div class="contact-text">
            <span class="label">เบอร์โทรศัพท์</span>
            <span class="value">092-404-8900</span>
          </div>
          <div class="ms-auto actions">
            <a href="tel:0924048900" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-phone-volume me-1"></i>โทร</a>
          </div>
        </li>

        <li>
          <div class="contact-icon"><i class="fa-brands fa-line"></i></div>
          <div class="contact-text">
            <span class="label">LINE ID</span>
            <span class="value">joez.007</span>
          </div>
          <div class="ms-auto actions">
            <!-- ผู้ใช้สามารถเพิ่มเพื่อนด้วยการค้นหา ID ในแอป -->
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="copyText('joez.007')">
              <i class="fa-regular fa-copy me-1"></i>คัดลอก
            </button>
          </div>
        </li>

        <li>
          <div class="contact-icon"><i class="fa-brands fa-facebook"></i></div>
          <div class="contact-text">
            <span class="label">Facebook</span>
            <span class="value">Tatsanai Pitakyota</span>
          </div>
          <div class="ms-auto actions">
            <a href="https://web.facebook.com/tatsanai.vi.vi" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm">
              <i class="fa-solid fa-arrow-up-right-from-square me-1"></i>เปิดลิงก์
            </a>
          </div>
        </li>

        <li>
          <div class="contact-icon"><i class="fa-solid fa-envelope"></i></div>
          <div class="contact-text">
            <span class="label">อีเมล</span>
            <span class="value">tatsanai.n@rmutsvmail.com</span>
          </div>
          <div class="ms-auto actions">
            <a href="mailto:tatsanai.n@rmutsvmail.com" class="btn btn-outline-secondary btn-sm">
              <i class="fa-regular fa-paper-plane me-1"></i>ส่งอีเมล
            </a>
          </div>
        </li>
      </ul>

      <div class="mt-4">
        <small class="text-muted">
          หากต้องการแจ้งปัญหา โปรดระบุรายละเอียด (หน้า/ขั้นตอน/ข้อความ error) และแนบภาพหน้าจอเพื่อความรวดเร็วในการแก้ไข
        </small>
      </div>
    </div>
  </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function copyText(t){
  if (!navigator.clipboard) { alert('คัดลอก: ' + t); return; }
  navigator.clipboard.writeText(t).then(()=> {
    // ใช้ alert เรียบง่าย (ถ้าใช้ SweetAlert ก็ได้ หากโหลดไว้ใน navbar.php)
    if (window.Swal) {
      Swal.fire({title:'คัดลอกแล้ว', text:t, icon:'success', timer:1200, showConfirmButton:false});
    } else {
      alert('คัดลอกแล้ว: ' + t);
    }
  });
}
</script>
</body>
</html>
