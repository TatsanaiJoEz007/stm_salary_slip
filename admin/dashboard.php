<?php
// admin/dashboard.php (reworked + owner-scope + MINEBEA support)
// Dashboard แสดงสถิติการใช้งานตรวจสลิป + หน่วยงาน + recent activity จากตารางจริง
// Force Profile Modal: บังคับสำหรับผู้ใช้ที่ user_status = 2 (Pending)
// เมื่อผู้ใช้เปลี่ยนรหัสผ่าน + อัปโหลดรูปสำเร็จ จะอัปเดต user_status = 1 (Active)

session_start();
require_once('../config/connect.php');
require_once('../function/fx_logs.php');



/* =========================
   In-file AJAX: force_update
   ========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'force_update') {
    header('Content-Type: application/json; charset=utf-8');

    $resp = ['success' => false, 'message' => '', 'redirect' => ''];
    try {
        if (empty($_SESSION['login']) || empty($_SESSION['user_id'])) {
            throw new Exception('กรุณาเข้าสู่ระบบใหม่');
        }
        $user_id = (int)$_SESSION['user_id'];

        // รับค่าจากฟอร์ม
        $current = trim($_POST['current_password'] ?? '');
        $new     = trim($_POST['new_password'] ?? '');
        $confirm = trim($_POST['confirm_password'] ?? '');

        if ($current === '' || $new === '' || $confirm === '') {
            throw new Exception('กรอกข้อมูลให้ครบถ้วน');
        }
        if (strlen($new) < 6) {
            throw new Exception('รหัสผ่านใหม่ต้องมีอย่างน้อย 6 ตัวอักษร');
        }
        if ($new !== $confirm) {
            throw new Exception('ยืนยันรหัสผ่านไม่ตรงกัน');
        }

        // อ่าน hash + สถานะปัจจุบัน
        $stmt = $conn->prepare("SELECT user_pass, user_status FROM tb_user WHERE user_id = ? LIMIT 1");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $rs = $stmt->get_result();
        if (!$rs || $rs->num_rows !== 1) { throw new Exception('ไม่พบผู้ใช้'); }
        $u = $rs->fetch_assoc();
        $stmt->close();

        if (!password_verify($current, $u['user_pass'])) {
            throw new Exception('รหัสผ่านปัจจุบันไม่ถูกต้อง');
        }

        // อัปโหลดรูป (ถ้ามี)
        $profile_path = null;
        if (!empty($_FILES['profile_image']['name'])) {
            $f = $_FILES['profile_image'];
            if ($f['error'] !== UPLOAD_ERR_OK) {
                throw new Exception('อัปโหลดรูปไม่สำเร็จ (err='.$f['error'].')');
            }

            $allow = ['image/jpeg'=>'jpg','image/png'=>'png'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime  = finfo_file($finfo, $f['tmp_name']);
            finfo_close($finfo);

            if (!isset($allow[$mime])) { throw new Exception('รองรับเฉพาะ JPG/PNG'); }
            if ($f['size'] > 2 * 1024 * 1024) { throw new Exception('ไฟล์ใหญ่เกิน 2MB'); }

            $ext = $allow[$mime];
            $dir = __DIR__ . '/../uploads/profile';
            if (!is_dir($dir)) { @mkdir($dir, 0777, true); }

            $fname = 'u'.$user_id.'_'.time().'.'.$ext;
            $dest  = $dir.'/'.$fname;

            if (!move_uploaded_file($f['tmp_name'], $dest)) {
                throw new Exception('บันทึกรูปไม่สำเร็จ');
            }
            // path ที่เก็บใน DB (relative จาก root โครงการ)
            $profile_path = 'uploads/profile/'.$fname;
        }

        // อัปเดตรหัสผ่าน + รูป + timestamp
        $new_hash   = password_hash($new, PASSWORD_BCRYPT);
        $updated_by = $user_id;
        $isPending  = ((int)$u['user_status'] === 2);

        if ($profile_path) {
            if ($isPending) {
                $stmt = $conn->prepare("
                    UPDATE tb_user 
                    SET user_pass = ?, password_changed_at = NOW(), user_profile_image = ?, user_status = 1,
                        updated_at = NOW(), updated_by = ?
                    WHERE user_id = ?
                ");
                $stmt->bind_param("ssii", $new_hash, $profile_path, $updated_by, $user_id);
            } else {
                $stmt = $conn->prepare("
                    UPDATE tb_user 
                    SET user_pass = ?, password_changed_at = NOW(), user_profile_image = ?,
                        updated_at = NOW(), updated_by = ?
                    WHERE user_id = ?
                ");
                $stmt->bind_param("ssii", $new_hash, $profile_path, $updated_by, $user_id);
            }
        } else {
            if ($isPending) {
                $stmt = $conn->prepare("
                    UPDATE tb_user 
                    SET user_pass = ?, password_changed_at = NOW(), user_status = 1,
                        updated_at = NOW(), updated_by = ?
                    WHERE user_id = ?
                ");
                $stmt->bind_param("sii", $new_hash, $updated_by, $user_id);
            } else {
                $stmt = $conn->prepare("
                    UPDATE tb_user 
                    SET user_pass = ?, password_changed_at = NOW(),
                        updated_at = NOW(), updated_by = ?
                    WHERE user_id = ?
                ");
                $stmt->bind_param("sii", $new_hash, $updated_by, $user_id);
            }
        }

        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) { throw new Exception('อัปเดตไม่สำเร็จ'); }

        $_SESSION['user_status'] = 1;

        $resp['success']  = true;
        $resp['message']  = 'อัปเดตสำเร็จ';
        $resp['redirect'] = '../admin/dashboard.php';
    } catch (Exception $e) {
        $resp['success'] = false;
        $resp['message'] = $e->getMessage();
    }

    echo json_encode($resp, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ============ AUTH & MODE ============ */
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header('Location: ../view/login.php'); exit;
}

$userType = (int)($_SESSION['user_type'] ?? 0);
$userId   = (int)($_SESSION['user_id'] ?? 0);

// ===== Owner-scope helpers =====
// ถ้า user_type = 1 → เห็นเฉพาะข้อมูลที่ตัวเองสร้าง (created_by = userId)
// ผูก tb_logs_check_salary ↔ (tb_payroll_data ∪ tb_payroll_hitachi ∪ tb_payroll_minebea) ด้วย employee_code เพื่อตรวจเจ้าของข้อมูล
$isOwnerOnly = ($userType === 1);

// เข้ารหัสการ JOIN เฉพาะตอน owner-only (เพื่อไม่กรองทิ้งสำหรับแอดมิน)
$CREATOR_JOIN = '';
$WHERE_CREATOR = '';
if ($isOwnerOnly) {
  $CREATOR_JOIN = "
    JOIN (
      SELECT employee_code, created_by FROM tb_payroll_data
      UNION ALL
      SELECT employee_code, created_by FROM tb_payroll_hitachi
      UNION ALL
      SELECT employee_code, created_by FROM tb_payroll_minebea
    ) p ON p.employee_code = l.employee_code
  ";
  $WHERE_CREATOR = " AND p.created_by = ? ";
}

/* =========================
   PAGINATION (ต้องอยู่ตรงนี้)
   ========================= */

$perPage = 15;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

/* =========================
   COUNT RECENT
   ========================= */
$sqlCount = "
  SELECT COUNT(*) AS total
  FROM tb_logs_check_salary l
  $CREATOR_JOIN
  WHERE 1=1
  $WHERE_CREATOR
";
$stmt = $conn->prepare($sqlCount);
if ($isOwnerOnly) { $stmt->bind_param("i", $userId); }
$stmt->execute();
$totalRows = (int)$stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

$totalPages = max(1, ceil($totalRows / $perPage));

// ตรวจสถานะโปรไฟล์ของผู้ใช้ปัจจุบัน
$me_profile = ['password_changed_at' => null, 'user_profile_image' => null, 'user_status' => null];
try {
    $stmt = $conn->prepare("SELECT password_changed_at, user_profile_image, user_status FROM tb_user WHERE user_id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $rs = $stmt->get_result();
    if ($rs && $row = $rs->fetch_assoc()) {
        $me_profile['password_changed_at'] = $row['password_changed_at'];
        $me_profile['user_profile_image']  = $row['user_profile_image'];
        $me_profile['user_status']         = (int)$row['user_status'];
    }
    $stmt->close();
} catch (Exception $e) { /* ignore */ }

// บังคับเปิดโมดอลเมื่อ user_status = 2 (Pending)
$mustCompleteProfile = ((int)$me_profile['user_status'] === 2);
$showAdminUI = !$mustCompleteProfile;

/**
 * ########## DATA LAYER ##########
 * - สถิติหลักสำหรับการ์ด/กราฟ (filter ตามเจ้าของเมื่อ type=1)
 * - สถิติด่วน (วันนี้)
 * - Recent activity (tb_logs_check_salary) + เติมเลขบัญชีจาก payroll ทั้งหมด (งวดล่าสุดต่อพนักงาน)
 * - Unit summary (รวม tb_payroll_data + tb_payroll_hitachi + tb_payroll_minebea)
 */

// --- Utility: safe fetch all ---
function fetch_all_assoc(mysqli_stmt $stmt): array {
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    if ($res) { while ($r = $res->fetch_assoc()) { $rows[] = $r; } }
    $stmt->close();
    return $rows;
}

// หากเป็นโหมด "เฉพาะ modal" ก็ข้าม query หนัก ๆ เพื่อความเร็ว
$login7 = []; $quick = ['users_today'=>0,'views_today'=>0]; $recent = []; $unit_rows = [];
if ($showAdminUI) {
    // 1) Login (view slip) last 7 days
    try {
        $sql = "
            SELECT DATE(l.last_access_time) AS d, SUM(l.view_count) AS c
            FROM tb_logs_check_salary l
            $CREATOR_JOIN
            WHERE l.last_access_time >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
            $WHERE_CREATOR
            GROUP BY DATE(l.last_access_time)
            ORDER BY d ASC
        ";
        $stmt = $conn->prepare($sql);
        if ($isOwnerOnly) { $stmt->bind_param("i", $userId); }
        $login7 = fetch_all_assoc($stmt);
    } catch (Exception $e) { $login7 = []; }

    // 2) Quick stats (today)
    try {
        $sql = "
            SELECT 
                SUM(CASE WHEN DATE(l.last_access_time)=CURDATE() THEN 1 ELSE 0 END) AS users_today,
                SUM(CASE WHEN DATE(l.last_access_time)=CURDATE() THEN l.view_count ELSE 0 END) AS views_today
            FROM tb_logs_check_salary l
            $CREATOR_JOIN
            WHERE 1=1
            $WHERE_CREATOR
        ";
        $stmt = $conn->prepare($sql);
        if ($isOwnerOnly) { $stmt->bind_param("i", $userId); }
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $r = $res->fetch_assoc()) {
            $quick['users_today'] = (int)($r['users_today'] ?? 0);
            $quick['views_today'] = (int)($r['views_today'] ?? 0);
        }
        $stmt->close();
    } catch (Exception $e) { /* keep defaults */ }

    // 3) Recent activity (เติมเลขบัญชีด้วย PAYROLL UNION: งวดล่าสุดต่อพนักงาน)
    try {
        $sql = "
            SELECT 
              l.employee_code,
              l.employee_name,
              COALESCE(l.account_number, pu.account_number) AS account_number,
              l.department,
              l.company_name,
              l.unit_name,
              l.view_count,
              l.last_access_time
            FROM tb_logs_check_salary l
            $CREATOR_JOIN
            LEFT JOIN (
              -- tb_payroll_data: ล่าสุดต่อพนักงาน
              SELECT d.employee_code, d.account_number
              FROM tb_payroll_data d
              INNER JOIN (
                SELECT employee_code, MAX(pay_period) AS max_period
                FROM tb_payroll_data
                GROUP BY employee_code
              ) md ON md.employee_code = d.employee_code AND md.max_period = d.pay_period

              UNION ALL

              -- tb_payroll_hitachi: ล่าสุดต่อพนักงาน
              SELECT h.employee_code, h.account_number
              FROM tb_payroll_hitachi h
              INNER JOIN (
                SELECT employee_code, MAX(pay_period) AS max_period
                FROM tb_payroll_hitachi
                GROUP BY employee_code
              ) mh ON mh.employee_code = h.employee_code AND mh.max_period = h.pay_period

              UNION ALL

              -- tb_payroll_minebea: ล่าสุดต่อพนักงาน (map bank_account_no -> account_number)
              SELECT m.employee_code, m.bank_account_no AS account_number
              FROM tb_payroll_minebea m
              INNER JOIN (
                SELECT employee_code, MAX(pay_period) AS max_period
                FROM tb_payroll_minebea
                GROUP BY employee_code
              ) mm ON mm.employee_code = m.employee_code AND mm.max_period = m.pay_period
            ) pu ON pu.employee_code = l.employee_code
            WHERE 1=1
            $WHERE_CREATOR
            ORDER BY l.last_access_time DESC
            LIMIT ?,?
        ";
        $stmt = $conn->prepare($sql);
        if ($isOwnerOnly) {
          $stmt->bind_param("iii", $userId, $offset, $perPage);
        } else {
            $stmt->bind_param("ii", $offset, $perPage);
        }

        $recent = fetch_all_assoc($stmt);
    } catch (Exception $e) { $recent = []; }

    // 4) Unit summary (stat-cards + doughnut)
    try {
        if ($isOwnerOnly) {
            $sql = "
                SELECT unit_name, COUNT(*) AS cnt FROM (
                    SELECT COALESCE(NULLIF(TRIM(unit_name),''),'ไม่ระบุ') AS unit_name
                    FROM tb_payroll_data WHERE created_by = ?
                    UNION ALL
                    SELECT COALESCE(NULLIF(TRIM(unit_name),''),'ไม่ระบุ') AS unit_name
                    FROM tb_payroll_hitachi WHERE created_by = ?
                    UNION ALL
                    SELECT COALESCE(NULLIF(TRIM(unit_name),''),'ไม่ระบุ') AS unit_name
                    FROM tb_payroll_minebea WHERE created_by = ?
                ) t
                GROUP BY unit_name
                ORDER BY cnt DESC, unit_name ASC
            ";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('iii', $userId, $userId, $userId);
        } else {
            $sql = "
                SELECT unit_name, COUNT(*) AS cnt FROM (
                    SELECT COALESCE(NULLIF(TRIM(unit_name),''),'ไม่ระบุ') AS unit_name FROM tb_payroll_data
                    UNION ALL
                    SELECT COALESCE(NULLIF(TRIM(unit_name),''),'ไม่ระบุ') AS unit_name FROM tb_payroll_hitachi
                    UNION ALL
                    SELECT COALESCE(NULLIF(TRIM(unit_name),''),'ไม่ระบุ') AS unit_name FROM tb_payroll_minebea
                ) t
                GROUP BY unit_name
                ORDER BY cnt DESC, unit_name ASC
            ";
            $stmt = $conn->prepare($sql);
        }
        $unit_rows = fetch_all_assoc($stmt);
    } catch (Exception $e) { $unit_rows = []; }
}

// เตรียม labels/data สำหรับ chart
$user_type_labels = []; $user_type_counts = [];
foreach ($unit_rows as $row) {
    $user_type_labels[] = $row['unit_name'];
    $user_type_counts[] = (int)$row['cnt'];
}

// กราฟ 7 วัน
$thai_days = ['Monday'=>'จันทร์','Tuesday'=>'อังคาร','Wednesday'=>'พุธ','Thursday'=>'พฤหัส','Friday'=>'ศุกร์','Saturday'=>'เสาร์','Sunday'=>'อาทิตย์'];
$login_labels = []; $login_values = [];
for ($i=6; $i>=0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $day_name = $thai_days[date('l', strtotime($date))];
    $login_labels[] = $day_name;

    $found = 0;
    foreach ($login7 as $r) { if ($r['d'] === $date) { $found = (int)$r['c']; break; } }
    $login_values[] = $found;
}
$unit_cards = array_slice($unit_rows, 0, 4);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    add_activity_log($conn, [
        'action'      => 'visit_dashboard',
        'entity_type' => 'page',
        'entity_id'   => null,
        'details'     => [
            'query'               => $_GET,
            'mustCompleteProfile' => (bool)$mustCompleteProfile,
            'user_status'         => $_SESSION['user_status'] ?? null,
            'path'                => $_SERVER['REQUEST_URI'] ?? 'admin/dashboard.php'
        ]
    ]);
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard - STM Salary Slip</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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

/* ===== NAVBAR ===== */
.topbar{
  position:fixed;top:0;left:0;right:0;height:var(--topbar-height);
  background:#fff;border-bottom:1px solid #e9ecef;display:flex;align-items:center;justify-content:space-between;
  padding:0 2rem;z-index:1000;box-shadow:var(--card-shadow);
}
.logo{display:flex;align-items:center;font-size:1.25rem;font-weight:700;color:var(--primary-red);text-decoration:none;white-space:nowrap}
.logo:hover{color:var(--primary-red-dark)}
.search-box{flex:1;max-width:500px;margin:0 2rem;position:relative}
.search-box i{position:absolute;left:15px;top:50%;transform:translateY(-50%);color:#6c757d;z-index:1}
.search-box input{width:100%;padding:10px 15px 10px 45px;border:2px solid #e9ecef;border-radius:25px;background:#f8f9fa;font-size:.9rem;transition:.3s}
.search-box input:focus{outline:none;border-color:var(--primary-red);background:#fff;box-shadow:0 0 0 .2rem rgba(199,0,0,.1)}
.user-menu{display:flex;align-items:center;gap:1rem}
.notification-btn{background:none;border:none;color:#6c757d;font-size:1.1rem;padding:8px;border-radius:50%;position:relative;transition:.3s;width:40px;height:40px;display:flex;align-items:center;justify-content:center}
.notification-btn:hover{background:#f8f9fa;color:var(--primary-red)}
.notification-badge{position:absolute;top:2px;right:2px;background:#dc3545;color:#fff;font-size:.7rem;font-weight:600;padding:2px 6px;border-radius:10px;min-width:18px;text-align:center;line-height:1.2}
.user-profile{display:flex;align-items:center;padding:6px 12px;border-radius:30px;cursor:pointer;transition:.3s;background:#f8f9fa;border:1px solid #e9ecef}
.user-profile:hover{background:#e9ecef;border-color:#dee2e6}
.user-avatar{width:35px;height:35px;border-radius:50%;background:linear-gradient(135deg,var(--primary-red),var(--primary-red-dark));color:#fff;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:.9rem;margin-right:10px}
.user-info{display:flex;flex-direction:column}
.user-info .user-name{font-weight:600;font-size:.9rem;line-height:1.2;color:#343a40}
.user-info .user-role{font-size:.75rem;color:#6c757d;line-height:1.2}

/* ===== Sidebar / Right Sidebar ===== */
.sidebar{
  position:fixed;top:var(--topbar-height);left:0;width:var(--sidebar-width);
  height:calc(100vh - var(--topbar-height));background:#fff;box-shadow:var(--card-shadow);z-index:999;overflow-y:auto
}
.right-sidebar{
  position:fixed;top:var(--topbar-height);right:0;width:var(--right-sidebar-width);
  height:calc(100vh - var(--topbar-height));background:#fff;box-shadow:var(--card-shadow);
  z-index:999;overflow-y:auto;padding:1.5rem
}
.right-sidebar h5{color:var(--primary-red);margin-bottom:1.5rem;font-weight:600}
.activity-item{display:flex;align-items:flex-start;gap:1rem;padding:1rem 0;border-bottom:1px solid #e9ecef}
.activity-item:last-child{border-bottom:none}
.activity-icon{width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-size:.9rem;background:linear-gradient(135deg,#667eea 0%,#764ba2 100%)}
.activity-content{flex:1}
.activity-title{font-weight:500;margin-bottom:.25rem;font-size:.9rem}
.activity-time{font-size:.8rem;color:#6c757d}

/* ===== Main content ===== */
.main-content{margin-left:var(--sidebar-width);margin-right:var(--right-sidebar-width);margin-top:var(--topbar-height);padding:2rem;min-height:calc(100vh - var(--topbar-height))}
.dashboard-card{background:#fff;border-radius:var(--border-radius);box-shadow:var(--card-shadow);padding:1.5rem;margin-bottom:2rem}
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:1.5rem;margin-bottom:2rem}
.stat-card{background:#fff;border-radius:var(--border-radius);box-shadow:var(--card-shadow);padding:1.5rem;text-align:center;position:relative;overflow:hidden}
.stat-card::before{content:'';position:absolute;top:0;left:0;right:0;height:4px;background:linear-gradient(90deg,var(--primary-red),#ff6b6b)}
.stat-value{font-size:2rem;font-weight:700;color:var(--primary-red);margin-top:.25rem}
.stat-label{color:#6c757d;font-weight:500}
.chart-container{position:relative;height:300px;margin-top:1rem}

/* table (recent in main) */
.activity-table{width:100%;border-collapse:collapse}
.activity-table th,.activity-table td{padding:1rem;text-align:left;border-bottom:1px solid #e9ecef}
.activity-table th{background:#f8f9fa;font-weight:600;color:#495057}

/* Quick stat boxes (right) */
.quick-stat-item{background:#f8f9fa;padding:1rem;border-radius:var(--border-radius);margin-bottom:1rem}
.quick-stat-value{font-size:1.5rem;font-weight:700;color:#c70000}
.quick-stat-label{font-size:.8rem;color:#6c757d;margin-top:.25rem}

/* Overlay mode: เมื่อ status=2 ต้องอัปเดตโปรไฟล์ */
.force-only-overlay{position:fixed;inset:0;background:#f8f9fa;z-index:900}

/* ===== Modal: White-Red theme ===== */
.modal-content { border:2px solid var(--primary-red); border-radius:16px; }
.modal-header { background:linear-gradient(135deg, var(--primary-red), var(--primary-red-dark)); color:#fff; }
.modal-title  { font-weight:600; }
.btn-primary  { background:var(--primary-red); border-color:var(--primary-red-dark); }
.btn-primary:hover { background:var(--primary-red-dark); border-color:var(--primary-red-dark); }
.form-label { font-weight:500; }
.preview-wrap { display:flex; align-items:center; gap:12px; }
.preview-box { width:92px; height:92px; border:2px dashed var(--primary-red); border-radius:12px; display:flex; align-items:center; justify-content:center; overflow:hidden; background:#fff; }
.preview-box img { width:100%; height:100%; object-fit:cover; }
.help-text { font-size:.85rem; color:#6c757d; }

/* Responsive */
@media(max-width:768px){
  .sidebar,.right-sidebar{display:none}
  .main-content{margin:var(--topbar-height) 0 0 0;padding:1rem}
  .search-box{display:none}
}


/* Hiding Block Unit*/
.unit-hidden{ display:none; }

.pagination .page-link{
  border-radius:6px;
  margin:0 2px;
}
.pagination .active .page-link{
  background:#c70000;
  border-color:#c70000;
}



</style>
</head>
<body>

<?php if ($showAdminUI): ?>
  <?php include_once('widget/navbar.php'); ?>
  <?php include_once('widget/sidebar.php'); ?>
<?php else: ?>
  <!-- โหมดเฉพาะ Modal (status=2 ต้องอัปเดต) — ปิดทับทั้งหน้า -->
  <div class="force-only-overlay"></div>
<?php endif; ?>

<?php if ($showAdminUI): ?>
<!-- Right Sidebar -->
<aside class="right-sidebar">
  <h5><i class="fas fa-bolt me-2"></i>สถิติด่วน</h5>
  <div class="quick-stats">
    <div class="quick-stat-item">
      <div class="quick-stat-value"><?= number_format($quick['users_today']) ?></div>
      <div class="quick-stat-label">ผู้ใช้งานระบบวันนี้</div>
    </div>
    <div class="quick-stat-item">
      <div class="quick-stat-value"><?= number_format($quick['views_today']) ?></div>
      <div class="quick-stat-label">จำนวนการเข้าใช้งานระบบ (รวม)</div>
    </div>
  </div>

  <h5><i class="fas fa-clock me-2"></i>กิจกรรมล่าสุด</h5>
  <div class="recent-activity">
    <?php if (empty($recent)): ?>
      <div class="text-center text-muted py-3"><i class="fas fa-info-circle mb-2"></i><br>ไม่มีกิจกรรมล่าสุด</div>
    <?php else: foreach ($recent as $rc): ?>
      <div class="activity-item">
        <div class="activity-icon"><i class="fas fa-receipt"></i></div>
        <div class="activity-content">
          <div class="activity-title">
            <?= htmlspecialchars($rc['employee_code']) ?> - <?= htmlspecialchars($rc['employee_name']) ?>
          </div>
          <div class="text-muted" style="font-size:.85rem;">
            บัญชี: <?= htmlspecialchars($rc['account_number'] ?: '-') ?> · แผนก: <?= htmlspecialchars($rc['department'] ?: '-') ?><br>
            บริษัท: <?= htmlspecialchars($rc['company_name'] ?: '-') ?> · หน่วยงาน: <?= htmlspecialchars($rc['unit_name'] ?: '-') ?>
            · เข้าชมรวม: <?= (int)$rc['view_count'] ?>
          </div>
          <div class="activity-time"><?= date('d/m/Y H:i', strtotime($rc['last_access_time'])) ?></div>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>
</aside>

<main class="main-content">

  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h2 class="mb-1">Dashboard</h2>
      <p class="text-muted mb-0">สถิติการใช้งานตรวจสลิปเงินเดือน & ภาพรวมหน่วยงาน</p>
    </div>
    <div><span class="text-muted">วันที่: </span><span id="currentDate"></span></div>
  </div>

  <!-- Unit stat cards (top 4) -->
  <div class="stats-grid">
    <?php if (empty($unit_cards)): ?>
      <div class="stat-card">
        <div class="stat-label">หน่วยงาน</div>
        <div class="stat-value">0</div>
        <div class="text-muted">ไม่มีข้อมูล</div>
      </div>
    <?php else: foreach ($unit_rows as $i => $u): ?>
      <div class="stat-card <?= $i >= 6 ? 'unit-hidden' : '' ?>">
        <div class="stat-label"><?= htmlspecialchars($u['unit_name']) ?></div>
        <div class="stat-value"><?= number_format((int)$u['cnt']) ?></div>
        <div class="text-muted">จำนวนคน</div>
      </div>
    <?php endforeach; endif; ?>
  </div>
  <div class="text-center mt-2">
    <button id="toggleUnitBtn" class="btn btn-outline-danger btn-sm">
      <i class="fas fa-chevron-down me-1"></i> แสดงทั้งหมด
    </button>
  </div>


  <!-- Charts Row -->
  <div class="row">
    <div class="col-lg-8">
      <div class="dashboard-card">
        <h5 class="mb-3">
          <i class="fas fa-chart-line me-2 text-primary"></i>
          สถิติการเข้าดูสลิปเงินเดือน (7 วันที่ผ่านมา)
        </h5>
        <div class="chart-container"><canvas id="loginChart"></canvas></div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="dashboard-card">
        <h5 class="mb-3">
          <i class="fas fa-chart-pie me-2 text-primary"></i>
          ประเภทผู้ใช้งานตามหน่วยงาน
        </h5>
        <div class="chart-container"><canvas id="userTypeChart"></canvas></div>
      </div>
    </div>
  </div>

  <!-- Recent Activity (table in main — optional, keep brief) -->
  <div class="dashboard-card">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 class="mb-0">
        <i class="fas fa-history me-2 text-primary"></i>
        กิจกรรมล่าสุด (สรุป)
      </h5>

      <div class="input-group input-group-sm" style="max-width:260px;">
        <span class="input-group-text bg-light">
          <i class="fas fa-search"></i>
        </span>
        <input type="text"
              id="recentSearch"
              class="form-control"
              placeholder="ค้นหา รหัส / ชื่อ / หน่วยงาน">
      </div>
    </div>

    <div class="table-responsive">
      <table class="activity-table">
        <thead>
          <tr>
            <th>รหัสพนักงาน</th>
            <th>ชื่อ-นามสกุล</th>
            <th>บัญชี</th>
            <th>แผนก</th>
            <th>หน่วยงาน</th>
            <th>เข้าชมรวม</th>
            <th>เวลา</th>
          </tr>
        </thead>

        <tbody id="recentTable">

          <?php if (empty($recent)): ?>
            <tr><td colspan="7" class="text-center text-muted py-4">ไม่มีกิจกรรมล่าสุด</td></tr>
          <?php else: foreach ($recent as $rc): ?>
            <tr>
              <td><?= htmlspecialchars($rc['employee_code']) ?></td>
              <td><?= htmlspecialchars($rc['employee_name']) ?></td>
              <td><?= htmlspecialchars($rc['account_number'] ?: '-') ?></td>
              <td><?= htmlspecialchars($rc['department'] ?: '-') ?></td>
              <td><?= htmlspecialchars($rc['unit_name'] ?: '-') ?></td>
              <td><?= number_format((int)$rc['view_count']) ?></td>
              <td><?= date('d/m/Y H:i', strtotime($rc['last_access_time'])) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>

      <div class="text-muted small">
        แสดง <?= $offset + 1 ?> –
        <?= min($offset + $perPage, $totalRows) ?>
        จากทั้งหมด <?= number_format($totalRows) ?> รายการ
      </div>


        <?php
        $range = 2; // จำนวนหน้าข้างซ้าย-ขวาที่จะแสดง
        $start = max(1, $page - $range);
        $end   = min($totalPages, $page + $range);
        ?>

        <nav class="mt-3">
          <ul class="pagination pagination-sm justify-content-end align-items-center">

            <!-- First -->
            <li class="page-item <?= $page == 1 ? 'disabled' : '' ?>">
              <a class="page-link" href="?page=1">&laquo;</a>
            </li>

            <!-- Prev -->
            <li class="page-item <?= $page == 1 ? 'disabled' : '' ?>">
              <a class="page-link" href="?page=<?= $page-1 ?>">&lsaquo;</a>
            </li>

            <?php if ($start > 1): ?>
              <li class="page-item disabled"><span class="page-link">…</span></li>
            <?php endif; ?>

            <?php for ($i=$start; $i<=$end; $i++): ?>
              <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>

            <?php if ($end < $totalPages): ?>
              <li class="page-item disabled"><span class="page-link">…</span></li>
            <?php endif; ?>

            <!-- Next -->
            <li class="page-item <?= $page == $totalPages ? 'disabled' : '' ?>">
              <a class="page-link" href="?page=<?= $page+1 ?>">&rsaquo;</a>
            </li>

            <!-- Last -->
            <li class="page-item <?= $page == $totalPages ? 'disabled' : '' ?>">
              <a class="page-link" href="?page=<?= $totalPages ?>">&raquo;</a>
            </li>

          </ul>
        </nav>



    </div>
  </div>

</main>
<?php endif; ?><!-- end showAdminUI -->

<!-- Modal: First-time password reset & photo upload -->
<?php if ($mustCompleteProfile): ?>
<div class="modal fade" id="profileForceModal" tabindex="-1" aria-labelledby="profileForceLabel" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="profileForceLabel">อัปเดตโปรไฟล์ก่อนใช้งาน</h5>
      </div>
      <div class="modal-body">
        <div class="alert alert-light border border-danger">
          โปรดตั้งรหัสผ่านใหม่ และอัปโหลดรูปโปรไฟล์ของคุณ (รองรับ JPG/PNG สูงสุด 2MB)
        </div>

        <form id="profileForceForm" enctype="multipart/form-data">
          <div class="mb-3">
            <label class="form-label">รหัสผ่านปัจจุบัน</label>
            <input type="password" class="form-control" name="current_password" required>
          </div>
          <div class="mb-3">
            <label class="form-label">รหัสผ่านใหม่</label>
            <input type="password" class="form-control" name="new_password" minlength="6" required>
          </div>
          <div class="mb-3">
            <label class="form-label">ยืนยันรหัสผ่านใหม่</label>
            <input type="password" class="form-control" name="confirm_password" minlength="6" required>
          </div>

          <div class="mb-2">
            <label class="form-label">รูปโปรไฟล์ (แนะนำ 1:1 เช่น 400x400)</label>
            <div class="preview-wrap">
              <div class="preview-box"><img id="imgPreview" alt=""></div>
              <input type="file" class="form-control" name="profile_image" id="profile_image" accept=".jpg,.jpeg,.png" required>
            </div>
            <div class="help-text mt-1">ไฟล์ .jpg / .png ขนาดไม่เกิน 2MB</div>
          </div>

          <div class="d-grid mt-3">
            <button type="submit" class="btn btn-primary" id="btnProfileSave">
              บันทึก
            </button>
          </div>
        </form>
      </div>
      <div class="modal-footer" style="border:none;">
        <small class="text-muted">จำเป็นต้องอัปเดตก่อนใช้งานระบบ</small>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Thai date today
document.getElementById('currentDate')?.append(
  new Date().toLocaleDateString('th-TH',{year:'numeric',month:'long',day:'numeric'})
);

// แสดง Modal อัตโนมัติ (เฉพาะ user_status = 2)
const mustCompleteProfile = <?= $mustCompleteProfile ? 'true' : 'false' ?>;
if (mustCompleteProfile) {
  const m = new bootstrap.Modal(document.getElementById('profileForceModal'));
  m.show();
}

// พรีวิวรูป
document.getElementById('profile_image')?.addEventListener('change', (e) => {
  const file = e.target.files?.[0];
  const img  = document.getElementById('imgPreview');
  if (!img) return;
  if (!file) { img.src = ''; return; }
  const reader = new FileReader();
  reader.onload = ev => { img.src = ev.target.result; };
  reader.readAsDataURL(file);
});

// ส่งฟอร์มอัปเดตโปรไฟล์ (POST มาที่ไฟล์นี้เอง action=force_update)
document.getElementById('profileForceForm')?.addEventListener('submit', async (e) => {
  e.preventDefault();
  const btn = document.getElementById('btnProfileSave');
  btn.disabled = true;

  try {
    const fd = new FormData(e.target);
    fd.append('action', 'force_update');

    const url  = window.location.pathname + '?_=' + Date.now(); // กัน cache
    const resp = await fetch(url, { method: 'POST', body: fd });
    const data = await resp.json();

    if (data.success) {
      Swal.fire({ icon: 'success', title: 'อัปเดตสำเร็จ', text: 'กำลังเปลี่ยนหน้า...', timer: 1400, showConfirmButton: false })
      .then(() => {
        window.location.href = data.redirect || '../admin/dashboard.php';
      });
    } else {
      Swal.fire({ icon: 'error', title: 'ไม่สำเร็จ', text: data.message || 'เกิดข้อผิดพลาด' });
    }
  } catch (err) {
    Swal.fire({ icon: 'error', title: 'ไม่สำเร็จ', text: 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้' });
  } finally {
    btn.disabled = false;
  }
});
</script>

<?php if ($showAdminUI): ?>
<script>
// Charts เฉพาะโหมดแอดมิน (มี DOM ของกราฟ)
const loginCtx = document.getElementById('loginChart')?.getContext('2d');
if (loginCtx) {
  new Chart(loginCtx,{
    type:'line',
    data:{
      labels: <?= json_encode($login_labels, JSON_UNESCAPED_UNICODE) ?>,
      datasets:[{
        label:'จำนวนการเข้าดู (ครั้ง)',
        data: <?= json_encode($login_values) ?>,
        borderColor:'#c70000',
        backgroundColor:'rgba(199,0,0,0.1)',
        borderWidth:3, fill:true, tension:0.4,
        pointBackgroundColor:'#c70000', pointBorderColor:'#fff',
        pointBorderWidth:2, pointRadius:5
      }]
    },
    options:{
      responsive:true, maintainAspectRatio:false,
      plugins:{ legend:{display:false} },
      scales:{
        y:{ beginAtZero:true, grid:{color:'rgba(0,0,0,0.1)'}, ticks:{color:'#6c757d'} },
        x:{ grid:{display:false}, ticks:{color:'#6c757d'} }
      }
    }
  });
}

const userTypeCtx = document.getElementById('userTypeChart')?.getContext('2d');
if (userTypeCtx) {
  new Chart(userTypeCtx,{
    type:'doughnut',
    data:{
      labels: <?= json_encode($user_type_labels, JSON_UNESCAPED_UNICODE) ?>,
      datasets:[{ data: <?= json_encode($user_type_counts) ?>,
        backgroundColor:['#c70000','#28a745','#ffc107','#00bcd4','#9c27b0','#607d8b','#8bc34a','#ff9800','#795548','#3f51b5'],
        borderWidth:0, hoverOffset:10
      }]
    },
    options:{
      responsive:true, maintainAspectRatio:false,
      plugins:{ legend:{position:'bottom', labels:{usePointStyle:true, color:'#6c757d'}} }
    }
  });
}
</script>
<?php endif; ?>

<?php
$shouldStartTour = isset($_GET['tour']) && $_GET['tour'] === 'dashboard';
?>
<?php if ($showAdminUI): // โหลดเฉพาะเมื่อ UI หลักแสดง (ไม่ใช่โหมดบังคับ modal) ?>
  <?php if ($shouldStartTour): ?>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intro.js/minified/introjs.min.css">
    <script src="https://cdn.jsdelivr.net/npm/intro.js/minified/intro.min.js"></script>
    <script src="js/tours/dashboard.tour.js"></script>
    <script>
      document.addEventListener('DOMContentLoaded', () => {
        const KEY = 'tourSeen_dashboard';
        // ถ้าอยากให้เล่นทุกครั้งเมื่อมี ?tour=dashboard ให้ "ไม่" ใช้ localStorage
        // if (!localStorage.getItem(KEY)) { localStorage.setItem(KEY, '1'); }
        startDashboardTour();
      });
    </script>
  <?php endif; ?>
<?php endif; ?>


<script>
/* ===== Unit Toggle ===== */
(function(){
  const btn = document.getElementById('toggleUnitBtn');
  if (!btn) return;

  let open = false;
  btn.addEventListener('click', () => {
    open = !open;
    document.querySelectorAll('.unit-hidden')
      .forEach(el => el.style.display = open ? 'block' : 'none');

    btn.innerHTML = open
      ? '<i class="fas fa-chevron-up me-1"></i> ซ่อน'
      : '<i class="fas fa-chevron-down me-1"></i> แสดงทั้งหมด';
  });
})();

/* ===== Search Recent ===== */
(function(){
  const input = document.getElementById('recentSearch');
  const body  = document.getElementById('recentTable');
  if (!input || !body) return;

  input.addEventListener('keyup', () => {
    const q = input.value.toLowerCase();
    body.querySelectorAll('tr').forEach(tr => {
      tr.style.display = tr.innerText.toLowerCase().includes(q) ? '' : 'none';
    });
  });
})();
</script>

</body>
</html>
