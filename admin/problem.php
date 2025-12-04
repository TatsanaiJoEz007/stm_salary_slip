<?php
// ============================================================
// admin/problem.php — จัดการ "ปัญหาการใช้งาน" จาก tb_problems
// คุณสมบัติ: แสดง/ค้นหา/กรอง/แบ่งหน้า, ดูรายละเอียด, ติ๊ก checklist (done/open), ลบ (เฉพาะ 9999)
// โครงสร้าง/สไตล์ใกล้เคียง admin/backup.php
// ============================================================

session_start();
require_once('../config/connect.php');
require_once('../function/fx_logs.php'); // add_activity_log()

/* ===== Auth: อนุญาตเฉพาะ Superadmin (9999) เข้าหน้านี้ ===== */
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header('Location: ../view/login.php'); exit;
}
$current_user_id   = (int)($_SESSION['user_id']  ?? 0);
$current_user_type = (int)($_SESSION['user_type'] ?? 0);
if ($current_user_type !== 9999) {
    // ไม่อนุญาต
    header('Location: dashboard'); exit;
}

/* ===== Helpers ===== */
function resp_json($arr, $code = 200){
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    if (function_exists('ob_get_length') && ob_get_length()) { @ob_clean(); }
    echo json_encode($arr, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}
function safe_str($s){ return trim((string)$s); }

/* ===== LOG (ไม่รบกวนผู้ใช้) ===== */
function log_problem_activity($action, $details = []) {
    try {
        global $conn, $current_user_id;
        $ctx = [
            'request' => [
                'uri'        => $_SERVER['REQUEST_URI']   ?? null,
                'method'     => $_SERVER['REQUEST_METHOD']?? null,
                'ip'         => $_SERVER['REMOTE_ADDR']   ?? null,
                'referer'    => $_SERVER['HTTP_REFERER']  ?? null,
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            ],
        ];
        add_activity_log($conn, [
            'action'      => $action,              // visit_page, problem_list, problem_toggle, problem_delete
            'entity_type' => 'problems',
            'entity_id'   => $details['id'] ?? null,
            'details'     => array_merge($details, $ctx),
            'created_by'  => (int)($details['created_by'] ?? $current_user_id),
        ]);
    } catch (Throwable $e) {
        error_log('[problem.php] log error: '.$e->getMessage());
    }
}

/* ========================= AJAX ========================= */
if (isset($_GET['ajax'])) {
    @ini_set('display_errors','0');
    @ini_set('display_startup_errors','0');

    $ajax = $_GET['ajax'];

    // ------- LIST -------
    if ($ajax === 'list') {
        $q        = safe_str($_GET['q']         ?? '');
        $status   = safe_str($_GET['status']    ?? ''); // open/in_progress/done/''(all)
        $src      = safe_str($_GET['src']       ?? ''); // lotus/hitachi/minebea/...
        $date_from= safe_str($_GET['date_from'] ?? ''); // YYYY-MM-DD
        $date_to  = safe_str($_GET['date_to']   ?? ''); // YYYY-MM-DD
        $page     = max(1, (int)($_GET['page']  ?? 1));
        $per_page = min(100, max(10, (int)($_GET['per_page'] ?? 20)));
        $offset   = ($page - 1) * $per_page;

        $where=[]; $types=''; $vals=[];
        if ($q !== '') {
            $where[]="(p.title LIKE ? OR p.description LIKE ? OR p.employee_code LIKE ? OR p.contact LIKE ?)";
            $types.='ssss'; $like="%{$q}%"; array_push($vals,$like,$like,$like,$like);
        }
        if ($status !== '') { $where[]="p.status=?"; $types.='s'; $vals[]=$status; }
        if ($src !== '')    { $where[]="p.src=?";    $types.='s'; $vals[]=$src; }
        if ($date_from !== '') { $where[]="DATE(p.created_at) >= ?"; $types.='s'; $vals[]=$date_from; }
        if ($date_to   !== '') { $where[]="DATE(p.created_at) <= ?"; $types.='s'; $vals[]=$date_to; }

        $whereSQL = $where ? ('WHERE '.implode(' AND ',$where)) : '';

        // count
        $sqlCnt = "SELECT COUNT(*) AS total FROM tb_problems p $whereSQL";
        $stmt = $conn->prepare($sqlCnt);
        if (!$stmt) resp_json(['success'=>false,'message'=>'DB prepare failed (count): '.$conn->error], 500);
        if ($types!=='') $stmt->bind_param($types, ...$vals);
        if (!$stmt->execute()){ $err=$stmt->error; $stmt->close(); resp_json(['success'=>false,'message'=>'DB execute failed (count): '.$err], 500); }
        $res = $stmt->get_result(); $total = (int)(($res && $res->fetch_assoc())['total'] ?? 0);
        $stmt->close();
        $total_pages = $total ? (int)ceil($total/$per_page) : 1;

        // data
        $sql = "SELECT 
                    p.problem_id, p.created_at, p.status,
                    p.employee_code, p.contact, p.src, p.page_url,
                    p.title, p.description,
                    p.handled_by, p.handled_at,
                    CONCAT_WS(' ', u.user_firstname, u.user_lastname) AS handler_name
                FROM tb_problems p
                LEFT JOIN tb_user u ON u.user_id = p.handled_by
                $whereSQL
                ORDER BY p.created_at DESC, p.problem_id DESC
                LIMIT $per_page OFFSET $offset";
        $stmt = $conn->prepare($sql);
        if (!$stmt) resp_json(['success'=>false,'message'=>'DB prepare failed (data): '.$conn->error], 500);
        if ($types!=='') $stmt->bind_param($types, ...$vals);
        if (!$stmt->execute()){ $err=$stmt->error; $stmt->close(); resp_json(['success'=>false,'message'=>'DB execute failed (data): '.$err], 500); }
        $res = $stmt->get_result();
        $rows=[]; if ($res){ while($r=$res->fetch_assoc()){ $rows[]=$r; } }
        $stmt->close();

        log_problem_activity('problem_list', [
            'success'=>true, 'filters'=>compact('q','status','src','date_from','date_to'),
            'page'=>$page, 'per_page'=>$per_page, 'total'=>$total, 'returned'=>count($rows)
        ]);

        resp_json([
            'success'=>true,
            'data'=>$rows,
            'page'=>$page, 'per_page'=>$per_page, 'total'=>$total, 'total_pages'=>$total_pages
        ]);
    }

    // ------- TOGGLE STATUS by checklist -------
    if ($ajax === 'toggle' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);
        $id   = (int)($data['id'] ?? 0);
        $done = (bool)($data['done'] ?? false);

        if ($id <= 0) resp_json(['success'=>false, 'message'=>'Invalid id'], 400);

        $stmt = $conn->prepare("SELECT * FROM tb_problems WHERE problem_id=?");
        if (!$stmt) resp_json(['success'=>false,'message'=>'Prepare failed (select)'], 500);
        $stmt->bind_param('i', $id); $stmt->execute();
        $res = $stmt->get_result(); $row = $res ? $res->fetch_assoc() : null; $stmt->close();
        if (!$row) resp_json(['success'=>false,'message'=>'Not found'], 404);

        if ($done) {
            $sql = "UPDATE tb_problems SET status='done', handled_by=?, handled_at=NOW() WHERE problem_id=?";
            $stmt = $conn->prepare($sql);
            if (!$stmt) resp_json(['success'=>false,'message'=>'Prepare failed (update done)'], 500);
            $stmt->bind_param('ii', $current_user_id, $id);
        } else {
            $sql = "UPDATE tb_problems SET status='open', handled_by=NULL, handled_at=NULL WHERE problem_id=?";
            $stmt = $conn->prepare($sql);
            if (!$stmt) resp_json(['success'=>false,'message'=>'Prepare failed (update open)'], 500);
            $stmt->bind_param('i', $id);
        }
        $ok = $stmt->execute(); $stmt->close();
        if (!$ok) resp_json(['success'=>false,'message'=>'DB update failed'], 500);

        log_problem_activity('problem_toggle', ['success'=>true, 'id'=>$id, 'to'=>($done?'done':'open')]);
        resp_json(['success'=>true, 'status'=>($done?'done':'open')]);
    }

    // ------- DELETE (เฉพาะ 9999 ซึ่งผ่านหน้าแล้ว) -------
    if ($ajax === 'delete' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);
        $id   = (int)($data['id'] ?? 0);
        if ($id <= 0) resp_json(['success'=>false,'message'=>'Invalid id'], 400);

        $stmt = $conn->prepare("DELETE FROM tb_problems WHERE problem_id=?");
        if (!$stmt) resp_json(['success'=>false,'message'=>'Prepare failed'], 500);
        $stmt->bind_param('i', $id);
        $ok = $stmt->execute(); $stmt->close();
        if (!$ok) resp_json(['success'=>false,'message'=>'Delete failed'], 500);

        log_problem_activity('problem_delete', ['success'=>true, 'id'=>$id]);
        resp_json(['success'=>true]);
    }

    resp_json(['success'=>false,'message'=>'Not found'], 404);
}

/* ====== หน้า UI ปกติ ====== */
log_problem_activity('visit_page', ['page'=>'problem']);
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>รายการปัญหาการใช้งาน - STM Salary Slip</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<link rel="icon" href="../assets/img/logo.png" type="image/x-icon">
<style>
    :root{
        --primary-red: #c70000;
        --sidebar-width: 280px;   /* ให้ตรงกับ sidebar ของคุณ */
        --topbar-height: 70px;
        --content-bg: #f8f9fa;
        --card-shadow: 0 4px 20px rgba(0,0,0,0.08);
        --border-radius: 12px;
    }
    body { font-family: 'Kanit', sans-serif; background: var(--content-bg); margin: 0; overflow-x: hidden; }
    .main-content{
        margin-left: var(--sidebar-width);           /* แก้ปัญหา sidebar ลอย */
        margin-top: var(--topbar-height);
        padding: 2rem;
        min-height: calc(100vh - var(--topbar-height));
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    }
    .page-header { background: white; border-radius: var(--border-radius); padding: 2rem; margin-bottom: 2rem; box-shadow: var(--card-shadow); border-left: 4px solid var(--primary-red); }
    .table thead th { background: linear-gradient(135deg, var(--primary-red) 0%, #e63946 100%); color: white; font-weight: 600; padding: .75rem; border: none; text-align:center; }
    .table tbody td { vertical-align: middle; }
    .badge-status { font-weight:600; }
    .text-clip { max-width: 420px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
</style>
</head>
<body>

<?php include_once('widget/navbar.php'); include_once('widget/sidebar.php'); ?>

<main class="main-content">
    <div class="page-header d-flex justify-content-between align-items-center">
        <div>
            <h2 class="mb-1"><i class="fa-solid fa-bug me-2 text-danger"></i>รายการปัญหาการใช้งาน</h2>
            <p class="text-muted mb-0">ติ๊กเช็คบ็อกซ์เพื่อปิดงาน (Done) หรือยกเลิกเพื่องานเปิดใหม่ (Open)</p>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body">
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <input id="filterQ" type="text" class="form-control" placeholder="ค้นหา หัวข้อ/รายละเอียด/รหัสพนักงาน/ติดต่อ">
                </div>
                <div class="col-md-3">
                    <select id="filterStatus" class="form-select">
                        <option value="">ทุกสถานะ</option>
                        <option value="open">เปิด (Open)</option>
                        <option value="in_progress">กำลังดำเนินการ</option>
                        <option value="done">ปิดงานแล้ว (Done)</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <select id="filterSrc" class="form-select">
                        <option value="">ทุกแหล่ง (SRC)</option>
                        <option value="lotus">LOTUS</option>
                        <option value="hitachi">HITACHI</option>
                        <option value="minebea">MID</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <div class="input-group">
                        <input id="filterFrom" type="date" class="form-control">
                        <span class="input-group-text">ถึง</span>
                        <input id="filterTo" type="date" class="form-control">
                    </div>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-2 d-grid">
                    <button id="btnSearch" class="btn btn-outline-secondary">
                        <i class="fas fa-search me-1"></i> ค้นหา
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-striped table-hover mb-0" id="tblProblems">
                    <thead>
                        <tr>
                            <th class="text-center" style="width:48px;">Done</th>
                            <th>วันที่แจ้ง</th>
                            <th>หัวข้อ</th>
                            <th>รายละเอียด</th>
                            <th>รหัสพนักงาน</th>
                            <th>SRC</th>
                            <th>ติดต่อ</th>
                            <th>สถานะ</th>
                            <th>ผู้ปิดงาน</th>
                            <th class="text-center">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>

            <div class="d-flex justify-content-between align-items-center mt-3">
                <div class="small text-muted" id="pagingInfo">-</div>
                <nav><ul class="pagination mb-0" id="pagingNav"></ul></nav>
            </div>
        </div>
    </div>
</main>

<!-- Modal ดูรายละเอียดแบบเต็ม -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title"><i class="fa-solid fa-circle-info me-2"></i>รายละเอียดปัญหา</h5>
        <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <dl class="row">
          <dt class="col-sm-3">หัวข้อ</dt><dd class="col-sm-9" id="v_title">-</dd>
          <dt class="col-sm-3">รายละเอียด</dt><dd class="col-sm-9" id="v_desc">-</dd>
          <dt class="col-sm-3">รหัสพนักงาน</dt><dd class="col-sm-9" id="v_emp">-</dd>
          <dt class="col-sm-3">ติดต่อ</dt><dd class="col-sm-9" id="v_contact">-</dd>
          <dt class="col-sm-3">SRC</dt><dd class="col-sm-9" id="v_src">-</dd>
          <dt class="col-sm-3">หน้า</dt><dd class="col-sm-9"><a href="#" id="v_page" target="_blank">-</a></dd>
          <dt class="col-sm-3">สถานะ</dt><dd class="col-sm-9" id="v_status">-</dd>
        </dl>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
let paging = { page: 1, per_page: 20, total_pages: 1, total: 0 };

function badgeStatus(s){
  if (s==='done') return '<span class="badge bg-success badge-status">DONE</span>';
  if (s==='in_progress') return '<span class="badge bg-warning text-dark badge-status">IN PROGRESS</span>';
  return '<span class="badge bg-secondary badge-status">OPEN</span>';
}

async function loadList(page=1){
  const q   = document.getElementById('filterQ').value.trim();
  const st  = document.getElementById('filterStatus').value;
  const src = document.getElementById('filterSrc').value;
  const df  = document.getElementById('filterFrom').value;
  const dt  = document.getElementById('filterTo').value;

  const params = new URLSearchParams({ ajax:'list', page, per_page:paging.per_page });
  if (q) params.set('q', q);
  if (st) params.set('status', st);
  if (src) params.set('src', src);
  if (df) params.set('date_from', df);
  if (dt) params.set('date_to', dt);

  const res = await fetch('problem.php?' + params.toString());
  const raw = await res.text();
  let j; try { j = JSON.parse(raw); } catch(e){ throw new Error('ไม่ใช่ JSON:\n'+raw.slice(0,200)); }
  if (!j.success) throw new Error(j.message || 'โหลดรายการไม่สำเร็จ');

  const tb = document.querySelector('#tblProblems tbody');
  tb.innerHTML = '';
  j.data.forEach(r=>{
    const tr = document.createElement('tr');
    const checked = (r.status==='done') ? 'checked' : '';
    const srcBadge = r.src ? `<span class="badge bg-dark">${r.src.toUpperCase()}</span>` : '-';
    tr.innerHTML = `
      <td class="text-center">
        <input type="checkbox" class="form-check-input js-done" data-id="${r.problem_id}" ${checked}>
      </td>
      <td>${r.created_at || '-'}</td>
      <td class="text-clip">${r.title || '-'}</td>
      <td class="text-clip">${r.description || '-'}</td>
      <td>${r.employee_code || '-'}</td>
      <td class="text-center">${srcBadge}</td>
      <td>${r.contact || '-'}</td>
      <td class="text-center">${badgeStatus(r.status)}</td>
      <td>${r.handler_name ? r.handler_name : '-'}</td>
      <td class="text-center">
        <div class="btn-group">
          <button class="btn btn-sm btn-info js-view" data-json='${JSON.stringify(r).replaceAll("'", "&apos;")}' title="ดูรายละเอียด">
            <i class="fa-solid fa-eye"></i>
          </button>
          <button class="btn btn-sm btn-danger js-del" data-id="${r.problem_id}" title="ลบ">
            <i class="fa-solid fa-trash"></i>
          </button>
        </div>
      </td>
    `;
    tb.appendChild(tr);
  });

  paging.page = j.page; paging.total_pages = j.total_pages; paging.total = j.total;
  document.getElementById('pagingInfo').textContent =
    `ทั้งหมด ${j.total} รายการ • หน้า ${j.page}/${j.total_pages}`;

  const nav = document.getElementById('pagingNav'); nav.innerHTML='';
  const mk = (p, text, active=false, dis=false)=>{
    const li = document.createElement('li');
    li.className='page-item'+(active?' active':'')+(dis?' disabled':'');
    const a = document.createElement('a'); a.className='page-link'; a.href='#'; a.textContent=text;
    a.addEventListener('click', e=>{ e.preventDefault(); if(!dis) loadList(p); });
    li.appendChild(a); nav.appendChild(li);
  };
  mk(Math.max(1,j.page-1),'«',false,j.page<=1);
  const s = Math.max(1, j.page-2), e = Math.min(j.total_pages, j.page+2);
  for(let i=s;i<=e;i++) mk(i, String(i), i===j.page);
  mk(Math.min(j.total_pages,j.page+1),'»',false,j.page>=j.total_pages);
}

async function toggleDone(id, done){
  const res = await fetch('problem.php?ajax=toggle', {
    method:'POST', headers:{'Content-Type':'application/json'},
    body: JSON.stringify({ id, done })
  });
  const j = await res.json();
  if (!j.success) throw new Error(j.message || 'อัปเดตไม่สำเร็จ');
  Swal.fire({ toast:true, position:'top-end', timer:1800, showConfirmButton:false,
    icon: 'success', title: (done?'ปิดงานแล้ว':'เปิดงานอีกครั้ง')
  });
  loadList(paging.page);
}

async function deleteRow(id){
  const ok = await Swal.fire({
    title:'ลบรายการนี้?', text:'เมื่อลบแล้วจะไม่สามารถกู้คืนได้',
    icon:'warning', showCancelButton:true,
    confirmButtonText:'ลบ', cancelButtonText:'ยกเลิก'
  });
  if (!ok.isConfirmed) return;
  const res = await fetch('problem.php?ajax=delete', {
    method:'POST', headers:{'Content-Type':'application/json'},
    body: JSON.stringify({ id })
  });
  const j = await res.json();
  if (!j.success) throw new Error(j.message || 'ลบไม่สำเร็จ');
  Swal.fire({ icon:'success', title:'ลบแล้ว', timer:1500, showConfirmButton:false });
  loadList(paging.page);
}

// events
document.getElementById('btnSearch').addEventListener('click', ()=> loadList(1));
document.getElementById('filterQ').addEventListener('keypress', e=>{ if(e.key==='Enter') loadList(1); });
['filterStatus','filterSrc','filterFrom','filterTo'].forEach(id=>{
  document.getElementById(id).addEventListener('change', ()=> loadList(1));
});
document.addEventListener('change', (e)=>{
  const cb = e.target.closest('.js-done');
  if (!cb) return;
  const id = parseInt(cb.dataset.id,10)||0;
  toggleDone(id, cb.checked).catch(err=>{
    Swal.fire({ icon:'error', title:'ผิดพลาด', text: err.message });
    cb.checked = !cb.checked; // revert
  });
});
document.addEventListener('click', (e)=>{
  const bDel = e.target.closest('.js-del');
  if (bDel) { deleteRow(parseInt(bDel.dataset.id,10)||0).catch(err=>Swal.fire({icon:'error',title:'ผิดพลาด',text:err.message})); return; }
  const bView = e.target.closest('.js-view');
  if (bView) {
    const r = JSON.parse(bView.dataset.json.replaceAll("&apos;","'"));
    document.getElementById('v_title').textContent   = r.title || '-';
    document.getElementById('v_desc').textContent    = r.description || '-';
    document.getElementById('v_emp').textContent     = r.employee_code || '-';
    document.getElementById('v_contact').textContent = r.contact || '-';
    document.getElementById('v_src').textContent     = r.src || '-';
    const a = document.getElementById('v_page'); a.textContent = r.page_url || '-'; a.href = r.page_url || '#';
    document.getElementById('v_status').innerHTML    = badgeStatus(r.status);
    new bootstrap.Modal(document.getElementById('viewModal')).show();
  }
});
// init
document.addEventListener('DOMContentLoaded', ()=> loadList(1));
</script>

</body>
</html>
