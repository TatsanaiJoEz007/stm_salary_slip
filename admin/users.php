<?php
// admin/users.php

session_start();
require_once('../config/connect.php');

// ===== Auth (อนุญาตทั้ง Admin 999 และ Superadmin 9999) =====
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header('Location: ../view/login.php'); exit;
}
if (!isset($_SESSION['user_type']) || !in_array((int)$_SESSION['user_type'], [999, 9999], true)) {
    header('Location: dashboard.php'); exit;
}

// ===== AJAX Handlers =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    try {
        $action = $_POST['action'];

        if ($action === 'add_user') {
            // ---- Create user ----
            $firstname = trim($_POST['firstname'] ?? '');
            $lastname  = trim($_POST['lastname'] ?? '');
            $email     = trim($_POST['email'] ?? '');
            $phone     = trim($_POST['phone'] ?? '');
            $user_type_new = (int)($_POST['user_type'] ?? 1); // 1=Employee, 999=Admin

            // Validation
            if ($firstname === '' || $lastname === '' || $email === '') {
                throw new Exception('กรุณากรอกข้อมูลที่จำเป็นให้ครบ');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('รูปแบบอีเมลไม่ถูกต้อง');
            }
            if (!in_array($user_type_new, [1, 999], true)) {
                throw new Exception('สิทธิ์ผู้ใช้ไม่ถูกต้อง');
            }

            // Check duplicate email
            $check = $conn->prepare("SELECT user_id FROM tb_user WHERE user_email = ?");
            $check->bind_param("s", $email);
            $check->execute();
            $dup = $check->get_result();
            if ($dup && $dup->num_rows > 0) {
                throw new Exception('อีเมลนี้มีอยู่ในระบบแล้ว');
            }

            // Default password
            $default_password = 'stmlover';
            $hashed = password_hash($default_password, PASSWORD_DEFAULT);

            // รูปโปรไฟล์ค่าเริ่มต้น (web-path)
            $default_profile_image = 'admin/widget/img/employee.png';

            // Insert: user_status = 2 (ตามที่ขอ), user_type = จาก dropdown
            $created_by = (int)($_SESSION['user_id'] ?? 0);
            $stmt = $conn->prepare("
                INSERT INTO tb_user
                    (user_firstname, user_lastname, user_email, user_pass, user_phone, user_profile_image, user_type, user_status, created_by, created_at)
                VALUES
                    (?, ?, ?, ?, ?, ?, ?, 2, ?, NOW())
            ");
            $stmt->bind_param("ssssssii", $firstname, $lastname, $email, $hashed, $phone, $default_profile_image, $user_type_new, $created_by);

            if (!$stmt->execute()) {
                throw new Exception('เกิดข้อผิดพลาดในการบันทึกข้อมูล');
            }

            echo json_encode([
                'success' => true,
                'message' => 'เพิ่มผู้ใช้งานสำเร็จ',
                'default_password' => $default_password
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'delete_user') {
            $user_id = (int)($_POST['user_id'] ?? 0);
            if ($user_id <= 0) throw new Exception('ข้อมูลไม่ถูกต้อง');

            if (isset($_SESSION['user_id']) && $user_id === (int)$_SESSION['user_id']) {
                throw new Exception('ไม่สามารถลบบัญชีของตัวเองได้');
            }

            // กันลบ Superadmin
            $stmt = $conn->prepare("DELETE FROM tb_user WHERE user_id = ? AND user_type != 9999");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();

            if ($stmt->affected_rows <= 0) {
                throw new Exception('ไม่สามารถลบผู้ใช้งานได้');
            }

            echo json_encode(['success' => true, 'message' => 'ลบผู้ใช้งานสำเร็จ'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'toggle_status') {
            $user_id = (int)($_POST['user_id'] ?? 0);
            $status  = (int)($_POST['status'] ?? -1);
            // อนุญาต 0/1/2 (แม้ปุ่ม UI จะสลับ 0<->1 เป็นหลัก)
            if (!in_array($status, [0,1,2], true)) throw new Exception('สถานะไม่ถูกต้อง');

            if (isset($_SESSION['user_id']) && $user_id === (int)$_SESSION['user_id']) {
                throw new Exception('ไม่สามารถเปลี่ยนสถานะบัญชีของตัวเองได้');
            }

            // กันเปลี่ยนสถานะ Superadmin
            $updated_by = (int)($_SESSION['user_id'] ?? 0);
            $stmt = $conn->prepare("
                UPDATE tb_user
                SET user_status = ?, updated_by = ?, updated_at = NOW()
                WHERE user_id = ? AND user_type != 9999
            ");
            $stmt->bind_param("iii", $status, $updated_by, $user_id);
            $stmt->execute();

            if ($stmt->affected_rows <= 0) {
                throw new Exception('ไม่สามารถเปลี่ยนสถานะได้');
            }

            $status_text = ($status === 1 ? 'เปิดใช้งาน' : ($status === 0 ? 'ปิดใช้งาน' : 'ตั้งเป็นรอเปิดใช้งาน'));
            echo json_encode(['success' => true, 'message' => $status_text . 'ผู้ใช้งานสำเร็จ'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        throw new Exception('การดำเนินการไม่ถูกต้อง');
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// ====== Fetch users for table (เพิ่มกรองตามสิทธิ์/สถานะ/ค้นหา) ======
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? (int)$_GET['status'] : -1;     // -1=all, 0,1,2
$role_filter   = isset($_GET['role'])   ? (int)$_GET['role']   : -1;     // -1=all, 1,999,9999

$sql   = "SELECT * FROM tb_user WHERE user_type != 9999";
$params = []; $types = "";

// กรองสิทธิ์
if (in_array($role_filter, [1, 999, 9999], true)) {
    $sql .= " AND user_type = ?";
    $params[] = $role_filter; $types .= "i";
} else {
    // โชว์ทุกสิทธิ์ (รวม Superadmin ด้วย)
}

// ค้นหา
if ($search !== '') {
    $sql .= " AND (user_firstname LIKE ? OR user_lastname LIKE ? OR user_email LIKE ? OR user_phone LIKE ?)";
    $like = "%{$search}%";
    array_push($params, $like, $like, $like, $like);
    $types .= "ssss";
}

// กรองสถานะ
if ($status_filter >= 0) {
    $sql .= " AND user_status = ?";
    $params[] = $status_filter; $types .= "i";
}

$sql .= " ORDER BY created_at DESC";
$stmt = $conn->prepare($sql);
if (!empty($params)) { $stmt->bind_param($types, ...$params); }
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ====== Stats cards (นับเฉพาะ Admin/Employee) ======
$stats_sql = "
    SELECT 
        COUNT(*) AS total_users,
        SUM(CASE WHEN user_status = 1 THEN 1 ELSE 0 END) AS active_users,
        SUM(CASE WHEN user_status = 0 THEN 1 ELSE 0 END) AS inactive_users,
        SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) AS new_today
    FROM tb_user
    WHERE user_type IN (1, 999)
";
$stats_result = $conn->query($stats_sql);
$stats = $stats_result ? $stats_result->fetch_assoc() : ['total_users'=>0,'active_users'=>0,'inactive_users'=>0,'new_today'=>0];

// Helper label สิทธิ์
function role_label($t){
    $t = (int)$t;
    if ($t === 9999) return 'Superadmin';
    if ($t === 999)  return 'Admin';
    return 'Employee';
}

// Helper status view
function status_badge($s){
    $s = (int)$s;
    if ($s === 1) return ['ใช้งานอยู่','status-active'];
    if ($s === 0) return ['ปิดใช้งาน','status-inactive'];
    return ['รอเปิดใช้งาน','status-pending']; // 2
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการผู้ใช้งาน - STM Salary Slip</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="icon" href="../assets/img/logo.png" type="image/x-icon">
    <style>
        :root {
            --primary-red:#c70000; --primary-red-dark:#a50000;
            --sidebar-width:280px; --topbar-height:70px;
            --content-bg:#f8f9fa; --card-shadow:0 4px 20px rgba(0,0,0,0.08);
            --border-radius:12px;
        }
        body { font-family:'Kanit',sans-serif; background:var(--content-bg); margin:0; overflow-x:hidden; }

        /* ===== NAVBAR คงของเดิมที่หน้าใช้ ===== */
        .topbar {
            position: fixed; top: 0; left: 0; right: 0; height: var(--topbar-height);
            background: #fff; border-bottom: 1px solid #e9ecef;
            display: flex; align-items: center; justify-content: space-between;
            padding: 0 2rem; z-index: 1000; box-shadow: var(--card-shadow);
        }
        .logo { display:flex; align-items:center; font-size:1.25rem; font-weight:700; color:var(--primary-red); text-decoration:none; white-space:nowrap; }
        .logo:hover { color: var(--primary-red-dark); }
        .search-box { flex:1; max-width:400px; margin:0 2rem; position:relative; }
        .search-box i { position:absolute; left:15px; top:50%; transform:translateY(-50%); color:#6c757d; z-index:1; }
        .search-box input { width:100%; padding:10px 15px 10px 45px; border:2px solid #e9ecef; border-radius:25px; background:#f8f9fa; font-size:.9rem; transition:all .3s ease; }
        .search-box input:focus { outline:none; border-color:var(--primary-red); background:#fff; box-shadow:0 0 0 .2rem rgba(199,0,0,.1); }

        .main-content { margin-left: var(--sidebar-width); margin-top: var(--topbar-height); padding: 2rem; min-height: calc(100vh - var(--topbar-height)); background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%); }
        .page-header { background: #fff; border-radius: var(--border-radius); padding: 2rem; margin-bottom: 2rem; box-shadow: var(--card-shadow); border-left: 4px solid var(--primary-red); }
        .page-header h2 { color:#2c3e50; font-weight:700; margin-bottom:.5rem; }
        .page-header p { color:#6c757d; margin-bottom:0; font-size:1.1rem; }

        .stats-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:1.5rem; margin-bottom:2rem; }
        .stat-item { background:linear-gradient(135deg,#fff 0%,#f8f9fa 100%); border-radius:12px; padding:1.5rem; text-align:center; border:1px solid rgba(0,0,0,0.05); position:relative; overflow:hidden; }
        .stat-item .h3 { font-weight:700; margin-bottom:.5rem; font-size:2rem; }

        .users-table-card { background:linear-gradient(135deg,#fff 0%,#f8f9fa 100%); border-radius:var(--border-radius); box-shadow:var(--card-shadow); padding:0; margin-bottom:2rem; border:1px solid rgba(0,0,0,0.05); overflow:hidden; }
        .table-header { background:linear-gradient(135deg,var(--primary-red) 0%,#e63946 100%); color:#fff; padding:1.5rem 2rem; }
        .table-header h5 { margin:0; font-weight:600; }
        .table-controls { padding:1.5rem 2rem; background:#f8f9fa; border-bottom:1px solid #e9ecef; }

        /* ===== ตาราง: หัวตรงกับเนื้อหา ===== */
        .users-table { table-layout: fixed; width: 100%; border-collapse: collapse; margin: 0; }
        .users-table th { background:#f8f9fa; color:#495057; font-weight:600; border:none; font-size:.9rem; }
        .users-table th, .users-table td { vertical-align:middle; padding:.9rem 1rem; border-bottom:1px solid #f1f3f4; }
        .users-table tbody tr:hover { background-color:rgba(199,0,0,0.02); }

        /* กำหนดความกว้างด้วย colgroup (เพิ่มคอลัมน์สิทธิ์) */
        .users-table col.col-idx      { width: 5%;  }
        .users-table col.col-avatar   { width: 10%; }
        .users-table col.col-name     { width: 23%; }
        .users-table col.col-role     { width: 12%; }
        .users-table col.col-phone    { width: 15%; }
        .users-table col.col-status   { width: 12%; }
        .users-table col.col-created  { width: 11%; }
        .users-table col.col-actions  { width: 12%; }

        .users-table th.idx, .users-table td.idx,
        .users-table th.avatar, .users-table td.avatar,
        .users-table th.role, .users-table td.role,
        .users-table th.status, .users-table td.status,
        .users-table th.created, .users-table td.created,
        .users-table th.actions, .users-table td.actions { text-align:center; }

        .truncate { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
        .user-avatar-table { width:40px; height:40px; border-radius:50%; object-fit:cover; margin:0 auto; display:block; }

        .status-badge { padding:.5rem 1rem; border-radius:20px; font-size:.8rem; font-weight:500; }
        .status-active { background:rgba(40,167,69,.1); color:#28a745; }
        .status-inactive { background:rgba(220,53,69,.1); color:#dc3545; }
        .status-pending { background:rgba(255,193,7,.15); color:#a07900; }

        .btn-primary { background:linear-gradient(135deg,var(--primary-red) 0%,#e63946 100%); border:none; color:#fff; padding:.75rem 2rem; font-weight:600; border-radius:12px; transition:all .3s cubic-bezier(0.4,0,0.2,1); }
        .btn-primary:hover { transform:translateY(-3px); box-shadow:0 12px 30px rgba(199,0,0,.4); background:linear-gradient(135deg,#e63946 0%,var(--primary-red-dark) 100%); }
        .btn-outline-primary { border:2px solid var(--primary-red); color:var(--primary-red); background:transparent; padding:.5rem 1.5rem; border-radius:8px; font-weight:500; transition:.3s; }
        .btn-outline-primary:hover { background:var(--primary-red); color:#fff; transform:translateY(-2px); box-shadow:0 8px 20px rgba(199,0,0,.3); }
        .btn-sm { padding:.4rem .8rem; font-size:.8rem; }
        .btn-success { background:linear-gradient(135deg,#28a745 0%,#34ce57 100%); border:none; }
        .btn-danger { background:linear-gradient(135deg,#dc3545 0%,#e74c3c 100%); border:none; }
        .btn-warning { background:linear-gradient(135deg,#ffc107 0%,#ffca2c 100%); border:none; color:#212529; }

        @media (max-width:768px){
            .main-content{ margin-left:0; padding:1rem; }
            .search-box{ display:none; }
            .stats-grid{ grid-template-columns:repeat(2,1fr); }
        }
    </style>
</head>
<body>
    <?php 
      include_once('widget/navbar.php'); 
      include_once('widget/sidebar.php'); 
    ?>
    <main class="main-content">
        <div class="page-header d-flex justify-content-between align-items-center">
            <div>
                <h2 class="mb-1"><i class="fas fa-users me-2"></i>จัดการผู้ใช้งาน</h2>
                <p class="text-muted mb-0">จัดการข้อมูลผู้ใช้งานในระบบ เพิ่ม แก้ไข ควบคุมสิทธิ์การเข้าถึง</p>
            </div>
            <div>
                <button type="button" id="btnAddUser" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                    <i class="fas fa-plus me-2"></i>เพิ่มผู้ใช้งาน
                </button>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-item">
                <div class="h3 text-success"><?= number_format((int)$stats['total_users']) ?></div>
                <div class="text-muted">ผู้ใช้งานทั้งหมด (Admin/Employee)</div>
            </div>
            <div class="stat-item">
                <div class="h3" style="color: var(--primary-red);"><?= number_format((int)$stats['active_users']) ?></div>
                <div class="text-muted">ใช้งานอยู่</div>
            </div>
            <div class="stat-item">
                <div class="h3 text-danger"><?= number_format((int)$stats['inactive_users']) ?></div>
                <div class="text-muted">ปิดใช้งาน</div>
            </div>
            <div class="stat-item">
                <div class="h3 text-primary"><?= number_format((int)$stats['new_today']) ?></div>
                <div class="text-muted">เพิ่มวันนี้</div>
            </div>
        </div>

        <!-- Users Table -->
        <div class="users-table-card">
            <div class="table-header">
                <h5><i class="fas fa-table me-2"></i>รายชื่อผู้ใช้งาน</h5>
            </div>
            
            <div class="table-controls">
                <form id="usersFilterForm" method="GET" class="row g-3">
                    <div class="col-md-5">
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                            <input type="text" class="form-control" name="search" placeholder="ค้นหาชื่อ, อีเมล, เบอร์โทรศัพท์..." value="<?= htmlspecialchars($search) ?>">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <select name="role" class="form-select">
                            <option value="-1" <?= $role_filter==-1?'selected':''; ?>>สิทธิ์ทั้งหมด</option>
                            <!-- <option value="9999" <?= $role_filter==9999?'selected':''; ?>>Superadmin</option> -->
                            <option value="999"  <?= $role_filter==999?'selected':''; ?>>Admin</option>
                            <option value="1"    <?= $role_filter==1?'selected':''; ?>>Employee</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select">
                            <option value="-1" <?= $status_filter==-1?'selected':''; ?>>สถานะทั้งหมด</option>
                            <option value="1"  <?= $status_filter==1?'selected':''; ?>>ใช้งานอยู่</option>
                            <option value="0"  <?= $status_filter==0?'selected':''; ?>>ปิดใช้งาน</option>
                            <option value="2"  <?= $status_filter==2?'selected':''; ?>>รอเปิดใช้งาน</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-outline-primary w-100">
                            <i class="fas fa-filter me-1"></i>กรอง
                        </button>
                    </div>
                </form>
            </div>

            <div class="table-responsive">
                <table id="usersTable" class="table users-table">
                    <colgroup>
                        <col class="col-idx">
                        <col class="col-avatar">
                        <col class="col-name">
                        <col class="col-role">
                        <col class="col-phone">
                        <col class="col-status">
                        <col class="col-created">
                        <col class="col-actions">
                    </colgroup>
                    <thead>
                        <tr>
                            <th class="idx">ลำดับ</th>
                            <th class="avatar">รูปภาพ</th>
                            <th class="name">ชื่อ - นามสกุล / อีเมล</th>
                            <th class="role">สิทธิ์</th>
                            <th class="phone">เบอร์โทรศัพท์</th>
                            <th class="status">สถานะ</th>
                            <th class="created">วันที่สร้าง</th>
                            <th class="actions">การจัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($users)): ?>
                        <tr>
                            <td class="idx text-center" colspan="8">
                                <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                <div class="text-muted">ไม่พบข้อมูลผู้ใช้งาน</div>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($users as $index => $user): ?>
                        <?php [$status_text, $status_class] = status_badge($user['user_status']); ?>
                        <tr>
                            <td class="idx"><?= $index + 1 ?></td>
                            <td class="avatar">
                                <?php 
                                    $imgPath = !empty($user['user_profile_image']) 
                                        ? $user['user_profile_image'] 
                                        : 'admin/widget/img/employee.png';
                                ?>
                                <img src="../<?= htmlspecialchars($imgPath) ?>" alt="" class="user-avatar-table">
                            </td>
                            <td class="name">
                                <div class="fw-semibold truncate"><?= htmlspecialchars($user['user_firstname'] . ' ' . $user['user_lastname']) ?></div>
                                <div class="text-muted small truncate"><?= htmlspecialchars($user['user_email']) ?></div>
                            </td>
                            <td class="role">
                                <span class="badge bg-light text-dark"><?= htmlspecialchars(role_label($user['user_type'])) ?></span>
                            </td>
                            <td class="phone truncate">
                                <?= $user['user_phone'] ? htmlspecialchars($user['user_phone']) : '<span class="text-muted">-</span>' ?>
                            </td>
                            <td class="status">
                                <span class="status-badge <?= $status_class ?>">
                                    <?= $status_text ?>
                                </span>
                            </td>
                            <td class="created">
                                <?= htmlspecialchars(date('d/m/Y', strtotime($user['created_at']))) ?>
                                <div class="text-muted small"><?= htmlspecialchars(date('H:i', strtotime($user['created_at']))) ?></div>
                            </td>
                            <td class="actions">
                                <div class="btn-group" role="group">
                                    <?php
                                      $curr_status = (int)$user['user_status'];
                                      $next_status = ($curr_status === 1) ? 0 : 1; // สลับระหว่าง 1 <-> 0
                                      $btn_class   = ($curr_status === 1) ? 'btn-warning' : 'btn-success';
                                      $btn_icon    = ($curr_status === 1) ? 'pause' : 'play';
                                      $btn_title   = ($curr_status === 1) ? 'ปิดใช้งาน' : 'เปิดใช้งาน';
                                      $is_superadmin = ((int)$user['user_type'] === 9999);
                                    ?>
                                    <button type="button" class="btn btn-sm <?= $btn_class ?>" 
                                        onclick="toggleUserStatus(<?= (int)$user['user_id'] ?>, <?= $next_status ?>)"
                                        title="<?= $btn_title ?>" <?= $is_superadmin ? 'disabled' : '' ?>>
                                        <i class="fas fa-<?= $btn_icon ?>"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-danger" 
                                        onclick="deleteUser(<?= (int)$user['user_id'] ?>, '<?= htmlspecialchars($user['user_firstname'] . ' ' . $user['user_lastname']) ?>')"
                                        title="ลบผู้ใช้งาน" <?= $is_superadmin ? 'disabled' : '' ?>>
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- Add User Modal -->
    <div class="modal fade" id="addUserModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-user-plus me-2"></i>เพิ่มผู้ใช้งานใหม่</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="addUserForm">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">ชื่อ <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="firstname" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">นามสกุล <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="lastname" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">อีเมล <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" name="email" required>
                                <div class="form-text">อีเมลจะใช้สำหรับเข้าสู่ระบบ</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">เบอร์โทรศัพท์</label>
                                <input type="tel" class="form-control" name="phone">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">สิทธิ์ผู้ใช้ <span class="text-danger">*</span></label>
                                <select class="form-select" name="user_type" required>
                                    <option value="1">Employee</option>
                                    <option value="999">Admin</option>
                                </select>
                                <div class="form-text">กำหนดสิทธิ์การเข้าถึงของผู้ใช้</div>
                            </div>
                        </div>
                        
                        <div class="alert alert-info mt-3">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>หมายเหตุ:</strong> รหัสผ่านเริ่มต้นจะเป็น <strong>"stmlover"</strong> และสถานะเริ่มต้นจะถูกตั้งเป็น <strong>“รอเปิดใช้งาน”</strong>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="button" class="btn btn-primary" onclick="submitAddUser()">
                        <i class="fas fa-save me-2"></i>บันทึก
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function submitAddUser() {
            const form = document.getElementById('addUserForm');
            const fd = new FormData(form);
            fd.append('action', 'add_user');

            const firstname = (fd.get('firstname') || '').trim();
            const lastname  = (fd.get('lastname')  || '').trim();
            const email     = (fd.get('email')     || '').trim();
            const user_type = parseInt(fd.get('user_type') || '1', 10);

            if (!firstname || !lastname || !email) {
                return Swal.fire({
                    title: 'กรุณากรอกข้อมูลที่จำเป็น',
                    text: 'ชื่อ นามสกุล และอีเมลเป็นข้อมูลที่จำเป็น',
                    icon: 'warning',
                    confirmButtonColor: '#c70000'
                });
            }
            if (![1,999].includes(user_type)) {
                return Swal.fire({
                    title: 'ค่าสิทธิ์ไม่ถูกต้อง',
                    text: 'กรุณาเลือกสิทธิ์ผู้ใช้ใหม่',
                    icon: 'warning',
                    confirmButtonColor: '#c70000'
                });
            }

            Swal.fire({ title:'กำลังบันทึกข้อมูล...', allowOutsideClick:false, showConfirmButton:false, didOpen:()=>Swal.showLoading() });

            fetch('users.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                Swal.close();
                if (data.success) {
                    Swal.fire({
                        title: 'สำเร็จ!',
                        html: `เพิ่มผู้ใช้งานสำเร็จ<br><small class="text-muted">รหัสผ่านเริ่มต้น: <strong>${data.default_password}</strong><br>สถานะ: <strong>รอเปิดใช้งาน</strong></small>`,
                        icon: 'success',
                        confirmButtonColor: '#28a745'
                    }).then(()=> location.reload());
                } else {
                    Swal.fire({ title:'เกิดข้อผิดพลาด', text:data.message, icon:'error', confirmButtonColor:'#c70000' });
                }
            })
            .catch(err => {
                Swal.close();
                Swal.fire({ title:'เกิดข้อผิดพลาด', text:'ไม่สามารถเชื่อมต่อกับเซิร์ฟเวอร์ได้', icon:'error', confirmButtonColor:'#c70000' });
                console.error(err);
            });
        }

        function toggleUserStatus(userId, newStatus) {
            const statusText = newStatus === 1 ? 'เปิดใช้งาน' : (newStatus === 0 ? 'ปิดใช้งาน' : 'ตั้งเป็นรอเปิดใช้งาน');
            Swal.fire({
                title: `ยืนยันการ${statusText}`,
                text: `คุณต้องการ${statusText}ผู้ใช้งานนี้หรือไม่?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: newStatus === 1 ? '#28a745' : (newStatus === 0 ? '#ffc107' : '#0d6efd'),
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'ยืนยัน',
                cancelButtonText: 'ยกเลิก'
            }).then((res)=>{
                if (!res.isConfirmed) return;

                const fd = new FormData();
                fd.append('action','toggle_status');
                fd.append('user_id', userId);
                fd.append('status', newStatus);

                fetch('users.php', { method:'POST', body:fd })
                .then(r=>r.json())
                .then(data=>{
                    if (data.success) {
                        Swal.fire({ title:'สำเร็จ!', text:data.message, icon:'success', confirmButtonColor:'#28a745' })
                        .then(()=> location.reload());
                    } else {
                        Swal.fire({ title:'เกิดข้อผิดพลาด', text:data.message, icon:'error', confirmButtonColor:'#c70000' });
                    }
                })
                .catch(err=>{
                    Swal.fire({ title:'เกิดข้อผิดพลาด', text:'ไม่สามารถเชื่อมต่อกับเซิร์ฟเวอร์ได้', icon:'error', confirmButtonColor:'#c70000' });
                    console.error(err);
                });
            });
        }

        function deleteUser(userId, userName) {
            Swal.fire({
                title: 'ยืนยันการลบ',
                html: `คุณต้องการลบผู้ใช้งาน <strong>${userName}</strong> หรือไม่?<br><small class="text-danger">การดำเนินการนี้ไม่สามารถย้อนกลับได้</small>`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'ลบ',
                cancelButtonText: 'ยกเลิก'
            }).then((res)=>{
                if (!res.isConfirmed) return;

                const fd = new FormData();
                fd.append('action','delete_user');
                fd.append('user_id', userId);

                fetch('users.php', { method:'POST', body:fd })
                .then(r=>r.json())
                .then(data=>{
                    if (data.success) {
                        Swal.fire({ title:'สำเร็จ!', text:data.message, icon:'success', confirmButtonColor:'#28a745' })
                        .then(()=> location.reload());
                    } else {
                        Swal.fire({ title:'เกิดข้อผิดพลาด', text:data.message, icon:'error', confirmButtonColor:'#c70000' });
                    }
                })
                .catch(err=>{
                    Swal.fire({ title:'เกิดข้อผิดพลาด', text:'ไม่สามารถเชื่อมต่อกับเซิร์ฟเวอร์ได้', icon:'error', confirmButtonColor:'#c70000' });
                    console.error(err);
                });
            });
        }

        // Global search (topbar)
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
    </script>

    <?php
    $shouldStartUsersTour = isset($_GET['tour']) && $_GET['tour'] === 'users';
    ?>
    <?php if ($shouldStartUsersTour): ?>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intro.js/minified/introjs.min.css">
        <script src="https://cdn.jsdelivr.net/npm/intro.js/minified/intro.min.js"></script>
        <script src="js/tours/users.tour.js"></script>
        <script>
            document.addEventListener('DOMContentLoaded', () => {
            startUsersTour();
            });
        </script>
    <?php endif; ?>

</body>
</html>
