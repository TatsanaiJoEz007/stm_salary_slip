<?php
// admin/widget/navbar.php
// Top Navigation Widget (show user_profile_image correctly)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header('Location: ../view/login.php');
    exit;
}

// ==== Basic session info ====
$user_id          = (int)($_SESSION['user_id'] ?? 0);
$user_firstname   = $_SESSION['user_firstname'] ?? 'User';
$user_lastname    = $_SESSION['user_lastname'] ?? '';
$user_type        = (int)($_SESSION['user_type'] ?? 1);
$user_email       = $_SESSION['user_email'] ?? '';
$session_avatar   = $_SESSION['user_profile_image'] ?? '';

// ==== Role name mapping ====
switch ($user_type) {
    case 9999: $user_type_name = 'System Administrator'; break;
    case 999: $user_type_name = 'Administrator';         break;
    case 1:   $user_type_name = 'Employee';             break;
    default:  $user_type_name = 'User';
}

// ==== If avatar in session is empty, try to fetch from DB once ====
try {
    if ($session_avatar === '' && isset($conn) && $user_id > 0) {
        $stmt = $conn->prepare("SELECT user_profile_image, UNIX_TIMESTAMP(updated_at) AS ua FROM tb_user WHERE user_id = ? LIMIT 1");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $rs = $stmt->get_result();
        if ($rs && $row = $rs->fetch_assoc()) {
            $session_avatar = (string)($row['user_profile_image'] ?? '');
            $_SESSION['user_profile_image'] = $session_avatar;
            if (!empty($row['ua'])) { $_SESSION['avatar_ver'] = (int)$row['ua']; }
        }
        $stmt->close();
    }
} catch (Throwable $e) {
    // ignore
}

// ==== Build avatar URL ====
$default_web_path = 'admin/widget/img/employee.png';
$in_admin = (strpos($_SERVER['PHP_SELF'], '/admin/') !== false);
$prefix   = $in_admin ? '../' : '';

$avatar_path = $session_avatar;
$is_full_url = is_string($avatar_path) && preg_match('~^https?://~i', $avatar_path);

if (!$is_full_url) {
    $avatar_path = ltrim((string)$avatar_path, '/');
}

if ($avatar_path === '') {
    $avatar_src = $prefix . $default_web_path;
    $use_initials = true;
} else {
    $avatar_src = $is_full_url ? $avatar_path : ($prefix . $avatar_path);
    $use_initials = false;
}

$avatar_ver = (int)($_SESSION['avatar_ver'] ?? time());
$avatar_src_with_v = $avatar_src . (strpos($avatar_src, '?') === false ? '?v=' : '&v=') . $avatar_ver;

// ==== Notification count ====
$notification_count = 0;
try {
    if (isset($conn)) {
        $stmt = $conn->prepare("
            SELECT COUNT(*) AS c
            FROM tb_logs
            WHERE log_status = 'failed'
              AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ");
        $stmt->execute();
        $r = $stmt->get_result();
        if ($r && $row = $r->fetch_assoc()) { $notification_count = (int)$row['c']; }
        $stmt->close();
    }
} catch (Throwable $e) {
    // ignore
}

// ==== Initials fallback ====
$initials = strtoupper(substr((string)$user_firstname,0,1) . substr((string)$user_lastname,0,1));
if ($initials === '') { $initials = 'U'; }



  $logout_url = $in_admin ? '../function/fx_logout.php' : 'function/fx_logout.php';
?>
<!-- Top Navigation -->
<nav class="topbar">
  <a href="dashboard.php" class="logo">
    <i class="fas fa-file-invoice-dollar me-2"></i>
    STM Salary Slip
  </a>

  <div class="search-box">
    <i class="fas fa-search"></i>
    <input type="text" placeholder="ค้นหา..." id="globalSearch">
  </div>

  <div class="user-menu">
    <!-- Notifications -->
    <div class="dropdown">
      <button class="notification-btn" data-bs-toggle="dropdown" aria-expanded="false">
        <i class="fas fa-bell"></i>
        <?php if ($notification_count > 0): ?>
          <span class="notification-badge"><?= $notification_count > 99 ? '99+' : $notification_count ?></span>
        <?php endif; ?>
      </button>
      <ul class="dropdown-menu dropdown-menu-end notification-dropdown">
        <li class="dropdown-header">
          <h6 class="mb-0">การแจ้งเตือน</h6>
          <?php if ($notification_count > 0): ?>
            <small class="text-muted"><?= $notification_count ?> รายการใหม่</small>
          <?php endif; ?>
        </li>
        <li><hr class="dropdown-divider"></li>
        <?php if ($notification_count > 0): ?>
          <li>
            <a class="dropdown-item d-flex align-items-center" href="logs.php">
              <div class="notification-icon bg-danger">
                <i class="fas fa-exclamation-triangle"></i>
              </div>
              <div class="notification-content">
                <div class="notification-title">ข้อผิดพลาดในระบบ</div>
                <div class="notification-time"><?= $notification_count ?> รายการในวันนี้</div>
              </div>
            </a>
          </li>
        <?php else: ?>
          <li>
            <div class="dropdown-item text-center text-muted py-3">
              <i class="fas fa-bell-slash mb-2"></i><br>ไม่มีการแจ้งเตือนใหม่
            </div>
          </li>
        <?php endif; ?>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item text-center small" href="notifications.php">ดูการแจ้งเตือนทั้งหมด</a></li>
      </ul>
    </div>

    <!-- User Profile Dropdown -->
    <div class="dropdown">
      <div class="user-profile" data-bs-toggle="dropdown" aria-expanded="false">
        <?php if ($use_initials): ?>
          <div class="user-avatar user-avatar-initials"><?= htmlspecialchars($initials) ?></div>
        <?php else: ?>
          <img src="<?= htmlspecialchars($avatar_src_with_v) ?>"
               alt="Profile" class="user-avatar user-avatar-img"
               onerror="this.onerror=null;this.src='<?= htmlspecialchars($prefix . $default_web_path) ?>';">
        <?php endif; ?>
        <div class="user-info">
          <div class="user-name"><?= htmlspecialchars($user_firstname.' '.$user_lastname) ?></div>
          <div class="user-role"><?= htmlspecialchars($user_type_name) ?></div>
        </div>
        <i class="fas fa-chevron-down ms-1"></i>
      </div>

      <ul class="dropdown-menu dropdown-menu-end user-dropdown">
        <li class="dropdown-header">
          <div class="d-flex align-items-center">
            <?php if ($use_initials): ?>
              <div class="user-avatar user-avatar-initials me-2"><?= htmlspecialchars($initials) ?></div>
            <?php else: ?>
              <img src="<?= htmlspecialchars($avatar_src_with_v) ?>"
                   alt="Profile" class="user-avatar user-avatar-img me-2"
                   style="width:40px;height:40px"
                   onerror="this.onerror=null;this.src='<?= htmlspecialchars($prefix . $default_web_path) ?>';">
            <?php endif; ?>
            <div>
              <div class="fw-semibold"><?= htmlspecialchars($user_firstname.' '.$user_lastname) ?></div>
              <small class="text-muted"><?= htmlspecialchars($user_email) ?></small>
            </div>
          </div>
        </li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>โปรไฟล์ของฉัน</a></li>
        <li><hr class="dropdown-divider"></li>
        <li>
          <a class="dropdown-item text-danger" href="#" onclick="logoutSwal()">
            <i class="fas fa-sign-out-alt me-2"></i>ออกจากระบบ
          </a>
        </li>
      </ul>
    </div>
  </div>
</nav>

<style>
.user-avatar{width:35px;height:35px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:600}
.user-avatar-initials{background:linear-gradient(135deg,var(--primary-red,#c70000),var(--primary-red-dark,#a50000));color:#fff;font-size:.9rem}
.user-avatar-img{object-fit:cover;border:0}

/* layout styles */
.topbar{
  position:fixed;top:0;left:0;right:0;height:70px;background:#fff;border-bottom:1px solid #e9ecef;
  display:flex;align-items:center;justify-content:space-between;padding:0 2rem;z-index:1000;box-shadow:0 4px 20px rgba(0,0,0,.08)
}
.logo{display:flex;align-items:center;font-size:1.25rem;font-weight:700;color:var(--primary-red,#c70000);text-decoration:none;white-space:nowrap}
.logo:hover{color:var(--primary-red-dark,#a50000)}
.search-box{flex:1;max-width:500px;margin:0 2rem;position:relative}
.search-box i{position:absolute;left:15px;top:50%;transform:translateY(-50%);color:#6c757d;z-index:1}
.search-box input{width:100%;padding:10px 15px 10px 45px;border:2px solid #e9ecef;border-radius:25px;background:#f8f9fa;font-size:.9rem;transition:.3s}
.search-box input:focus{outline:none;border-color:var(--primary-red,#c70000);background:#fff;box-shadow:0 0 0 .2rem rgba(199,0,0,.1)}
.user-menu{display:flex;align-items:center;gap:1rem}
.notification-btn{background:none;border:none;color:#6c757d;font-size:1.1rem;padding:8px;border-radius:50%;position:relative;transition:.2s;width:40px;height:40px;display:flex;align-items:center;justify-content:center}
.notification-btn:hover{background:#f8f9fa;color:var(--primary-red,#c70000);transform:scale(1.05)}
.notification-badge{position:absolute;top:2px;right:2px;background:#dc3545;color:#fff;font-size:.7rem;font-weight:600;padding:2px 6px;border-radius:10px;min-width:18px;text-align:center;line-height:1.2;animation:pulse 2s infinite}
.user-profile{display:flex;align-items:center;padding:6px 12px;border-radius:30px;cursor:pointer;transition:.2s;background:#f8f9fa;border:1px solid #e9ecef}
.user-profile:hover{transform:translateY(-1px);box-shadow:0 2px 8px rgba(0,0,0,.1);background:#e9ecef;border-color:#dee2e6}
.user-info{display:flex;flex-direction:column}
.user-info .user-name{font-weight:600;font-size:.9rem;line-height:1.2;color:#343a40}
.user-info .user-role{font-size:.75rem;color:#6c757d;line-height:1.2}
@keyframes pulse{0%{transform:scale(1)}50%{transform:scale(1.1)}100%{transform:scale(1)}}
@media(max-width:768px){.topbar .search-box{display:none}.user-info{display:none}.topbar{padding:0 1rem}.user-menu{gap:.5rem}.notification-btn{width:35px;height:35px;font-size:1rem}.user-avatar{width:30px;height:30px;font-size:.8rem}}
@media(max-width:480px){.logo{font-size:1rem}.logo i{display:none}.notification-btn{width:32px;height:32px;font-size:.9rem}.user-avatar{width:28px;height:28px;font-size:.7rem}}
</style>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.addEventListener('DOMContentLoaded', function(){
  const globalSearch = document.getElementById('globalSearch');
  if (globalSearch) {
    globalSearch.addEventListener('keypress', function(e){
      if (e.key === 'Enter') {
        const q = this.value.trim();
        if (q) window.location.href = `search.php?q=${encodeURIComponent(q)}`;
      }
    });
  }
});


const LOGOUT_URL = '<?= htmlspecialchars($logout_url, ENT_QUOTES, "UTF-8") ?>';
function logoutSwal(){
  Swal.fire({
    title: 'คุณแน่ใจหรือไม่?',
    text: "คุณต้องการออกจากระบบ",
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#c70000',
    cancelButtonColor: '#6c757d',
    confirmButtonText: 'ใช่, ออกจากระบบ',
    cancelButtonText: 'ยกเลิก'
  }).then((result) => {
    if (result.isConfirmed) {
      window.location.href = LOGOUT_URL;
    }
  });
}
</script>
