<?php
// เริ่ม session
session_start();

// Include database connection
require_once('../config/connect.php');

// ตรวจสอบการเข้าสู่ระบบ
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header('Location: ../view/login.php');
    exit;
}

// ดึงข้อมูลผู้ใช้ปัจจุบัน
$user_id = (int)$_SESSION['user_id'];
$current_user = null;

$stmt = $conn->prepare("SELECT * FROM tb_user WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result && $result->num_rows > 0) {
    $current_user = $result->fetch_assoc();
} else {
    // ถ้าไม่พบข้อมูลผู้ใช้ ให้ logout
    session_destroy();
    header('Location: ../view/login.php');
    exit;
}

// ====== Handle AJAX requests ======
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    try {
        $action = $_POST['action'];

        if ($action === 'update_profile') {
            // ---- Update profile info ----
            $firstname = trim($_POST['firstname'] ?? '');
            $lastname  = trim($_POST['lastname'] ?? '');
            $email     = trim($_POST['email'] ?? '');
            $phone     = trim($_POST['phone'] ?? '');

            // Validation
            if ($firstname === '' || $lastname === '' || $email === '') {
                throw new Exception('กรุณากรอกข้อมูลที่จำเป็นให้ครบ');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('รูปแบบอีเมลไม่ถูกต้อง');
            }

            // Check duplicate email (except current user)
            $check = $conn->prepare("SELECT user_id FROM tb_user WHERE user_email = ? AND user_id != ?");
            $check->bind_param("si", $email, $user_id);
            $check->execute();
            $dup = $check->get_result();
            if ($dup && $dup->num_rows > 0) {
                throw new Exception('อีเมลนี้มีผู้ใช้งานแล้ว');
            }

            // Update profile
            $stmt = $conn->prepare("
                UPDATE tb_user 
                SET user_firstname = ?, user_lastname = ?, user_email = ?, user_phone = ?, updated_by = ?, updated_at = NOW()
                WHERE user_id = ?
            ");
            $stmt->bind_param("ssssii", $firstname, $lastname, $email, $phone, $user_id, $user_id);

            if (!$stmt->execute()) {
                throw new Exception('เกิดข้อผิดพลาดในการบันทึกข้อมูล');
            }

            // Update session data
            $_SESSION['user_firstname'] = $firstname;
            $_SESSION['user_lastname'] = $lastname;
            $_SESSION['user_email'] = $email;

            echo json_encode([
                'success' => true,
                'message' => 'อัพเดทข้อมูลส่วนตัวสำเร็จ'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'upload_profile_image') {
            // ---- Upload profile image ----
            if (!isset($_FILES['profile_image']) || $_FILES['profile_image']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception('กรุณาเลือกไฟล์รูปภาพ');
            }

            $file = $_FILES['profile_image'];
            $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
            $max_size = 5 * 1024 * 1024; // 5MB

            // Validate file type
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            if (!in_array($mime_type, $allowed_types)) {
                throw new Exception('รองรับเฉพาะไฟล์รูปภาพ (JPG, PNG, GIF)');
            }

            // Validate file size
            if ($file['size'] > $max_size) {
                throw new Exception('ขนาดไฟล์ต้องไม่เกิน 5MB');
            }

            // Create upload directory if not exists
            $upload_dir = '../uploads/profiles/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }

            // Generate unique filename
            $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $new_filename = 'profile_' . $user_id . '_' . time() . '.' . $file_extension;
            $upload_path = $upload_dir . $new_filename;
            $web_path = 'uploads/profiles/' . $new_filename;

            // Move uploaded file
            if (!move_uploaded_file($file['tmp_name'], $upload_path)) {
                throw new Exception('เกิดข้อผิดพลาดในการอัพโหลดไฟล์');
            }

            // Delete old profile image if exists
            if (!empty($current_user['user_profile_image']) && 
                $current_user['user_profile_image'] !== 'admin/widget/img/employee.png') {
                $old_file = '../' . $current_user['user_profile_image'];
                if (file_exists($old_file)) {
                    unlink($old_file);
                }
            }

            // Update database
            $stmt = $conn->prepare("
                UPDATE tb_user 
                SET user_profile_image = ?, updated_by = ?, updated_at = NOW()
                WHERE user_id = ?
            ");
            $stmt->bind_param("sii", $web_path, $user_id, $user_id);

            if (!$stmt->execute()) {
                // Delete uploaded file if database update fails
                unlink($upload_path);
                throw new Exception('เกิดข้อผิดพลาดในการบันทึกข้อมูล');
            }

            echo json_encode([
                'success' => true,
                'message' => 'อัพโหลดรูปภาพสำเร็จ',
                'image_path' => $web_path
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'change_password') {
            // ---- Change password ----
            $current_password = $_POST['current_password'] ?? '';
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';

            // Validation
            if ($current_password === '' || $new_password === '' || $confirm_password === '') {
                throw new Exception('กรุณากรอกข้อมูลให้ครบทุกช่อง');
            }

            if ($new_password !== $confirm_password) {
                throw new Exception('รหัสผ่านใหม่และยืนยันรหัสผ่านไม่ตรงกัน');
            }

            if (strlen($new_password) < 6) {
                throw new Exception('รหัสผ่านใหม่ต้องมีอย่างน้อย 6 ตัวอักษร');
            }

            // Verify current password
            if (!password_verify($current_password, $current_user['user_pass'])) {
                throw new Exception('รหัสผ่านปัจจุบันไม่ถูกต้อง');
            }

            // Hash new password
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

            // Update password
            $stmt = $conn->prepare("
                UPDATE tb_user 
                SET user_pass = ?, password_changed_at = NOW(), updated_by = ?, updated_at = NOW()
                WHERE user_id = ?
            ");
            $stmt->bind_param("sii", $hashed_password, $user_id, $user_id);

            if (!$stmt->execute()) {
                throw new Exception('เกิดข้อผิดพลาดในการเปลี่ยนรหัสผ่าน');
            }

            echo json_encode([
                'success' => true,
                'message' => 'เปลี่ยนรหัสผ่านสำเร็จ'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        throw new Exception('การดำเนินการไม่ถูกต้อง');
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// Refresh user data after potential updates
$stmt = $conn->prepare("SELECT * FROM tb_user WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$current_user = $result->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>โปรไฟล์ส่วนตัว - STM Salary Slip</title>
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

        /* ===== NAVBAR ===== */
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
        .search-box input {
            width:100%; padding:10px 15px 10px 45px; border:2px solid #e9ecef; border-radius:25px;
            background:#f8f9fa; font-size:.9rem; transition:all .3s ease;
        }
        .search-box input:focus { outline:none; border-color:var(--primary-red); background:#fff; box-shadow:0 0 0 .2rem rgba(199,0,0,.1); }
        .user-menu { display:flex; align-items:center; gap:1rem; }
        .notification-btn { background:none; border:none; color:#6c757d; font-size:1.1rem; padding:8px; border-radius:50%; position:relative; transition:.3s; width:40px; height:40px; display:flex; align-items:center; justify-content:center; }
        .notification-btn:hover { background:#f8f9fa; color:var(--primary-red); }
        .notification-badge { position:absolute; top:2px; right:2px; background:#dc3545; color:#fff; font-size:.7rem; font-weight:600; padding:2px 6px; border-radius:10px; min-width:18px; text-align:center; line-height:1.2; }
        .user-profile { display:flex; align-items:center; padding:6px 12px; border-radius:30px; cursor:pointer; transition:.3s; background:#f8f9fa; border:1px solid #e9ecef; }
        .user-profile:hover { background:#e9ecef; border-color:#dee2e6; }
        .user-avatar { width:35px; height:35px; border-radius:50%; background:linear-gradient(135deg,var(--primary-red),var(--primary-red-dark)); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:600; font-size:.9rem; margin-right:10px; }
        .user-info { display:flex; flex-direction:column; }
        .user-info .user-name { font-weight:600; font-size:.9rem; line-height:1.2; color:#343a40; }
        .user-info .user-role { font-size:.75rem; color:#6c757d; line-height:1.2; }

        /* ===== Layout ===== */
        .main-content { margin-left: var(--sidebar-width); margin-top: var(--topbar-height); padding: 2rem; min-height: calc(100vh - var(--topbar-height)); background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%); }
        .page-header { background: #fff; border-radius: var(--border-radius); padding: 2rem; margin-bottom: 2rem; box-shadow: var(--card-shadow); border-left: 4px solid var(--primary-red); }
        .page-header h2 { color:#2c3e50; font-weight:700; margin-bottom:.5rem; }
        .page-header p { color:#6c757d; margin-bottom:0; font-size:1.1rem; }

        .profile-card { background:linear-gradient(135deg,#fff 0%,#f8f9fa 100%); border-radius:var(--border-radius); box-shadow:var(--card-shadow); margin-bottom:2rem; border:1px solid rgba(0,0,0,0.05); overflow:hidden; }
        .profile-header { background:linear-gradient(135deg,var(--primary-red) 0%,#e63946 100%); color:#fff; padding:2rem; text-align:center; }
        .profile-avatar-wrapper { position:relative; display:inline-block; }
        .profile-avatar { width:120px; height:120px; border-radius:50%; border:4px solid #fff; object-fit:cover; margin-bottom:1rem; }
        .profile-avatar-overlay { position:absolute; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.5); border-radius:50%; display:flex; align-items:center; justify-content:center; opacity:0; transition:.3s; cursor:pointer; margin-bottom:1rem; }
        .profile-avatar-wrapper:hover .profile-avatar-overlay { opacity:1; }
        .profile-avatar-overlay i { font-size:2rem; color:#fff; }

        .profile-body { padding:2rem; }
        .form-section { margin-bottom:2rem; }
        .form-section h5 { color:#2c3e50; font-weight:600; margin-bottom:1.5rem; padding-bottom:.5rem; border-bottom:2px solid #e9ecef; }

        .btn-primary { background:linear-gradient(135deg,var(--primary-red) 0%,#e63946 100%); border:none; color:#fff; padding:.75rem 2rem; font-weight:600; border-radius:12px; transition:all .3s cubic-bezier(0.4,0,0.2,1); }
        .btn-primary:hover { transform:translateY(-3px); box-shadow:0 12px 30px rgba(199,0,0,.4); background:linear-gradient(135deg,#e63946 0%,var(--primary-red-dark) 100%); }
        .btn-outline-primary { border:2px solid var(--primary-red); color:var(--primary-red); background:transparent; padding:.5rem 1.5rem; border-radius:8px; font-weight:500; transition:.3s; }
        .btn-outline-primary:hover { background:var(--primary-red); color:#fff; transform:translateY(-2px); box-shadow:0 8px 20px rgba(199,0,0,.3); }

        .form-control:focus { border-color:var(--primary-red); box-shadow:0 0 0 .2rem rgba(199,0,0,.1); }

        #imagePreview { width:120px; height:120px; border-radius:50%; object-fit:cover; border:4px solid #fff; }

        @media (max-width:768px){
            .main-content{ margin-left:0; padding:1rem; }
            .topbar .search-box{ display:none; }
            .user-info{ display:none; }
            .topbar{ padding:0 1rem; }
            .profile-header { padding:1.5rem; }
            .profile-avatar { width:100px; height:100px; }
            #imagePreview { width:100px; height:100px; }
        }
    </style>
</head>
<body>
    <?php 
      include_once('widget/navbar.php'); 
      include_once('widget/sidebar.php'); 
    ?>
    <main class="main-content">
        <div class="page-header">
            <h2 class="mb-1"><i class="fas fa-user-circle me-2"></i>โปรไฟล์ส่วนตัว</h2>
            <p class="text-muted mb-0">จัดการข้อมูลส่วนตัว แก้ไขรูปภาพ และเปลี่ยนรหัสผ่าน</p>
        </div>

        <div class="row">
            <div class="col-lg-4">
                <!-- Profile Image Card -->
                <div class="profile-card">
                    <div class="profile-header">
                        <div class="profile-avatar-wrapper">
                            <?php 
                                $imgPath = !empty($current_user['user_profile_image']) 
                                    ? '../' . $current_user['user_profile_image'] 
                                    : '../admin/widget/img/employee.png';
                            ?>
                            <img src="<?= htmlspecialchars($imgPath) ?>" alt="Profile" class="profile-avatar" id="imagePreview">
                            <div class="profile-avatar-overlay" onclick="document.getElementById('profileImageInput').click()">
                                <i class="fas fa-camera"></i>
                            </div>
                            <input type="file" id="profileImageInput" accept="image/*" style="display:none;">
                        </div>
                        <h4 class="mb-1"><?= htmlspecialchars($current_user['user_firstname'] . ' ' . $current_user['user_lastname']) ?></h4>
                        <p class="mb-0 opacity-75">
                            <?= (int)$current_user['user_type'] === 999 ? 'ผู้ดูแลระบบ' : 'พนักงาน' ?>
                        </p>
                    </div>
                    <div class="profile-body">
                        <div class="d-grid gap-2">
                            <small class="text-muted">
                                <i class="fas fa-envelope me-1"></i>
                                <?= htmlspecialchars($current_user['user_email']) ?>
                            </small>
                            <?php if (!empty($current_user['user_phone'])): ?>
                            <small class="text-muted">
                                <i class="fas fa-phone me-1"></i>
                                <?= htmlspecialchars($current_user['user_phone']) ?>
                            </small>
                            <?php endif; ?>
                            <small class="text-muted">
                                <i class="fas fa-calendar me-1"></i>
                                สมาชิกตั้งแต่ <?= htmlspecialchars(date('d/m/Y', strtotime($current_user['created_at']))) ?>
                            </small>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <!-- Profile Information -->
                <div class="profile-card">
                    <div class="profile-body">
                        <div class="form-section">
                            <h5><i class="fas fa-user me-2"></i>ข้อมูลส่วนตัว</h5>
                            <form id="profileForm">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">ชื่อ <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="firstname" 
                                               value="<?= htmlspecialchars($current_user['user_firstname']) ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">นามสกุล <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="lastname" 
                                               value="<?= htmlspecialchars($current_user['user_lastname']) ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">อีเมล <span class="text-danger">*</span></label>
                                        <input type="email" class="form-control" name="email" 
                                               value="<?= htmlspecialchars($current_user['user_email']) ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">เบอร์โทรศัพท์</label>
                                        <input type="tel" class="form-control" name="phone" 
                                               value="<?= htmlspecialchars($current_user['user_phone'] ?? '') ?>">
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <button type="button" class="btn btn-primary" onclick="updateProfile()">
                                        <i class="fas fa-save me-2"></i>บันทึกข้อมูล
                                    </button>
                                </div>
                            </form>
                        </div>

                        <div class="form-section">
                            <h5><i class="fas fa-key me-2"></i>เปลี่ยนรหัสผ่าน</h5>
                            <form id="passwordForm">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label">รหัสผ่านปัจจุบัน <span class="text-danger">*</span></label>
                                        <input type="password" class="form-control" name="current_password" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">รหัสผ่านใหม่ <span class="text-danger">*</span></label>
                                        <input type="password" class="form-control" name="new_password" 
                                               minlength="6" required>
                                        <div class="form-text">รหัสผ่านต้องมีอย่างน้อย 6 ตัวอักษร</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">ยืนยันรหัสผ่านใหม่ <span class="text-danger">*</span></label>
                                        <input type="password" class="form-control" name="confirm_password" 
                                               minlength="6" required>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <button type="button" class="btn btn-outline-primary" onclick="changePassword()">
                                        <i class="fas fa-lock me-2"></i>เปลี่ยนรหัสผ่าน
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Handle profile image upload
        document.getElementById('profileImageInput').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (!file) return;

            // Preview image
            const reader = new FileReader();
            reader.onload = function(e) {
                document.getElementById('imagePreview').src = e.target.result;
            };
            reader.readAsDataURL(file);

            // Upload image
            const fd = new FormData();
            fd.append('action', 'upload_profile_image');
            fd.append('profile_image', file);

            Swal.fire({ title:'กำลังอัพโหลดรูปภาพ...', allowOutsideClick:false, showConfirmButton:false, didOpen:()=>Swal.showLoading() });

            fetch('profile.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                Swal.close();
                if (data.success) {
                    Swal.fire({
                        title: 'สำเร็จ!',
                        text: data.message,
                        icon: 'success',
                        confirmButtonColor: '#28a745'
                    });
                } else {
                    Swal.fire({ title:'เกิดข้อผิดพลาด', text:data.message, icon:'error', confirmButtonColor:'#c70000' });
                }
            })
            .catch(err => {
                Swal.close();
                Swal.fire({ title:'เกิดข้อผิดพลาด', text:'ไม่สามารถเชื่อมต่อกับเซิร์ฟเวอร์ได้', icon:'error', confirmButtonColor:'#c70000' });
                console.error(err);
            });
        });

        function updateProfile() {
            const form = document.getElementById('profileForm');
            const fd = new FormData(form);
            fd.append('action', 'update_profile');

            const firstname = (fd.get('firstname') || '').trim();
            const lastname  = (fd.get('lastname')  || '').trim();
            const email     = (fd.get('email')     || '').trim();

            if (!firstname || !lastname || !email) {
                return Swal.fire({
                    title: 'กรุณากรอกข้อมูลที่จำเป็น',
                    text: 'ชื่อ นามสกุล และอีเมลเป็นข้อมูลที่จำเป็น',
                    icon: 'warning',
                    confirmButtonColor: '#c70000'
                });
            }

            Swal.fire({ title:'กำลังบันทึกข้อมูล...', allowOutsideClick:false, showConfirmButton:false, didOpen:()=>Swal.showLoading() });

            fetch('profile.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                Swal.close();
                if (data.success) {
                    Swal.fire({
                        title: 'สำเร็จ!',
                        text: data.message,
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

        function changePassword() {
            const form = document.getElementById('passwordForm');
            const fd = new FormData(form);
            fd.append('action', 'change_password');

            const currentPassword = (fd.get('current_password') || '').trim();
            const newPassword = (fd.get('new_password') || '').trim();
            const confirmPassword = (fd.get('confirm_password') || '').trim();

            if (!currentPassword || !newPassword || !confirmPassword) {
                return Swal.fire({
                    title: 'กรุณากรอกข้อมูลให้ครบ',
                    text: 'กรุณากรอกข้อมูลให้ครบทุกช่อง',
                    icon: 'warning',
                    confirmButtonColor: '#c70000'
                });
            }

            if (newPassword !== confirmPassword) {
                return Swal.fire({
                    title: 'รหัสผ่านไม่ตรงกัน',
                    text: 'รหัสผ่านใหม่และยืนยันรหัสผ่านไม่ตรงกัน',
                    icon: 'warning',
                    confirmButtonColor: '#c70000'
                });
            }

            if (newPassword.length < 6) {
                return Swal.fire({
                    title: 'รหัสผ่านสั้นเกินไป',
                    text: 'รหัสผ่านใหม่ต้องมีอย่างน้อย 6 ตัวอักษร',
                    icon: 'warning',
                    confirmButtonColor: '#c70000'
                });
            }

            Swal.fire({ title:'กำลังเปลี่ยนรหัสผ่าน...', allowOutsideClick:false, showConfirmButton:false, didOpen:()=>Swal.showLoading() });

            fetch('profile.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                Swal.close();
                if (data.success) {
                    Swal.fire({
                        title: 'สำเร็จ!',
                        text: data.message,
                        icon: 'success',
                        confirmButtonColor: '#28a745'
                    }).then(() => {
                        // Clear password form
                        form.reset();
                    });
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
</body>
</html>