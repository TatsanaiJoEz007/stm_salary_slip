<?php
// ============================================================
// backup.php  —  สำรองไฟล์ Excel ที่ใช้ import เงินเดือน (เฉพาะแสดง/ค้นหา/ลบ/ดาวน์โหลด)
// พร้อมระบบ LOG กิจกรรม
// ============================================================
session_start();
require_once('../config/connect.php');  // ต้องได้ $conn (mysqli)
require_once('../function/fx_logs.php'); // <-- ใช้บันทึกกิจกรรม

// ---- ตรวจสอบการเข้าสู่ระบบ ----
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header('Location: ../view/login.php');
    exit;
}

// ---- สิทธิ์ผู้ใช้ ----
$current_user_id   = (int)($_SESSION['user_id']  ?? 0);
$current_user_type = (int)($_SESSION['user_type'] ?? 0);
$adminTypes        = [9999, 999];
$canSeeAll         = in_array($current_user_type, $adminTypes, true);

// ---- ค่าคงที่ ----
$STORAGE_ROOT = realpath(__DIR__ . '/../storage/backups');
if ($STORAGE_ROOT === false) {
    $tryPath = __DIR__ . '/../storage/backups';
    if (!is_dir($tryPath)) @mkdir($tryPath, 0775, true);
    $STORAGE_ROOT = realpath($tryPath) ?: $tryPath;
}

// ---- Helpers ----
function resp_json($arr, $code = 200){
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    // กัน output อื่นปนมากับ JSON
    if (function_exists('ob_get_length') && ob_get_length()) { @ob_clean(); }
    echo json_encode($arr, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit; // สำคัญ: ไม่ให้รันต่อไปถึง HTML
}
function safe_str($s){ return trim((string)$s); }
function is_allowed_ext($name){
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    return in_array($ext, ['xlsx','xls','csv']);
}
function gen_server_filename($original){
    $ext = pathinfo($original, PATHINFO_EXTENSION);
    $rand = bin2hex(random_bytes(6));
    return date('Ymd_His') . "_$rand." . ($ext ?: 'bin');
}
function year_month_dir(){ return date('Y') . '/' . date('m'); }
function ensure_dir($root, $ym){
    $dir = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $ym;
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    return realpath($dir) ?: $dir;
}
function build_where($q, $profile, $pay_period, $canSeeAll, $current_user_id){
    $where=[]; $types=''; $values=[];
    if ($q !== '') {
        $where[]="(b.original_name LIKE ? OR b.company_name LIKE ? OR b.unit_name LIKE ? OR b.department LIKE ?)";
        $types.='ssss'; $like="%{$q}%";
        array_push($values,$like,$like,$like,$like);
    }
    if ($profile !== '') { $where[]="b.profile=?"; $types.='s'; $values[]=$profile; }
    if ($pay_period !== '') { $where[]="b.pay_period=?"; $types.='s'; $values[]=$pay_period; }
    if (!$canSeeAll) { $where[]="b.uploaded_by=?"; $types.='i'; $values[]=(int)$current_user_id; }
    $whereSQL = $where ? ('WHERE '.implode(' AND ',$where)) : '';
    return [$whereSQL,$types,$values];
}

/* =====================  LOG helper (ไม่ให้รบกวนผู้ใช้)  ===================== */
function log_backup_activity($action, $details = []) {
    try {
        global $conn, $current_user_id;
        // เก็บข้อมูลแวดล้อมพื้นฐานทุกครั้ง
        $ctx = [
            'request' => [
                'uri'        => $_SERVER['REQUEST_URI']   ?? null,
                'method'     => $_SERVER['REQUEST_METHOD']?? null,
                'ip'         => $_SERVER['REMOTE_ADDR']   ?? null,
                'referer'    => $_SERVER['HTTP_REFERER']  ?? null,
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            ],
        ];
        $payload = [
            'action'      => $action,           // เช่น visit_page, backup_list, backup_upload, backup_download, backup_delete
            'entity_type' => 'backup_excel',
            'entity_id'   => $details['id'] ?? null,
            'details'     => array_merge($details, $ctx),
            'created_by'  => (int)($details['created_by'] ?? $current_user_id),
        ];
        add_activity_log($conn, $payload);
    } catch (Throwable $e) {
        error_log('[backup.php] log error: '.$e->getMessage());
    }
}

// ============================================================
// ================  โหมด AJAX / API  ========================
// ============================================================
if (isset($_GET['ajax'])) {
    // กัน error/warning แทรกใน output (จะกลายเป็น HTML/ข้อความปน JSON)
    @ini_set('display_errors','0');
    @ini_set('display_startup_errors','0');

    $ajax = $_GET['ajax'];

    // ------- UPLOAD (รับไฟล์สำรองจาก import_excel.php) -------
    if ($ajax === 'upload' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        // ปิด error output ปน JSON
        @ini_set('display_errors','0');
        @ini_set('display_startup_errors','0');

        $logBase = [
            'profile'    => safe_str($_POST['profile']      ?? ''),
            'company'    => safe_str($_POST['company_name'] ?? ''),
            'unit'       => safe_str($_POST['unit_name']    ?? ''),
            'department' => safe_str($_POST['department']   ?? ''),
            'pay_period' => safe_str($_POST['pay_period']   ?? ''),
            'pay_date'   => safe_str($_POST['pay_date']     ?? ''),
            'sheet_name' => safe_str($_POST['sheet_name']   ?? ''),
            'row_count'  => (int)($_POST['row_count']       ?? 0),
            'store_to_db'=> (int)($_POST['store_to_db']     ?? 0) === 1,
        ];

        // ตรวจสอบไฟล์
        if (!isset($_FILES['excel_file']) || !is_array($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
            log_backup_activity('backup_upload', $logBase + ['success'=>false,'reason'=>'no_file_or_upload_error']);
            resp_json(['success'=>false,'message'=>'ไม่พบไฟล์ หรืออัปโหลดไม่สำเร็จ'], 400);
        }

        $f = $_FILES['excel_file'];
        $origName = safe_str($f['name']);
        if (!is_allowed_ext($origName)) {
            log_backup_activity('backup_upload', $logBase + ['success'=>false,'reason'=>'invalid_extension','original_name'=>$origName]);
            resp_json(['success'=>false,'message'=>'ชนิดไฟล์ไม่รองรับ (ต้องเป็น .xlsx/.xls/.csv)'], 400);
        }

        // รับ meta จากฟอร์ม
        $profile     = $logBase['profile'];
        $company     = $logBase['company'];
        $unit        = $logBase['unit'];
        $department  = $logBase['department'];
        $pay_period  = $logBase['pay_period']; // YYYY-MM
        $pay_date    = $logBase['pay_date'];   // YYYY-MM-DD
        $sheet_name  = $logBase['sheet_name'];
        $row_count   = $logBase['row_count'];
        $notes       = safe_str($_POST['notes']        ?? '');
        $storeBlob   = $logBase['store_to_db'];

        // เตรียมที่เก็บไฟล์
        $ymdir = year_month_dir();
        $absDir = ensure_dir($STORAGE_ROOT, $ymdir);
        if (!$absDir || !is_dir($absDir) || !is_writable($absDir)) {
            log_backup_activity('backup_upload', $logBase + ['success'=>false,'reason'=>'cannot_create_dir']);
            resp_json(['success'=>false,'message'=>'ไม่สามารถสร้างโฟลเดอร์สำรองไฟล์ได้'], 500);
        }

        // คำนวณ checksum
        $tmpPath  = $f['tmp_name'];
        $checksum = @hash_file('sha256', $tmpPath) ?: '';

        // กันไฟล์ซ้ำ (ใช้ pay_period + checksum เป็นเกณฑ์หลัก)
        if ($pay_period !== '' && $checksum !== '') {
            $sqlDup = "SELECT id FROM tb_backup_payroll WHERE pay_period=? AND checksum_sha256=? LIMIT 1";
            if ($stmt = $conn->prepare($sqlDup)) {
                $stmt->bind_param('ss', $pay_period, $checksum);
                $stmt->execute();
                $rs = $stmt->get_result();
                $dup = $rs && $rs->fetch_assoc();
                $stmt->close();
                if ($dup) {
                    log_backup_activity('backup_upload', $logBase + [
                        'success' => true,
                        'duplicate' => true,
                        'id' => (int)$dup['id'],
                        'original_name' => $origName,
                        'checksum' => $checksum,
                    ]);
                    resp_json(['success'=>true,'duplicate'=>true,'id'=>(int)$dup['id']]);
                }
            }
        }

        // สร้างชื่อไฟล์ปลายทาง + ย้ายไฟล์
        $serverName = gen_server_filename($origName);
        $absPath    = rtrim($absDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $serverName;

        if (!@move_uploaded_file($tmpPath, $absPath)) {
            // fallback: copy
            if (!@copy($tmpPath, $absPath)) {
                log_backup_activity('backup_upload', $logBase + ['success'=>false,'reason'=>'save_to_disk_failed','original_name'=>$origName]);
                resp_json(['success'=>false,'message'=>'บันทึกไฟล์ลงดิสก์ไม่สำเร็จ'], 500);
            }
        }

        // เส้นทางเชิงเว็บ (เก็บแบบ relative จากรากโปรเจกต์)
        // storage/backups/YYYY/MM/filename.ext
        $relPath = 'storage/backups/' . $ymdir . '/' . $serverName;

        // เตรียมข้อมูล insert
        $mime      = $f['type'] ?: 'application/octet-stream';
        $sizeBytes = (int)$f['size'];
        $uploadedBy = $current_user_id;

        $fileBlob = null;
        if ($storeBlob) {
            $fileBlob = @file_get_contents($absPath);
        }

        // ——— INSERT (จัดรูปแบบใหม่ให้อ่านง่าย และลดความสับสน) ———
        if ($storeBlob) {
            $sql = "INSERT INTO tb_backup_payroll(
                        original_name, file_name, storage_path, mime_type, size_bytes,
                        checksum_sha256, profile, company_name, unit_name, department,
                        pay_period, pay_date, sheet_name, row_count, notes,
                        uploaded_by, uploaded_at, file_blob
                    ) VALUES (?,?,?,?,?,
                              ?,?,?,?,?,?,
                              ?,?,?,?,
                              ?,NOW(), ?)";
            $stmt = $conn->prepare($sql);
            if (!$stmt) { @unlink($absPath); resp_json(['success'=>false,'message'=>'DB prepare failed: '.$conn->error], 500); }
            $stmt->bind_param(
                'ssssissssssssssib',
                $origName, $serverName, $relPath, $mime, $sizeBytes,
                $checksum, $profile, $company, $unit, $department,
                $pay_period, $pay_date, $sheet_name, $row_count, $notes,
                $uploadedBy, $fileBlob
            );
        } else {
            $sql = "INSERT INTO tb_backup_payroll(
                        original_name, file_name, storage_path, mime_type, size_bytes,
                        checksum_sha256, profile, company_name, unit_name, department,
                        pay_period, pay_date, sheet_name, row_count, notes,
                        uploaded_by, uploaded_at
                    ) VALUES (?,?,?,?,?,
                              ?,?,?,?,?,?,
                              ?,?,?,?,
                              ?,NOW())";
            $stmt = $conn->prepare($sql);
            if (!$stmt) { @unlink($absPath); resp_json(['success'=>false,'message'=>'DB prepare failed: '.$conn->error], 500); }
            $stmt->bind_param(
                'ssssissssssssssi',
                $origName, $serverName, $relPath, $mime, $sizeBytes,
                $checksum, $profile, $company, $unit, $department,
                $pay_period, $pay_date, $sheet_name, $row_count, $notes,
                $uploadedBy
            );
        }

        $ok = $stmt->execute();
        if (!$ok) {
            @unlink($absPath);
            $err = $stmt->error;
            $stmt->close();
            log_backup_activity('backup_upload', $logBase + [
                'success'=>false,'reason'=>'db_insert_failed','db_error'=>$err,
                'original_name'=>$origName,'stored_as'=>$relPath,'checksum'=>$checksum,'size_bytes'=>$sizeBytes
            ]);
            resp_json(['success'=>false,'message'=>'DB insert failed: '.$err], 500);
        }
        $newId = $stmt->insert_id ?? 0;
        $stmt->close();

        log_backup_activity('backup_upload', $logBase + [
            'success'=>true,'id'=>(int)$newId,
            'original_name'=>$origName,'stored_as'=>$relPath,'checksum'=>$checksum,'size_bytes'=>$sizeBytes
        ]);

        resp_json([
            'success'      => true,
            'id'           => (int)$newId,
            'originalName' => $origName,
            'storedAs'     => $relPath,
            'checksum'     => $checksum,
        ]);
    }

    // ------- LIST (แบ่งหน้า + ค้นหา) -------
    if ($ajax === 'list') {
        $q          = safe_str($_GET['q']           ?? '');
        $profile    = safe_str($_GET['profile']     ?? '');
        $pay_period = safe_str($_GET['pay_period']  ?? '');
        $page       = max(1, (int)($_GET['page']    ?? 1));
        $per_page   = min(100, max(10, (int)($_GET['per_page'] ?? 20)));
        $offset     = ($page - 1) * $per_page;

        [$whereSQL, $types, $values] = build_where($q, $profile, $pay_period, $canSeeAll, $current_user_id);

        // ----- Count -----
        $sqlCnt = "SELECT COUNT(*) AS total FROM tb_backup_payroll b $whereSQL";
        $stmt = $conn->prepare($sqlCnt);
        if (!$stmt) {
            log_backup_activity('backup_list', [
                'success'=>false,'reason'=>'prepare_failed_count',
                'filters'=>compact('q','profile','pay_period'),'page'=>$page,'per_page'=>$per_page
            ]);
            resp_json(['success'=>false,'message'=>'DB prepare failed (count): '.$conn->error], 500);
        }
        if ($types!=='') $stmt->bind_param($types, ...$values);
        if (!$stmt->execute()){
            $err=$stmt->error; $stmt->close();
            log_backup_activity('backup_list', [
                'success'=>false,'reason'=>'execute_failed_count','db_error'=>$err,
                'filters'=>compact('q','profile','pay_period'),'page'=>$page,'per_page'=>$per_page
            ]);
            resp_json(['success'=>false,'message'=>'DB execute failed (count): '.$err],500);
        }
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : ['total'=>0];
        $total = (int)($row['total'] ?? 0);
        $stmt->close();
        $total_pages = $total ? (int)ceil($total / $per_page) : 1;

        // ----- Data (อย่าดึง file_blob) -----
        $sqlData = "SELECT 
            b.id,b.original_name,b.file_name,b.storage_path,b.mime_type,b.size_bytes,
            b.checksum_sha256,b.profile,b.company_name,b.unit_name,b.department,
            b.pay_period,b.pay_date,b.sheet_name,b.row_count,b.notes,
            b.uploaded_by,b.uploaded_at,
            CONCAT_WS(' ',u.user_firstname,u.user_lastname) AS uploader_name
            FROM tb_backup_payroll b
            LEFT JOIN tb_user u ON u.user_id=b.uploaded_by
            $whereSQL
            ORDER BY b.uploaded_at DESC,b.id DESC
            LIMIT $per_page OFFSET $offset";
        $stmt = $conn->prepare($sqlData);
        if (!$stmt) {
            log_backup_activity('backup_list', [
                'success'=>false,'reason'=>'prepare_failed_data',
                'filters'=>compact('q','profile','pay_period'),'page'=>$page,'per_page'=>$per_page,'total'=>$total
            ]);
            resp_json(['success'=>false,'message'=>'DB prepare failed (data): '.$conn->error], 500);
        }
        if ($types!=='') $stmt->bind_param($types, ...$values);
        if (!$stmt->execute()){
            $err=$stmt->error; $stmt->close();
            log_backup_activity('backup_list', [
                'success'=>false,'reason'=>'execute_failed_data','db_error'=>$err,
                'filters'=>compact('q','profile','pay_period'),'page'=>$page,'per_page'=>$per_page,'total'=>$total
            ]);
            resp_json(['success'=>false,'message'=>'DB execute failed (data): '.$err],500);
        }
        $res = $stmt->get_result();
        $rows=[]; if ($res) { while($r=$res->fetch_assoc()){ $rows[]=$r; } }
        $stmt->close();

        log_backup_activity('backup_list', [
            'success'=>true,
            'filters'=>compact('q','profile','pay_period'),
            'page'=>$page,'per_page'=>$per_page,'total'=>$total,'returned'=>count($rows)
        ]);

        resp_json([
            'success'=>true,
            'data'=>$rows,
            'page'=>$page,
            'per_page'=>$per_page,
            'total'=>$total,
            'total_pages'=>$total_pages
        ]);
    }

    // ------- DOWNLOAD -------
    if ($ajax === 'download') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) { 
            log_backup_activity('backup_download', ['success'=>false,'reason'=>'invalid_id','id'=>$id]);
            http_response_code(400); echo 'Invalid id'; exit; 
        }

        $stmt = $conn->prepare("SELECT * FROM tb_backup_payroll WHERE id = ?");
        if (!$stmt) { 
            log_backup_activity('backup_download', ['success'=>false,'reason'=>'prepare_failed','id'=>$id]);
            http_response_code(500); echo 'Prepare failed'; exit; 
        }
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$row) { 
            log_backup_activity('backup_download', ['success'=>false,'reason'=>'not_found','id'=>$id]);
            http_response_code(404); echo 'Not found'; exit; 
        }

        if (!$canSeeAll && (int)$row['uploaded_by'] !== $current_user_id) {
            log_backup_activity('backup_download', ['success'=>false,'reason'=>'forbidden','id'=>$id,'uploaded_by'=>$row['uploaded_by']]);
            http_response_code(403); echo 'Forbidden'; exit;
        }

        $path = realpath(__DIR__ . '/../' . ltrim($row['storage_path'], '/\\'));
        $downloadName = $row['original_name'] ?: $row['file_name'];

        if ($path && is_file($path)) {
            log_backup_activity('backup_download', [
                'success'=>true,'id'=>$id,'by'=>'disk',
                'original_name'=>$row['original_name'],'storage_path'=>$row['storage_path'],
                'size_bytes'=>@filesize($path)
            ]);
            header('Content-Type: ' . ($row['mime_type'] ?: 'application/octet-stream'));
            header('Content-Length: ' . (string)filesize($path));
            header('Content-Disposition: attachment; filename="'.basename($downloadName).'"');
            readfile($path);
            exit;
        }
        if (!empty($row['file_blob'])) {
            log_backup_activity('backup_download', [
                'success'=>true,'id'=>$id,'by'=>'blob',
                'original_name'=>$row['original_name'],'storage_path'=>$row['storage_path'],
                'size_bytes'=>strlen($row['file_blob'])
            ]);
            header('Content-Type: ' . ($row['mime_type'] ?: 'application/octet-stream'));
            header('Content-Length: ' . strlen($row['file_blob']));
            header('Content-Disposition: attachment; filename="'.basename($downloadName).'"');
            echo $row['file_blob'];
            exit;
        }
        log_backup_activity('backup_download', ['success'=>false,'reason'=>'file_gone','id'=>$id,'storage_path'=>$row['storage_path']]);
        http_response_code(410); echo 'File no longer available'; exit;
    }

    // ------- DELETE -------
    if ($ajax === 'delete' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);
        $id   = (int)($data['id'] ?? 0);
        if ($id <= 0) {
            log_backup_activity('backup_delete', ['success'=>false,'reason'=>'invalid_id','id'=>$id]);
            resp_json(['success'=>false,'message'=>'Invalid id'], 400);
        }

        $stmt = $conn->prepare("SELECT * FROM tb_backup_payroll WHERE id = ?");
        if (!$stmt) {
            log_backup_activity('backup_delete', ['success'=>false,'reason'=>'prepare_failed_select','id'=>$id]);
            resp_json(['success'=>false,'message'=>'Prepare failed'], 500);
        }
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$row) {
            log_backup_activity('backup_delete', ['success'=>false,'reason'=>'not_found','id'=>$id]);
            resp_json(['success'=>false,'message'=>'Not found'], 404);
        }
        if (!$canSeeAll && (int)$row['uploaded_by'] !== $current_user_id) {
            log_backup_activity('backup_delete', ['success'=>false,'reason'=>'forbidden','id'=>$id,'uploaded_by'=>$row['uploaded_by']]);
            resp_json(['success'=>false,'message'=>'Forbidden'], 403);
        }

        $abs = realpath(__DIR__ . '/../' . ltrim($row['storage_path'], '/\\'));
        if ($abs && is_file($abs)) @unlink($abs);

        $stmt = $conn->prepare("DELETE FROM tb_backup_payroll WHERE id = ?");
        if (!$stmt) {
            log_backup_activity('backup_delete', ['success'=>false,'reason'=>'prepare_failed_delete','id'=>$id]);
            resp_json(['success'=>false,'message'=>'Prepare failed'], 500);
        }
        $stmt->bind_param('i', $id);
        $ok = $stmt->execute();
        $stmt->close();

        if (!$ok) {
            log_backup_activity('backup_delete', ['success'=>false,'reason'=>'execute_failed_delete','id'=>$id]);
            resp_json(['success'=>false,'message'=>'Delete failed'], 500);
        }

        log_backup_activity('backup_delete', [
            'success'=>true,'id'=>$id,
            'original_name'=>$row['original_name'],
            'storage_path'=>$row['storage_path'],
            'uploaded_by'=>$row['uploaded_by']
        ]);
        resp_json(['success'=>true,'message'=>'ลบข้อมูลสำเร็จ']);
    }

    // ------- กรณี ajax ไม่ตรง route -------
    resp_json(['success'=>false,'message'=>'Not found'], 404);
}
// ============================================================
// ===================   หน้า UI ปกติ   ======================
// ============================================================

// ดึง distinct pay_period สำหรับฟิลเตอร์
$periods = [];
if ($stmt = $conn->prepare("SELECT DISTINCT pay_period FROM tb_backup_payroll WHERE pay_period IS NOT NULL ORDER BY pay_period DESC")) {
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) { while($r = $res->fetch_assoc()){ $periods[] = $r; } }
    $stmt->close();
}

/* ===== LOG: ผู้ใช้เข้าหน้า backup (page view) ===== */
log_backup_activity('visit_page', [
    'page'   => 'backup',
    'filters_default' => true,
]);

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>สำรองไฟล์ Excel (Backup) - STM Salary Slip</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="icon" href="../assets/img/logo.png" type="image/x-icon">

    <style>
        :root {
            --primary-red: #c70000;
            --primary-red-dark: #a50000;
            --sidebar-width: 280px;
            --topbar-height: 70px;
            --content-bg: #f8f9fa;
            --card-shadow: 0 4px 20px rgba(0,0,0,0.08);
            --border-radius: 12px;
        }
        body { font-family: 'Kanit', sans-serif; background: var(--content-bg); margin: 0; overflow-x: hidden; }
        .topbar { position: fixed; top: 0; left: 0; right: 0; height: var(--topbar-height); background: white; border-bottom: 1px solid #e9ecef; display: flex; align-items: center; justify-content: space-between; padding: 0 2rem; z-index: 1000; box-shadow: var(--card-shadow); }
        .logo { display: flex; align-items: center; font-size: 1.25rem; font-weight: 700; color: var(--primary-red); text-decoration: none; white-space: nowrap; }
        .logo:hover { color: var(--primary-red-dark); }
        .search-box { flex: 1; max-width: 400px; margin: 0 2rem; position: relative; }
        .search-box i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #6c757d; z-index: 1; }
        .search-box input { width: 100%; padding: 10px 15px 10px 45px; border: 2px solid #e9ecef; border-radius: 25px; background: #f8f9fa; font-size: 0.9rem; transition: all 0.3s ease; }
        .search-box input:focus { outline: none; border-color: var(--primary-red); background: white; box-shadow: 0 0 0 0.2rem rgba(199, 0, 0, 0.1); }
        .user-menu { display: flex; align-items: center; gap: 1rem; }
        .main-content { margin-left: var(--sidebar-width); margin-top: var(--topbar-height); padding: 2rem; min-height: calc(100vh - var(--topbar-height)); background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%); }
        .page-header { background: white; border-radius: var(--border-radius); padding: 2rem; margin-bottom: 2rem; box-shadow: var(--card-shadow); border-left: 4px solid var(--primary-red); }
        .table thead th { background: linear-gradient(135deg, var(--primary-red) 0%, #e63946 100%); color: white; font-weight: 600; padding: 0.75rem; border: none; text-align:center; }
        .table tbody td { vertical-align: middle; }
        .btn-action { padding: .35rem .6rem; }
    </style>
</head>
<body>
    <?php include_once('widget/navbar.php'); include_once('widget/sidebar.php'); ?>

    <main class="main-content">
        <div class="page-header d-flex justify-content-between align-items-center">
            <div>
                <h2 class="mb-1"><i class="fas fa-database me-2 text-primary"></i>สำรองไฟล์ Excel (Backup)</h2>
                <p class="text-muted mb-0">เก็บสำเนาไฟล์ที่ใช้ในการนำเข้าข้อมูลเงินเดือน เพื่อการตรวจสอบย้อนหลัง</p>
            </div>
            <div>
                <a href="import_excel.php" class="btn btn-outline-secondary">
                    <i class="fas fa-file-excel me-2"></i>ไปที่หน้า Import
                </a>
            </div>
        </div>

        <!-- (ลบแล้ว) ฟอร์มอัปโหลดไฟล์ Excel เพื่อสำรอง -->

        <!-- ฟิลเตอร์ + ตารางรายการ -->
        <div class="card shadow-sm border-0">
            <div class="card-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <input id="filterQ" type="text" class="form-control" placeholder="ค้นหา ชื่อไฟล์ / บริษัท / หน่วยงาน / แผนก">
                    </div>
                    <div class="col-md-3">
                        <select id="filterProfile" class="form-select">
                            <option value="">ทุกโปรไฟล์</option>
                            <option value="lotus">Lotus</option>
                            <option value="hitachi">Hitachi</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select id="filterPeriod" class="form-select">
                            <option value="">ทุกงวด</option>
                            <?php foreach ($periods as $p): ?>
                                <option value="<?php echo htmlspecialchars($p['pay_period']); ?>">
                                    <?php echo htmlspecialchars($p['pay_period']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-grid">
                        <button id="btnSearch" class="btn btn-outline-secondary">
                            <i class="fas fa-search me-1"></i> ค้นหา
                        </button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-striped table-hover mb-0" id="tblBackups">
                        <thead>
                            <tr>
                                <th>เวลาอัปโหลด</th>
                                <th>ไฟล์</th>
                                <th>โปรไฟล์</th>
                                <th>บริษัท</th>
                                <th>หน่วยงาน</th>
                                <th>แผนก</th>
                                <th>งวด</th>
                                <th class="text-end">ขนาด</th>
                                <th>ผู้อัปโหลด</th>
                                <th class="text-center">จัดการ</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-3">
                    <div class="small text-muted" id="pagingInfo">-</div>
                    <nav>
                        <ul class="pagination mb-0" id="pagingNav"></ul>
                    </nav>
                </div>
            </div>
        </div>
    </main>

    <!-- Modal ลบ -->
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0" style="border-radius:12px; overflow:hidden;">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>ยืนยันการลบ</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4 text-center">
                    <i class="fas fa-trash-alt fa-3x text-danger mb-3"></i>
                    <h6>ต้องการลบไฟล์สำรองนี้ใช่หรือไม่?</h6>
                    <p class="text-muted mb-0">การลบจะไม่สามารถกู้คืนได้</p>
                </div>
                <div class="modal-footer border-0 justify-content-center">
                    <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal"><i class="fas fa-times me-2"></i>ยกเลิก</button>
                    <button type="button" id="btnConfirmDelete" class="btn btn-danger px-4"><i class="fas fa-trash"></i>ลบ</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // =====================  JS (แสดง/ค้นหา/ลบ)  ======================
    let paging = { page: 1, per_page: 20, total_pages: 1, total: 0 };
    let deleteCtx = { id: 0 };

    function fmtBytes(x){
        x = parseInt(x||0,10);
        if (x < 1024) return x+' B';
        if (x < 1024*1024) return (x/1024).toFixed(1)+' KB';
        if (x < 1024*1024*1024) return (x/1024/1024).toFixed(1)+' MB';
        return (x/1024/1024/1024).toFixed(1)+' GB';
    }

    async function loadList(page=1){
        const q = document.getElementById('filterQ').value.trim();
        const profile = document.getElementById('filterProfile').value;
        const period  = document.getElementById('filterPeriod').value;

        const params = new URLSearchParams({ ajax: 'list', page, per_page: paging.per_page });
        if (q) params.set('q', q);
        if (profile) params.set('profile', profile);
        if (period) params.set('pay_period', period);

        const res = await fetch('backup.php?' + params.toString());
        if (!res.ok) {
            const rawErr = await res.text();
            throw new Error('HTTP '+res.status+':\n' + rawErr.slice(0,400));
        }
        const raw = await res.text();
        let j;
        try { j = JSON.parse(raw); }
        catch(e){ throw new Error('เซิร์ฟเวอร์ตอบกลับไม่ใช่ JSON:\n' + raw.slice(0,400)); }
        if (!j.success) throw new Error(j.message || 'โหลดรายการไม่สำเร็จ');

        const tb = document.querySelector('#tblBackups tbody');
        tb.innerHTML = '';
        j.data.forEach(r=>{
            const tr = document.createElement('tr');
            const uploadedAt = r.uploaded_at || '-';
            const fname = r.original_name || r.file_name;
            const badge = r.profile ? `<span class="badge bg-dark">${r.profile.toUpperCase()}</span>` : '';
            tr.innerHTML = `
                <td>${uploadedAt}</td>
                <td>
                    <div><strong>${fname}</strong></div>
                    <div class="small text-muted">${(r.checksum_sha256||'').slice(0,12)}…</div>
                </td>
                <td class="text-center">${badge}</td>
                <td>${r.company_name || '-'}</td>
                <td>${r.unit_name || '-'}</td>
                <td>${r.department || '-'}</td>
                <td class="text-center">${r.pay_period || '-'}</td>
                <td class="text-end">${fmtBytes(r.size_bytes)}</td>
                <td>${r.uploader_name || '-'}</td>
                <td class="text-center">
                    <div class="btn-group">
                        <a class="btn btn-success btn-action" href="backup.php?ajax=download&id=${r.id}" title="ดาวน์โหลด">
                            <i class="fas fa-download"></i>
                        </a>
                        <button class="btn btn-danger btn-action js-del" data-id="${r.id}" title="ลบ">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </td>
            `;
            tb.appendChild(tr);
        });

        paging.page = j.page; paging.total_pages = j.total_pages; paging.total = j.total;

        document.getElementById('pagingInfo').textContent =
            `ทั้งหมด ${j.total} ไฟล์ • หน้า ${j.page}/${j.total_pages}`;

        const nav = document.getElementById('pagingNav');
        nav.innerHTML = '';
        const mkItem = (p, text, active=false, disabled=false) => {
            const li = document.createElement('li');
            li.className = 'page-item'+(active?' active':'')+(disabled?' disabled':'');
            const a = document.createElement('a');
            a.className = 'page-link';
            a.href = '#';
            a.textContent = text;
            a.addEventListener('click', e=>{ e.preventDefault(); if (!disabled) loadList(p); });
            li.appendChild(a); nav.appendChild(li);
        };
        mkItem(Math.max(1, j.page-1), '«', false, j.page<=1);
        const s = Math.max(1, j.page-2);
        const e = Math.min(j.total_pages, j.page+2);
        for (let i=s;i<=e;i++) mkItem(i, String(i), i===j.page);
        mkItem(Math.min(j.total_pages, j.page+1), '»', false, j.page>=j.total_pages);
    }

    // search triggers
    document.getElementById('btnSearch').addEventListener('click', ()=> loadList(1));
    document.getElementById('filterQ').addEventListener('keypress', (e)=>{ if (e.key==='Enter') loadList(1); });
    document.getElementById('filterProfile').addEventListener('change', ()=> loadList(1));
    document.getElementById('filterPeriod').addEventListener('change', ()=> loadList(1));

    // delete flow
    document.addEventListener('click', (e)=>{
        const btn = e.target.closest('.js-del');
        if (!btn) return;
        deleteCtx.id = parseInt(btn.dataset.id,10)||0;
        new bootstrap.Modal(document.getElementById('deleteModal')).show();
    });
    document.getElementById('btnConfirmDelete').addEventListener('click', async ()=>{
        try{
            const res = await fetch('backup.php?ajax=delete', {
                method:'POST',
                headers:{'Content-Type':'application/json'},
                body: JSON.stringify(deleteCtx)
            });
            const j = await res.json();
            if (!j.success) throw new Error(j.message || 'ลบไม่สำเร็จ');
            bootstrap.Modal.getInstance(document.getElementById('deleteModal')).hide();
            Swal.fire({ title:'สำเร็จ', text:'ลบไฟล์แล้ว', icon:'success' });
            loadList(paging.page);
        }catch(err){
            Swal.fire({ title:'เกิดข้อผิดพลาด', text: err.message, icon:'error' });
        }
    });

    // init
    document.addEventListener('DOMContentLoaded', ()=> loadList(1));
    </script>

    <?php if (isset($_GET['tour']) && $_GET['tour'] === 'backup'): ?>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intro.js/minified/introjs.min.css">
        <script src="https://cdn.jsdelivr.net/npm/intro.js/minified/intro.min.js"></script>
        <script src="js/tours/backup.tour.js"></script>
    <?php endif; ?>

</body>
</html>
