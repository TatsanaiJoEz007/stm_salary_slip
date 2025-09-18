<?php
// ============================================================
// backup.php  —  สำรองไฟล์ Excel ที่ใช้ import เงินเดือน (เฉพาะแสดง/ค้นหา/ลบ/ดาวน์โหลด)
// ============================================================
session_start();
require_once('../config/connect.php');  // ต้องได้ $conn (mysqli)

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

// ============================================================
// ================  โหมด AJAX / API  ========================
// ============================================================
if (isset($_GET['ajax'])) {
    // กัน error/warning แทรกใน output (จะกลายเป็น HTML/ข้อความปน JSON)
    @ini_set('display_errors','0');
    @ini_set('display_startup_errors','0');

    $ajax = $_GET['ajax'];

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
        if (!$stmt) resp_json(['success'=>false,'message'=>'DB prepare failed (count): '.$conn->error], 500);
        if ($types!=='') $stmt->bind_param($types, ...$values);
        if (!$stmt->execute()){ $err=$stmt->error; $stmt->close(); resp_json(['success'=>false,'message'=>'DB execute failed (count): '.$err],500); }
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
        if (!$stmt) resp_json(['success'=>false,'message'=>'DB prepare failed (data): '.$conn->error], 500);
        if ($types!=='') $stmt->bind_param($types, ...$values);
        if (!$stmt->execute()){ $err=$stmt->error; $stmt->close(); resp_json(['success'=>false,'message'=>'DB execute failed (data): '.$err],500); }
        $res = $stmt->get_result();
        $rows=[]; if ($res) { while($r=$res->fetch_assoc()){ $rows[]=$r; } }
        $stmt->close();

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
        if ($id <= 0) { http_response_code(400); echo 'Invalid id'; exit; }

        $stmt = $conn->prepare("SELECT * FROM tb_backup_payroll WHERE id = ?");
        if (!$stmt) { http_response_code(500); echo 'Prepare failed'; exit; }
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$row) { http_response_code(404); echo 'Not found'; exit; }

        if (!$canSeeAll && (int)$row['uploaded_by'] !== $current_user_id) {
            http_response_code(403); echo 'Forbidden'; exit;
        }

        $path = realpath(__DIR__ . '/../' . ltrim($row['storage_path'], '/\\'));
        $downloadName = $row['original_name'] ?: $row['file_name'];

        if ($path && is_file($path)) {
            header('Content-Type: ' . ($row['mime_type'] ?: 'application/octet-stream'));
            header('Content-Length: ' . (string)filesize($path));
            header('Content-Disposition: attachment; filename="'.basename($downloadName).'"');
            readfile($path);
            exit;
        }
        if (!empty($row['file_blob'])) {
            header('Content-Type: ' . ($row['mime_type'] ?: 'application/octet-stream'));
            header('Content-Length: ' . strlen($row['file_blob']));
            header('Content-Disposition: attachment; filename="'.basename($downloadName).'"');
            echo $row['file_blob'];
            exit;
        }
        http_response_code(410); echo 'File no longer available'; exit;
    }

    // ------- DELETE -------
    if ($ajax === 'delete' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);
        $id   = (int)($data['id'] ?? 0);
        if ($id <= 0) resp_json(['success'=>false,'message'=>'Invalid id'], 400);

        $stmt = $conn->prepare("SELECT * FROM tb_backup_payroll WHERE id = ?");
        if (!$stmt) resp_json(['success'=>false,'message'=>'Prepare failed'], 500);
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$row) resp_json(['success'=>false,'message'=>'Not found'], 404);
        if (!$canSeeAll && (int)$row['uploaded_by'] !== $current_user_id) {
            resp_json(['success'=>false,'message'=>'Forbidden'], 403);
        }

        $abs = realpath(__DIR__ . '/../' . ltrim($row['storage_path'], '/\\'));
        if ($abs && is_file($abs)) @unlink($abs);

        $stmt = $conn->prepare("DELETE FROM tb_backup_payroll WHERE id = ?");
        if (!$stmt) resp_json(['success'=>false,'message'=>'Prepare failed'], 500);
        $stmt->bind_param('i', $id);
        $ok = $stmt->execute();
        $stmt->close();

        if (!$ok) resp_json(['success'=>false,'message'=>'Delete failed'], 500);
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
</body>
</html>
