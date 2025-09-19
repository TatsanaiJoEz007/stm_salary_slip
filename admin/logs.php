<?php
// ============================================================
// admin/logs.php
// หน้าแสดง "ประวัติกิจกรรมของผู้ใช้" พร้อมตัวกรอง, ดูรายละเอียด, ส่งออก CSV, แบ่งหน้า
// ปรับ UI ให้สอดคล้องกับ backup.php (โทนแดง, page-header, การ์ด ฯลฯ)
// ============================================================

session_start();
require_once('../config/connect.php'); // $conn (mysqli) ต้องพร้อม

// ---- ตรวจสอบการเข้าสู่ระบบ ----
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header('Location: ../view/login.php'); exit;
}

// ---- ตรวจสอบสิทธิ์: ให้เฉพาะ Admin (999, 9999) เข้าถึงได้ ----
$userType = (int)($_SESSION['user_type'] ?? 0);
$userId   = (int)($_SESSION['user_id'] ?? 0);
$adminTypes = [999, 9999];
if (!in_array($userType, $adminTypes, true)) {
    header('Location: dashboard.php'); exit;
}

// ---- ฟังก์ชันช่วย ----
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function sql_like_wrap($s){ return '%'.$s.'%'; }
mysqli_set_charset($conn,'utf8mb4');

// ---- รับพารามิเตอร์ฟิลเตอร์/ค้นหา ----
$q          = trim($_GET['q']         ?? '');       // คำค้น (action, entity_type, ip, ua)
$action     = trim($_GET['action']    ?? '');       // กรอง action
$uid        = (int)($_GET['user_id']  ?? 0);        // ผู้ใช้
$from       = trim($_GET['from']      ?? '');       // จากวันที่ (Y-m-d)
$to         = trim($_GET['to']        ?? '');       // ถึงวันที่ (Y-m-d)
$export     = trim($_GET['export']    ?? '');       // 'csv' เพื่อส่งออก
$page       = max(1, (int)($_GET['page'] ?? 1));
$per_page   = max(5, min(100, (int)($_GET['per_page'] ?? 25)));
$offset     = ($page - 1) * $per_page;

// ---- สร้างเงื่อนไขแบบไดนามิก ----
$where  = [];
$params = [];
$types  = '';

if ($q !== '') {
    $where[] = "(l.action LIKE ? OR l.entity_type LIKE ? OR l.ip_address LIKE ? OR l.user_agent LIKE ?)";
    $kw = sql_like_wrap($q);
    array_push($params, $kw,$kw,$kw,$kw);
    $types .= 'ssss';
}
if ($action !== '') {
    $where[] = "l.action = ?";
    $params[] = $action;
    $types   .= 's';
}
if ($uid > 0) {
    $where[] = "l.user_id = ?";
    $params[] = $uid;
    $types   .= 'i';
}
if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $where[] = "l.created_at >= CONCAT(?, ' 00:00:00')";
    $params[] = $from;
    $types   .= 's';
}
if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $where[] = "l.created_at <= CONCAT(?, ' 23:59:59')";
    $params[] = $to;
    $types   .= 's';
}
$where_sql = $where ? ('WHERE '.implode(' AND ', $where)) : '';

// ---- ดึงรายการ action และรายชื่อผู้ใช้ไว้ทำ dropdown ----
$action_list = [];
$user_list   = [];
try {
    $res = $conn->query("SELECT DISTINCT action FROM tb_activity_logs ORDER BY action ASC");
    if ($res) { while($r=$res->fetch_assoc()){ $action_list[] = $r['action']; } }
    $res2 = $conn->query("SELECT user_id, CONCAT(user_firstname,' ',user_lastname) AS fullname FROM tb_user ORDER BY fullname ASC");
    if ($res2) { while($r2=$res2->fetch_assoc()){ $user_list[] = $r2; } }
} catch (Exception $e) { /* ignore */ }

// ---- นับทั้งหมดสำหรับแบ่งหน้า ----
$total_rows = 0;
try {
    $sql_count = "SELECT COUNT(*) AS c
                  FROM tb_activity_logs l
                  LEFT JOIN tb_user u ON u.user_id = l.user_id
                  $where_sql";
    $stmt = $conn->prepare($sql_count);
    if ($types) { $stmt->bind_param($types, ...$params); }
    $stmt->execute();
    $rs = $stmt->get_result();
    if ($rs && $r = $rs->fetch_assoc()) { $total_rows = (int)$r['c']; }
    $stmt->close();
} catch (Exception $e) { $total_rows = 0; }

$total_pages = max(1, (int)ceil($total_rows / $per_page));

// ---- ดึงข้อมูลหน้าแสดงผล ----
$rows = [];
try {
    $sql = "SELECT l.*, 
                   COALESCE(CONCAT(u.user_firstname,' ',u.user_lastname),'(ไม่ทราบ)') AS user_name
            FROM tb_activity_logs l
            LEFT JOIN tb_user u ON u.user_id = l.user_id
            $where_sql
            ORDER BY l.created_at DESC, l.activity_id DESC
            LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);

    if ($types) {
        $types2 = $types.'ii';
        $params2 = $params;
        $params2[] = $per_page;
        $params2[] = $offset;
        $stmt->bind_param($types2, ...$params2);
    } else {
        $stmt->bind_param('ii', $per_page, $offset);
    }

    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) { while($r = $res->fetch_assoc()) { $rows[] = $r; } }
    $stmt->close();
} catch (Exception $e) { $rows = []; }

// ---- ส่งออก CSV ----
if ($export === 'csv') {
    $filename = 'activity_logs_'.date('Ymd_His').'.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    $out = fopen('php://output','w');
    fputcsv($out, ['datetime','user_id','user_name','action','entity_type','entity_id','ip_address','user_agent','referrer','details_json']);
    try {
        $sql_all = "SELECT l.*, 
                           COALESCE(CONCAT(u.user_firstname,' ',u.user_lastname),'(ไม่ทราบ)') AS user_name
                    FROM tb_activity_logs l
                    LEFT JOIN tb_user u ON u.user_id = l.user_id
                    $where_sql
                    ORDER BY l.created_at DESC, l.activity_id DESC";
        $stmt = $conn->prepare($sql_all);
        if ($types) { $stmt->bind_param($types, ...$params); }
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) {
            while($r = $res->fetch_assoc()){
                fputcsv($out, [
                    $r['created_at'],
                    $r['user_id'],
                    $r['user_name'],
                    $r['action'],
                    $r['entity_type'],
                    $r['entity_id'],
                    $r['ip_address'],
                    $r['user_agent'],
                    $r['referrer'],
                    $r['details_json']
                ]);
            }
        }
        $stmt->close();
    } catch (Exception $e) { /* ignore */ }
    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ประวัติกิจกรรม (Activity Logs) - STM Salary Slip</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="icon" href="../assets/img/logo.png" type="image/x-icon">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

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
    .main-content { margin-left: var(--sidebar-width); margin-top: var(--topbar-height); padding: 2rem; min-height: calc(100vh - var(--topbar-height)); background: linear-gradient(135deg,#f8f9fa 0%,#e9ecef 100%); }
    .page-header { background: #fff; border-radius: var(--border-radius); padding: 2rem; margin-bottom: 2rem; box-shadow: var(--card-shadow); border-left: 4px solid var(--primary-red); display:flex; justify-content:space-between; align-items:center; gap:1rem; }
    .filters-card, .result-card { background: #fff; border-radius: var(--border-radius); box-shadow: var(--card-shadow); }
    .filters-card .card-body { padding: 1.25rem 1.25rem 0.75rem; }
    .result-card .card-body { padding: 1.25rem; }
    .table thead th { background: linear-gradient(135deg, var(--primary-red) 0%, #e63946 100%); color: #fff; font-weight: 600; padding: .75rem; border: none; text-align:center; }
    .table tbody td { vertical-align: middle; }
    .truncate{max-width:420px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .badge-action{background:#eef2ff;color:#1f3bb3;border:1px solid #dfe6ff}
    .badge-entity{background:#fff3cd;color:#8a6d3b;border:1px solid #ffeeba}
    .btn-action { padding: .35rem .6rem; }
    @media(max-width:768px){
        .main-content{ margin: calc(var(--topbar-height) + 8px) 0 0 0; padding:1rem; }
        .truncate{ max-width: 240px; }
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
            <h2 class="mb-1"><i class="fas fa-list-check me-2 text-primary"></i>ประวัติกิจกรรม (Activity Logs)</h2>
            <p class="text-muted mb-0">ติดตามการใช้งานระบบย้อนหลัง พร้อมค้นหา / กรอง / ส่งออก</p>
        </div>
        <div class="d-flex gap-2">
            <?php
                // สร้างลิงก์ส่งออก โดยคงค่าฟิลเตอร์ปัจจุบัน
                $exportLink = '?'.http_build_query(array_merge($_GET, ['export'=>'csv']));
            ?>
            <a class="btn btn-outline-secondary" href="<?= h($exportLink) ?>">
                <i class="fa-solid fa-file-arrow-down me-2"></i>ส่งออก CSV
            </a>
        </div>
    </div>

    <!-- Filters -->
    <div class="card filters-card border-0 mb-3">
        <div class="card-body">
            <form method="get" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label">คำค้น</label>
                    <input type="text" class="form-control" name="q" value="<?= h($q) ?>" placeholder="action / entity / IP / User-Agent">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Action</label>
                    <select class="form-select" name="action">
                        <option value="">— ทั้งหมด —</option>
                        <?php foreach ($action_list as $a): ?>
                            <option value="<?= h($a) ?>" <?= ($action===$a?'selected':'') ?>><?= h($a) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">ผู้ใช้งาน</label>
                    <select class="form-select" name="user_id">
                        <option value="0">— ทั้งหมด —</option>
                        <?php foreach ($user_list as $u): ?>
                            <option value="<?= (int)$u['user_id'] ?>" <?= ($uid==(int)$u['user_id']?'selected':'') ?>>
                                <?= h($u['fullname']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">จากวันที่</label>
                    <input type="date" class="form-control" name="from" value="<?= h($from) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">ถึงวันที่</label>
                    <input type="date" class="form-control" name="to" value="<?= h($to) ?>">
                </div>
                <div class="col-12 d-flex gap-2">
                    <button class="btn btn-primary"><i class="fa-solid fa-magnifying-glass me-1"></i> ค้นหา</button>
                    <a class="btn btn-outline-secondary" href="logs.php"><i class="fa-solid fa-rotate-left me-1"></i> ล้างตัวกรอง</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Results -->
    <div class="card result-card border-0">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="text-muted">ผลลัพธ์ทั้งหมด: <?= number_format($total_rows) ?> รายการ</div>
                <form method="get" class="d-flex align-items-center gap-2">
                    <?php
                      foreach (['q','action','user_id','from','to','page'] as $keep) {
                        if (isset($_GET[$keep]) && $_GET[$keep] !== '') {
                          echo '<input type="hidden" name="'.h($keep).'" value="'.h($_GET[$keep]).'">';
                        }
                      }
                    ?>
                    <label class="text-muted">แสดงต่อหน้า</label>
                    <select class="form-select form-select-sm" name="per_page" onchange="this.form.submit()">
                      <?php foreach ([10,25,50,100] as $pp): ?>
                        <option value="<?= $pp ?>" <?= ($per_page==$pp?'selected':'') ?>><?= $pp ?></option>
                      <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <div class="table-responsive mt-3">
                <table class="table table-striped table-hover mb-0">
                    <thead>
                        <tr>
                            <th style="width:150px">วันที่/เวลา</th>
                            <th>ผู้ใช้</th>
                            <th>Action</th>
                            <th>Entity</th>
                            <th>รายละเอียด</th>
                            <th>IP</th>
                            <th>User-Agent</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">ไม่พบข้อมูล</td></tr>
                        <?php else: foreach ($rows as $r): ?>
                            <?php
                                $entityLabel = trim(($r['entity_type'] ?? '').($r['entity_id'] ? '#'.$r['entity_id'] : ''));
                                $detailShort = $r['details_json'] ? mb_strimwidth($r['details_json'], 0, 120, '...','UTF-8') : '';
                            ?>
                            <tr>
                                <td class="text-center"><?= h(date('d/m/Y H:i', strtotime($r['created_at']))) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= h($r['user_name']) ?></div>
                                    <div class="text-muted small">ID: <?= (int)$r['user_id'] ?></div>
                                </td>
                                <td class="text-center"><span class="badge rounded-pill badge-action"><?= h($r['action']) ?></span></td>
                                <td class="text-center"><span class="badge rounded-pill badge-entity"><?= h($entityLabel ?: '-') ?></span></td>
                                <td class="truncate">
                                    <?php if ($detailShort === ''): ?>
                                        <span class="text-muted">-</span>
                                    <?php else: ?>
                                        <span><?= h($detailShort) ?></span>
                                        <button
                                          type="button"
                                          class="btn btn-link btn-sm p-0 ms-1"
                                          onclick='showDetail(<?= json_encode($r["details_json"] ?? "", JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>)'
                                        >รายละเอียด</button>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center"><?= h($r['ip_address'] ?: '-') ?></td>
                                <td class="truncate" title="<?= h($r['user_agent'] ?? '') ?>"><?= h($r['user_agent'] ?: '-') ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <nav class="mt-3">
                    <ul class="pagination justify-content-end mb-0">
                        <?php
                          function page_link($p){
                            $keep = $_GET; $keep['page'] = $p;
                            return '?'.http_build_query($keep);
                          }
                        ?>
                        <li class="page-item <?= ($page<=1?'disabled':'') ?>">
                            <a class="page-link" href="<?= h(page_link(max(1, $page-1))) ?>">«</a>
                        </li>
                        <?php
                          $start = max(1, $page-2);
                          $end   = min($total_pages, $page+2);
                          if ($start > 1){
                            echo '<li class="page-item"><a class="page-link" href="'.h(page_link(1)).'">1</a></li>';
                            if ($start > 2) echo '<li class="page-item disabled"><span class="page-link">…</span></li>';
                          }
                          for($p=$start; $p<=$end; $p++){
                            echo '<li class="page-item '.($p==$page?'active':'').'"><a class="page-link" href="'.h(page_link($p)).'">'.$p.'</a></li>';
                          }
                          if ($end < $total_pages){
                            if ($end < $total_pages-1) echo '<li class="page-item disabled"><span class="page-link">…</span></li>';
                            echo '<li class="page-item"><a class="page-link" href="'.h(page_link($total_pages)).'">'.$total_pages.'</a></li>';
                          }
                        ?>
                        <li class="page-item <?= ($page>=$total_pages?'disabled':'') ?>">
                            <a class="page-link" href="<?= h(page_link(min($total_pages, $page+1))) ?>">»</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// แสดงรายละเอียด JSON ด้วย SweetAlert (ใช้ธีมเดียวกับ backup.php)
function showDetail(jsonStr){
  let content = '';
  try {
    const obj = JSON.parse(jsonStr || 'null');
    content = '<pre style="white-space:pre-wrap;font-size:12px;margin:0;">'+
              JSON.stringify(obj, null, 2)+'</pre>';
  } catch(e) {
    content = '<div class="text-muted">ไม่มีข้อมูลรายละเอียด</div>';
  }
  Swal.fire({
    title: 'รายละเอียด',
    html: content,
    confirmButtonText: 'ปิด',
    width: 720
  });
}
</script>

<?php if (isset($_GET['tour']) && $_GET['tour'] === 'logs'): ?>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intro.js/minified/introjs.min.css">
  <script src="https://cdn.jsdelivr.net/npm/intro.js/minified/intro.min.js"></script>
  <script src="js/tours/logs.tour.js"></script>
<?php endif; ?>

</body>
</html>
