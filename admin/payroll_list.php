<?php
session_start();
require_once '../config/connect.php';
require_once '../function/fx_logs.php'; // สำหรับบันทึกกิจกรรม visit page


/* ===== Helper: safe DB fetchers (define only if not already defined) ===== */
if (!function_exists('_mk_types_from_params')) {
    function _mk_types_from_params(array $params): string {
        $types = '';
        foreach ($params as $p) {
            if (is_int($p))        $types .= 'i';
            elseif (is_float($p))  $types .= 'd';
            else                   $types .= 's';
        }
        return $types;
    }
}
if (!function_exists('fetchAll')) {
    function fetchAll(string $sql, array $params = []) {
        global $conn;
        $stmt = $conn->prepare($sql);
        if (!$stmt) throw new Exception('Prepare failed: '.$conn->error);
        if (!empty($params)) {
            $types = _mk_types_from_params($params);
            $stmt->bind_param($types, ...$params);
        }
        if (!$stmt->execute()) throw new Exception('Execute failed: '.$stmt->error);
        $res = $stmt->get_result();
        $rows = [];
        if ($res) while ($r = $res->fetch_assoc()) $rows[] = $r;
        $stmt->close();
        return $rows;
    }
}
if (!function_exists('fetchOne')) {
    function fetchOne(string $sql, array $params = []) {
        $rows = fetchAll($sql, $params);
        return $rows[0] ?? null;
    }
}


// ===== Login check =====
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header('Location: ../view/login.php');
    exit;
}

// ===== Permission context =====
$current_user_id   = (int)($_SESSION['user_id']  ?? 0);
$current_user_type = (int)($_SESSION['user_type'] ?? 0);
$adminTypes        = [9999, 999]; // admin เห็นได้ทั้งหมด

/* =======================  AJAX  ======================= */
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');

    if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Forbidden']);
        exit;
    }

    $src   = isset($_GET['src']) ? trim($_GET['src']) : 'lotus';
    $table = ($src === 'hitachi') ? 'tb_payroll_hitachi' : 'tb_payroll_data';

    $ok = function($payload = [], $code = 200) {
        http_response_code($code);
        echo json_encode(array_merge(['success' => true], $payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    };
    $fail = function($msg, $code = 400) {
        http_response_code($code);
        echo json_encode(['success' => false, 'message' => $msg], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    };

    // --- GET row (with creator name) ---
    if ($_GET['ajax'] === 'get') {
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if ($id <= 0) $fail('Invalid id');

        try {
            $sql  = "SELECT t.*,
                            CONCAT_WS(' ', u.user_firstname, u.user_lastname) AS created_by_name
                     FROM {$table} t
                     LEFT JOIN tb_user u ON u.user_id = t.created_by
                     WHERE t.id = ?";
            $stmt = $conn->prepare($sql);
            if (!$stmt) $fail('Prepare failed');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                // restrict viewing if not admin
                if (!in_array($current_user_type, $adminTypes, true) && (int)$row['created_by'] !== $current_user_id) {
                    $fail('Forbidden', 403);
                }
                $ok(['data' => $row, 'src' => $src]);
            } else {
                $fail('ไม่พบข้อมูล', 404);
            }
        } catch (Throwable $e) {
            error_log("AJAX get error: ".$e->getMessage());
            $fail('เกิดข้อผิดพลาดขณะดึงข้อมูล', 500);
        } finally {
            if (isset($stmt)) $stmt->close();
            $conn->close();
        }
    }

    // --- UPDATE quick fields ---
    if ($_GET['ajax'] === 'update' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);
        if (!is_array($data)) $fail('Invalid JSON');

        $id = (int)($data['id'] ?? 0);
        if ($id <= 0) $fail('Invalid id');

        // permission check
        try {
            if (!in_array($current_user_type, $adminTypes, true)) {
                $chk = $conn->prepare("SELECT created_by FROM {$table} WHERE id = ?");
                if (!$chk) $fail('Prepare failed');
                $chk->bind_param('i', $id);
                $chk->execute();
                $rs = $chk->get_result();
                $rowChk = $rs->fetch_assoc();
                $chk->close();
                if (!$rowChk || (int)$rowChk['created_by'] !== $current_user_id) {
                    $fail('Forbidden', 403);
                }
            }
        } catch (Throwable $e) {
            error_log("AJAX update-perm error: ".$e->getMessage());
            $fail('เกิดข้อผิดพลาดในการตรวจสิทธิ์', 500);
        }

        $allowed = [
            'account_number',
            'employee_contact',
            'remark',
            'signature_status',
            'department',
            'unit_name',
            'company_name',
            'pay_date',
            'pay_period_title',
            'pay_date_title'
        ];

        $sets  = [];
        $binds = [];
        $types = '';

        foreach ($allowed as $col) {
            if (array_key_exists($col, $data)) {
                $sets[] = "{$col} = ?";
                if ($col === 'signature_status') { $types .= 'i'; $binds[] = (int)$data[$col]; }
                else                              { $types .= 's'; $binds[] = (string)$data[$col]; }
            }
        }
        if (empty($sets)) $fail('ไม่มีฟิลด์ให้อัปเดต');

        try {
            $sql  = "UPDATE {$table} SET ".implode(', ', $sets).", updated_at = NOW() WHERE id = ?";
            $stmt = $conn->prepare($sql);
            if (!$stmt) $fail('Prepare failed');
            $types .= 'i'; $binds[] = $id;
            $stmt->bind_param($types, ...$binds);
            if (!$stmt->execute()) $fail('อัปเดตไม่สำเร็จ: '.$stmt->error, 500);
            $ok(['message' => 'อัปเดตสำเร็จ']);
        } catch (Throwable $e) {
            error_log("AJAX update error: ".$e->getMessage());
            $fail('เกิดข้อผิดพลาดขณะอัปเดตข้อมูล', 500);
        } finally {
            if (isset($stmt)) $stmt->close();
            $conn->close();
        }
    }

    // --- DELETE row ---
    if ($_GET['ajax'] === 'delete' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);
        if (!is_array($data)) $fail('Invalid JSON');

        $id  = (int)($data['id'] ?? 0);
        $src = (string)($data['src'] ?? 'lotus');
        $table = ($src === 'hitachi') ? 'tb_payroll_hitachi' : 'tb_payroll_data';
        if ($id <= 0) $fail('Invalid id');

        // permission check
        try {
            if (!in_array($current_user_type, $adminTypes, true)) {
                $chk = $conn->prepare("SELECT created_by FROM {$table} WHERE id = ?");
                if (!$chk) $fail('Prepare failed');
                $chk->bind_param('i', $id);
                $chk->execute();
                $rs = $chk->get_result();
                $rowChk = $rs->fetch_assoc();
                $chk->close();
                if (!$rowChk || (int)$rowChk['created_by'] !== $current_user_id) {
                    $fail('Forbidden', 403);
                }
            }
        } catch (Throwable $e) {
            error_log("AJAX delete-perm error: ".$e->getMessage());
            $fail('เกิดข้อผิดพลาดในการตรวจสิทธิ์', 500);
        }

        try {
            $stmt = $conn->prepare("DELETE FROM {$table} WHERE id = ?");
            if(!$stmt) $fail('Prepare failed');
            $stmt->bind_param('i', $id);
            if(!$stmt->execute()) $fail('ลบไม่สำเร็จ: '.$stmt->error, 500);
            $ok(['message' => 'ลบข้อมูลสำเร็จ']);
        } catch(Throwable $e) {
            error_log("AJAX delete error: ".$e->getMessage());
            $fail('เกิดข้อผิดพลาดขณะลบข้อมูล', 500);
        } finally {
            if(isset($stmt)) $stmt->close();
            $conn->close();
        }
    }

    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Not found']);
    exit;
}

/* ===================  NORMAL PAGE  =================== */

// ===== รับค่าค้นหา =====
$search     = isset($_GET['search'])     ? trim($_GET['search'])     : '';
$pay_period = isset($_GET['pay_period']) ? trim($_GET['pay_period']) : '';
$company    = isset($_GET['company'])    ? trim($_GET['company'])    : '';
$unit       = isset($_GET['unit'])       ? trim($_GET['unit'])       : '';
$department = isset($_GET['department']) ? trim($_GET['department']) : '';

// ===== builder: WHERE ตาม alias (d / h) + จำกัดสิทธิ์ด้วย created_by เมื่อไม่ใช่ admin =====
function build_where_with_alias($alias, $search, $pay_period, $company, $unit, $department, $restrictCreatedBy = null) {
    $where  = [];
    $params = [];

    if ($search !== '') {
        $where[]  = "({$alias}.employee_code LIKE ? OR {$alias}.employee_name LIKE ?)";
        $params[] = "%{$search}%";
        $params[] = "%{$search}%";
    }
    if ($pay_period !== '') {
        $where[]  = "{$alias}.pay_period = ?";
        $params[] = $pay_period;
    }
    if ($company !== '') {
        $where[]  = "{$alias}.company_name LIKE ?";
        $params[] = "%{$company}%";
    }
    if ($unit !== '') {
        $where[]  = "{$alias}.unit_name LIKE ?";
        $params[] = "%{$unit}%";
    }
    if ($department !== '') {
        $where[]  = "{$alias}.department LIKE ?";
        $params[] = "%{$department}%";
    }

    if ($restrictCreatedBy !== null) {
        $where[]  = "{$alias}.created_by = ?";
        $params[] = (int)$restrictCreatedBy;
    }

    $where_sql = (!empty($where)) ? ('WHERE ' . implode(' AND ', $where)) : '';
    return [$where_sql, $params];
}

$restrictCreatedBy = in_array($current_user_type, $adminTypes, true) ? null : $current_user_id;

list($where_sql_d, $params_d) = build_where_with_alias('d', $search, $pay_period, $company, $unit, $department, $restrictCreatedBy);
list($where_sql_h, $params_h) = build_where_with_alias('h', $search, $pay_period, $company, $unit, $department, $restrictCreatedBy);

// ===== แบ่งหน้า =====
$records_per_page = 20;
$page   = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $records_per_page;

// ===== COUNT (รวม 2 ตาราง) =====
$count_sql = "
    SELECT COUNT(*) AS total
    FROM (
        SELECT d.id
        FROM tb_payroll_data d
        {$where_sql_d}

        UNION ALL

        SELECT h.id
        FROM tb_payroll_hitachi h
        {$where_sql_h}
    ) x
";
$params_count = array_merge($params_d, $params_h);

try {
    $count_row     = fetchOne($count_sql, $params_count);
    $total_records = $count_row ? (int)$count_row['total'] : 0;
} catch (Exception $e) {
    error_log('Count query error: '.$e->getMessage());
    $total_records = 0;
}
$total_pages = ($total_records > 0) ? (int)ceil($total_records / $records_per_page) : 1;

// ===== LIST (รวม 2 ตาราง) + JOIN ผู้สร้าง =====
$data_sql = "
    SELECT *
    FROM (
        SELECT
            'lotus'   AS source,
            d.id, d.employee_code, d.employee_name, d.company_name, d.unit_name, d.department,
            d.pay_period, d.pay_period_title, d.work_days, d.total_income, d.total_deduction, d.net_pay,
            d.created_by,
            CONCAT_WS(' ', u.user_firstname, u.user_lastname) AS created_by_name
        FROM tb_payroll_data d
        LEFT JOIN tb_user u ON u.user_id = d.created_by
        {$where_sql_d}

        UNION ALL

        SELECT
            'hitachi' AS source,
            h.id, h.employee_code, h.employee_name, h.company_name, h.unit_name, h.department,
            h.pay_period, h.pay_period_title, h.work_days, h.total_income, h.total_deduction, h.net_pay,
            h.created_by,
            CONCAT_WS(' ', uu.user_firstname, uu.user_lastname) AS created_by_name
        FROM tb_payroll_hitachi h
        LEFT JOIN tb_user uu ON uu.user_id = h.created_by
        {$where_sql_h}
    ) u
    ORDER BY u.pay_period DESC, u.employee_code ASC
    LIMIT {$records_per_page} OFFSET {$offset}
";
$params_list = array_merge($params_d, $params_h);

try {
    $payroll_data = fetchAll($data_sql, $params_list);
} catch (Exception $e) {
    error_log('Data query error: '.$e->getMessage());
    $payroll_data = [];
}

// ===== Dropdowns =====
$period_sql = "
    SELECT pay_period FROM (
        SELECT DISTINCT pay_period FROM tb_payroll_data    WHERE pay_period IS NOT NULL
        UNION
        SELECT DISTINCT pay_period FROM tb_payroll_hitachi WHERE pay_period IS NOT NULL
    ) p
    ORDER BY pay_period DESC
";
try { $pay_periods = fetchAll($period_sql); } catch (Exception $e) { $pay_periods = []; }

$company_sql = "
    SELECT company_name FROM (
        SELECT DISTINCT company_name FROM tb_payroll_data    WHERE company_name IS NOT NULL AND company_name <> ''
        UNION
        SELECT DISTINCT company_name FROM tb_payroll_hitachi WHERE company_name IS NOT NULL AND company_name <> ''
    ) c
    ORDER BY company_name ASC
";
try { $companies = fetchAll($company_sql); } catch (Exception $e) { $companies = []; }

$unit_sql = "
    SELECT unit_name FROM (
        SELECT DISTINCT unit_name FROM tb_payroll_data    WHERE unit_name IS NOT NULL AND unit_name <> ''
        UNION
        SELECT DISTINCT unit_name FROM tb_payroll_hitachi WHERE unit_name IS NOT NULL AND unit_name <> ''
    ) u
    ORDER BY unit_name ASC
";
try { $units = fetchAll($unit_sql); } catch (Exception $e) { $units = []; }

$dept_sql = "
    SELECT department FROM (
        SELECT DISTINCT department FROM tb_payroll_data    WHERE department IS NOT NULL AND department <> ''
        UNION
        SELECT DISTINCT department FROM tb_payroll_hitachi WHERE department IS NOT NULL AND department <> ''
    ) d
    ORDER BY department ASC
";
try { $departments = fetchAll($dept_sql); } catch (Exception $e) { $departments = []; }

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>รายการข้อมูลเงินเดือน - STM Salary Slip</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- html2pdf สำหรับปุ่มดาวน์โหลด PDF ในโมดัลสลิป -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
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

        /* ===== Topbar (คืนแบบเดียวกับ import_excel.php) ===== */
        .topbar { position: fixed; top: 0; left: 0; right: 0; height: var(--topbar-height); background: white; border-bottom: 1px solid #e9ecef; display: flex; align-items: center; justify-content: space-between; padding: 0 2rem; z-index: 1000; box-shadow: var(--card-shadow); }
        .logo { display: flex; align-items: center; font-size: 1.25rem; font-weight: 700; color: var(--primary-red); text-decoration: none; white-space: nowrap; }
        .logo:hover { color: var(--primary-red-dark); }
        .search-box { flex: 1; max-width: 400px; margin: 0 2rem; position: relative; }
        .search-box i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #6c757d; z-index: 1; }
        .search-box input { width: 100%; padding: 10px 15px 10px 45px; border: 2px solid #e9ecef; border-radius: 25px; background: #f8f9fa; font-size: 0.9rem; transition: all 0.3s ease; }
        .search-box input:focus { outline: none; border-color: var(--primary-red); background: white; box-shadow: 0 0 0 0.2rem rgba(199, 0, 0, 0.1); }
        .user-menu { display: flex; align-items: center; gap: 1rem; }
        .notification-btn { background: none; border: none; color: #6c757d; font-size: 1.1rem; padding: 8px; border-radius: 50%; position: relative; transition: all 0.3s ease; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; }
        .notification-btn:hover { background: #f8f9fa; color: var(--primary-red); }
        .notification-badge { position: absolute; top: 2px; right: 2px; background: #dc3545; color: white; font-size: 0.7rem; font-weight: 600; padding: 2px 6px; border-radius: 10px; min-width: 18px; text-align: center; line-height: 1.2; }
        .user-profile { display: flex; align-items: center; padding: 6px 12px; border-radius: 30px; cursor: pointer; transition: all 0.3s ease; background: #f8f9fa; border: 1px solid #e9ecef; }
        .user-profile:hover { background: #e9ecef; border-color: #dee2e6; }
        .user-avatar { width: 35px; height: 35px; border-radius: 50%; background: linear-gradient(135deg, var(--primary-red), var(--primary-red-dark)); color: white; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 0.9rem; margin-right: 10px; }
        .user-info { display: flex; flex-direction: column; }
        .user-info .user-name { font-weight: 600; font-size: 0.9rem; line-height: 1.2; color: #343a40; }
        .user-info .user-role { font-size: 0.75rem; color: #6c757d; line-height: 1.2; }

        .main-content { margin-left: var(--sidebar-width); margin-top: var(--topbar-height); padding: 2rem; min-height: calc(100vh - var(--topbar-height)); background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%); }
        .page-header { background: white; border-radius: var(--border-radius); padding: 2rem; margin-bottom: 2rem; box-shadow: var(--card-shadow); border-left: 4px solid var(--primary-red); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; }
        .data-table-card { background: white; border-radius: var(--border-radius); box-shadow: var(--card-shadow); overflow: hidden; position: relative; }
        .data-table-card::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 4px; background: linear-gradient(90deg, var(--primary-red) 0%, #ff6b6b 100%); }
        .table thead th { background: linear-gradient(135deg, var(--primary-red) 0%, #e63946 100%); color: white; font-weight: 600; padding: 1rem 0.75rem; border: none; position: relative; font-size: 0.85rem; vertical-align: middle; }
        .table tbody td { padding: 1rem 0.75rem; border-bottom: 1px solid #f1f3f4; vertical-align: middle; transition: background-color 0.2s ease; }
        .table tbody tr:hover { background-color: rgba(199,0,0,0.02); }

        /* ===== Slip inside modal ===== */
        .slip-wrap { background:#fff; border-radius:10px; border:1px solid #e5e7eb; padding:18px; max-width:730px; margin:0 auto; }
        .slip-header { text-align:center; border-bottom:2px solid #333; padding-bottom:10px; margin-bottom:14px; }
        .slip-header .company-name { font-size:18px; font-weight:700; }
        .slip-header .unit-name { font-size:12px; color:#666; }
        .slip-header .slip-title { font-size:13px; color:#666; font-weight:600; }
        .slip-info { display:grid; grid-template-columns:1fr 1fr; gap:12px; background:#f8f9fa; border:1px solid #e5e7eb; border-radius:8px; padding:10px; margin-bottom:12px; font-size:12px; }
        .info-row { display:flex; justify-content:space-between; padding:4px 0; border-bottom:1px solid #eee; }
        .info-row:last-child { border-bottom:0; }
        .slip-table { width:100%; border-collapse:collapse; font-size:12px; margin-bottom:8px; }
        .slip-table th { background:#333; color:#fff; padding:6px 8px; text-align:left; }
        .slip-table td { padding:6px 8px; border-bottom:1px solid #eee; }
        .section-head { text-align:center; background:#ff3333; color:#fff; font-weight:700; }
        .amount { text-align:right; font-weight:600; }
        .summary-box { background:#f0f8ff; border:2px solid #0d6efd; border-radius:8px; padding:10px; }
        .summary-row { display:flex; justify-content:space-between; padding:4px 0; border-bottom:1px solid #dee2e6; font-size:12px; }
        .summary-row:last-child { border-bottom:none; font-weight:700; color:#0d6efd; }
        .amount-words { background:#fff3cd; border:1px solid #ffeaa7; border-radius:6px; padding:6px; text-align:center; margin:8px 0; font-size:12px; font-weight:600; }
        .contact-box { background:#f8f9fa; border:1px solid #dee2e6; border-radius:6px; padding:6px; text-align:center; font-size:11px; color:#666; }

        @media (max-width: 768px) {
            .main-content { margin-left: 0; padding: 1rem; }
            .slip-info { grid-template-columns:1fr; }
            .topbar { padding: 0 1rem; }
            .topbar .search-box { display: none; }
            .user-info { display: none; }
        }
    </style>


    <?php
    // ===== Activity Log: visit payroll_list page =====
        try {
            $visit_details = [
                'filters' => [
                    'search'     => $search,
                    'pay_period' => $pay_period,
                    'company'    => $company,
                    'unit'       => $unit,
                    'department' => $department,
                ],
                'paging' => [
                    'page'            => $page,
                    'records_per_page'=> $records_per_page,
                    'total_records'   => $total_records,
                    'total_pages'     => $total_pages,
                ],
                'request' => [
                    'uri'        => $_SERVER['REQUEST_URI'] ?? null,
                    'referer'    => $_SERVER['HTTP_REFERER'] ?? null,
                    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
                    'ip'         => $_SERVER['REMOTE_ADDR'] ?? null,
                    'method'     => $_SERVER['REQUEST_METHOD'] ?? null,
                ],
            ];

            // แนะนำใช้ action คงที่ + entity_type ชัดเจน
            add_activity_log($conn, [
                'action'      => 'visit_page',
                'entity_type' => 'payroll_list',
                'entity_id'   => null,
                'details'     => $visit_details
            ]);
        } catch (Throwable $e) {
            // ถ้า log ล้มเหลว ไม่รบกวนผู้ใช้
            error_log('visit payroll_list log error: '.$e->getMessage());
        }
    ?>

</head>
<body>
    <?php include_once('widget/navbar.php'); include_once('widget/sidebar.php'); ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h2 class="mb-1"><i class="fas fa-list me-2 text-primary"></i>รายการข้อมูลเงินเดือน</h2>
                <p class="text-muted mb-0">จัดการและติดตามข้อมูลเงินเดือนพนักงานทั้งหมด</p>
            </div>
            <div class="btn-toolbar">
                <a href="import_excel.php" class="btn btn-primary">
                    <i class="fas fa-file-import me-2"></i>Import Excel
                </a>
            </div>
        </div>

        <!-- ฟอร์มค้นหา -->
        <div class="search-form bg-white p-3 rounded-3 shadow-sm mb-3">
            <form method="GET" class="row g-3">
                <div class="col-md-2">
                    <label class="form-label">ค้นหา (รหัส/ชื่อ)</label>
                    <input type="text" class="form-control" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="รหัสพนักงานหรือชื่อ">
                </div>
                <div class="col-md-2">
                    <label class="form-label">งวดจ่าย</label>
                    <select class="form-select" name="pay_period">
                        <option value="">ทั้งหมด</option>
                        <?php foreach ($pay_periods as $period): ?>
                            <option value="<?php echo htmlspecialchars($period['pay_period']); ?>" <?php echo $pay_period == $period['pay_period'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($period['pay_period']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">บริษัท</label>
                    <select class="form-select" name="company">
                        <option value="">ทั้งหมด</option>
                        <?php foreach ($companies as $comp): ?>
                            <option value="<?php echo htmlspecialchars($comp['company_name']); ?>" <?php echo $company == $comp['company_name'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($comp['company_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">หน่วยงาน</label>
                    <select class="form-select" name="unit">
                        <option value="">ทั้งหมด</option>
                        <?php foreach ($units as $un): ?>
                            <option value="<?php echo htmlspecialchars($un['unit_name']); ?>" <?php echo $unit == $un['unit_name'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($un['unit_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">แผนก</label>
                    <select class="form-select" name="department">
                        <option value="">ทั้งหมด</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo htmlspecialchars($dept['department']); ?>" <?php echo $department == $dept['department'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($dept['department']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary me-2"><i class="fas fa-search me-1"></i>ค้นหา</button>
                    <a href="payroll_list.php" class="btn btn-outline-secondary" title="ล้างตัวกรอง"><i class="fas fa-times"></i></a>
                </div>
            </form>
        </div>

        <!-- สรุปอย่างย่อ -->
        <div class="stats-summary d-flex justify-content-between align-items-center bg-white p-3 rounded-3 shadow-sm mb-3">
            <div class="text-center"><span class="h5 text-danger fw-bold"><?php echo number_format($total_records); ?></span><div class="text-muted small">รายการทั้งหมด</div></div>
            <div class="text-center"><span class="h5 text-danger fw-bold"><?php echo $page; ?></span><div class="text-muted small">หน้าปัจจุบัน</div></div>
            <div class="text-center"><span class="h5 text-danger fw-bold"><?php echo $total_pages; ?></span><div class="text-muted small">หน้าทั้งหมด</div></div>
        </div>

        <!-- ตารางข้อมูล -->
        <div class="data-table-card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped table-hover mb-0">
                        <thead>
                            <tr>
                                <th class="text-center">ลำดับ</th>
                                <th>รหัสพนักงาน</th>
                                <th>ชื่อ-นามสกุล</th>
                                <th>บริษัท</th>
                                <th>หน่วยงาน</th>
                                <th>แผนก</th>
                                <th class="text-center">งวดจ่าย</th>
                                <th class="text-center">วันทำงาน</th>
                                <th class="text-end">รายได้รวม</th>
                                <th class="text-end">หักรวม</th>
                                <th class="text-end">สุทธิ</th>
                                <th class="text-center">สร้างโดย</th>
                                <th class="text-center">จัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($payroll_data)): $no = $offset + 1; ?>
                                <?php foreach ($payroll_data as $row):
                                    $src = $row['source'] ?? 'lotus';
                                    $period_display = $row['pay_period_title'] ?: $row['pay_period'];
                                ?>
                                <tr>
                                    <td class="text-center"><?php echo $no++; ?></td>
                                    <td><strong class="text-primary"><?php echo htmlspecialchars($row['employee_code']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($row['employee_name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['company_name'] ?? ''); ?></td>
                                    <td>
                                        <span class="badge bg-secondary text-white">
                                            <?php echo htmlspecialchars($row['unit_name'] ?? ''); ?>
                                            <?php if ($src === 'hitachi'): ?>
                                                <small class="ms-1 badge bg-dark">HITACHI</small>
                                            <?php endif; ?>
                                        </span>
                                    </td>
                                    <td><span class="badge bg-light text-dark"><?php echo htmlspecialchars($row['department'] ?? ''); ?></span></td>
                                    <td class="text-center"><strong><?php echo htmlspecialchars($period_display ?? ''); ?></strong></td>
                                    <td class="text-center"><?php echo number_format((float)($row['work_days'] ?? 0)); ?></td>
                                    <td class="text-end text-success"><strong><?php echo number_format((float)($row['total_income'] ?? 0), 2); ?></strong></td>
                                    <td class="text-end text-danger"><?php echo number_format((float)($row['total_deduction'] ?? 0), 2); ?></td>
                                    <td class="text-end"><strong class="text-primary"><?php echo number_format((float)($row['net_pay'] ?? 0), 2); ?></strong></td>
                                    <td class="text-center"><?php echo htmlspecialchars($row['created_by_name'] ?: '—'); ?></td>
                                    <td class="text-center">
                                        <div class="btn-group" role="group">
                                            <button class="btn btn-info btn-action js-view" title="ดูรายละเอียด"
                                                data-id="<?php echo (int)$row['id']; ?>" data-src="<?php echo htmlspecialchars($src); ?>">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button class="btn btn-warning btn-action js-edit" title="แก้ไข"
                                                data-id="<?php echo (int)$row['id']; ?>" data-src="<?php echo htmlspecialchars($src); ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn btn-success btn-action js-slip" title="พิมพ์/ดาวน์โหลดสลิป"
                                                data-id="<?php echo (int)$row['id']; ?>" data-src="<?php echo htmlspecialchars($src); ?>">
                                                <i class="fas fa-file-invoice-dollar"></i>
                                            </button>
                                            <button type="button" class="btn btn-danger btn-action js-del" title="ลบ"
                                                data-id="<?php echo (int)$row['id']; ?>" data-src="<?php echo htmlspecialchars($src, ENT_QUOTES); ?>">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="13" class="py-5 text-center text-muted"><i class="fas fa-inbox fa-2x mb-2"></i><div>ไม่พบข้อมูลตามเงื่อนไข</div></td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <div class="p-3">
                    <nav aria-label="Page navigation">
                        <ul class="pagination justify-content-center">
                            <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?php echo ($page - 1); ?>&search=<?php echo urlencode($search); ?>&pay_period=<?php echo urlencode($pay_period); ?>&company=<?php echo urlencode($company); ?>&unit=<?php echo urlencode($unit); ?>&department=<?php echo urlencode($department); ?>">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            </li>
                            <?php endif; ?>
                            <?php
                                $start_page = max(1, $page - 2);
                                $end_page   = min($total_pages, $page + 2);
                                for ($i = $start_page; $i <= $end_page; $i++):
                            ?>
                            <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&pay_period=<?php echo urlencode($pay_period); ?>&company=<?php echo urlencode($company); ?>&unit=<?php echo urlencode($unit); ?>&department=<?php echo urlencode($department); ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                            <?php endfor; ?>
                            <?php if ($page < $total_pages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?php echo ($page + 1); ?>&search=<?php echo urlencode($search); ?>&pay_period=<?php echo urlencode($pay_period); ?>&company=<?php echo urlencode($company); ?>&unit=<?php echo urlencode($unit); ?>&department=<?php echo urlencode($department); ?>">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <!-- Modal: View -->
    <div class="modal fade" id="viewPayrollModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-eye me-2"></i>
                        รายละเอียดเงินเดือน
                        <span class="badge bg-dark badge-src" id="viewSrcBadge">-</span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="viewContent" class="row g-3">
                        <!-- Render โดย JS -->
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1"></i>ปิด</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: Edit (Quick fields) -->
    <div class="modal fade" id="editPayrollModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-warning">
                    <h5 class="modal-title">
                        <i class="fas fa-edit me-2"></i>แก้ไขข้อมูล (แบบเร็ว)
                        <span class="badge bg-dark badge-src" id="editSrcBadge">-</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editForm" class="needs-validation" novalidate>
                    <div class="modal-body">
                        <input type="hidden" id="editId">
                        <input type="hidden" id="editSrc">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">บริษัท</label>
                                <input type="text" class="form-control" id="editCompany">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">หน่วยงาน</label>
                                <input type="text" class="form-control" id="editUnit">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">แผนก</label>
                                <input type="text" class="form-control" id="editDept">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">งวด (title)</label>
                                <input type="date" class="form-control" id="editPayPeriodTitle">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">วันที่จ่าย (pay_date)</label>
                                <input type="date" class="form-control" id="editPayDate">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">เลขบัญชี</label>
                                <input type="text" class="form-control" id="editAccountNumber">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">ติดต่อเจ้าหน้าที่</label>
                                <input type="text" class="form-control" id="editContact">
                            </div>
                            <div class="col-12">
                                <label class="form-label">หมายเหตุ</label>
                                <textarea class="form-control" id="editRemark" rows="2"></textarea>
                            </div>
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="editSign">
                                    <label class="form-check-label" for="editSign">ลงนามรับทราบแล้ว (signature_status)</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1"></i>ยกเลิก</button>
                        <button type="submit" class="btn btn-warning"><i class="fas fa-save me-1"></i>บันทึก</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: Slip -->
    <div class="modal fade" id="slipModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-success text-white d-flex justify-content-between align-items-center">
                    <h5 class="modal-title m-0">
                        <i class="fas fa-file-invoice-dollar me-2"></i>สลิปเงินเดือน
                        <span class="badge bg-dark badge-src" id="slipSrcBadge">-</span>
                    </h5>
                    <div class="d-flex align-items-center gap-2">
                        <button class="btn btn-warning btn-sm" id="btnPdfSlip">
                            <i class="fas fa-file-download me-1"></i>ดาวน์โหลด PDF
                        </button>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body">
                    <div id="slipContent" class="slip-wrap"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: Delete confirm -->
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0" style="border-radius:12px; overflow:hidden;">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>ยืนยันการลบ</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4 text-center">
                    <i class="fas fa-trash-alt fa-3x text-danger mb-3"></i>
                    <h6>ต้องการลบข้อมูลเงินเดือนนี้ใช่หรือไม่?</h6>
                    <p class="text-muted mb-0">การลบจะไม่สามารถยกเลิกได้</p>
                </div>
                <div class="modal-footer border-0 justify-content-center">
                    <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal"><i class="fas fa-times me-2"></i>ยกเลิก</button>
                    <button type="button" id="deleteConfirmBtn" class="btn btn-danger px-4"><i class="fas fa-trash me-2"></i>ลบข้อมูล</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // ===== Helpers =====
        function fmt(n){ n = parseFloat(n||0); return n.toLocaleString('th-TH', {minimumFractionDigits:2, maximumFractionDigits:2}); }
        function safe(v, d='-'){ return (v===null||v===undefined||v==='') ? d : v; }
        function thaiDate(iso){
            if(!iso) return '-';
            const d = new Date(iso);
            if (isNaN(d)) return iso;
            const thMonths = ['มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
            return d.getDate() + ' ' + thMonths[d.getMonth()] + ' ' + (d.getFullYear()+543);
        }
        function nz(v){ return v!==null && v!==undefined && !isNaN(v) && parseFloat(v) !== 0; }

        // ===== label/qty maps (รวมค่ากะ) =====
        const labelMap = {
            // วันทำงาน/ค่าแรง
            work_days_amount: 'ค่าแรง',
            workdays_amount: 'ค่าแรง',

            // OT
            ot_1_amount: 'โอที 1.0 เท่า',
            ot1_amount: 'โอที 1.0 เท่า',
            ot_1_5_amount: 'โอที 1.5 เท่า',
            ot15_amount: 'โอที 1.5 เท่า',
            ot_2_amount: 'โอที 2.0 เท่า',
            ot_3_amount: 'โอที 3.0 เท่า',

            // วันหยุด/ประเพณี
            tradition_amount: 'วันหยุดประเพณี',
            holiday_amount: 'วันหยุด',

            // Allowance / เบี้ย / สวัสดิการ
            meal_allowance: 'ค่าอาหาร',
            transport_allowance: 'ค่าเดินทาง/ขนส่ง',
            driving_allowance: 'ค่าเดินทาง/ขนส่ง',
            daily_diligence: 'เบี้ยขยัน (รายวัน)',
            monthly_diligence: 'เบี้ยขยัน (รายเดือน)',
            diligence_allowance: 'เบี้ยขยัน',
            special_diligence: 'เบี้ยขยันพิเศษ',
            special_allowance: 'เงินพิเศษ',
            cost_of_living: 'ค่าครองชีพ',
            living_allowance: 'ค่าครองชีพ',
            car_allowance: 'ค่ารถ',
            shift_allowance: 'ค่ากะ',
            frozen_allowance : 'FROZEN',

            // โบนัส/อื่นๆ
            bonus: 'โบนัส',
            incentive: 'อินเซนทีฟ',
            other_income: 'รายได้อื่นๆ',

            // ค่ากะจาก tb_payroll_data
            shift_a_26: 'ค่ากะเช้า A',
            shift_b_45: 'ค่ากะบ่าย B',
            shift_c_90: 'ค่ากะบ่าย C',
            shift_d_49: 'ค่ากะบ่าย D',
            shift_n_113: 'ค่ากะบ่าย N',
            shift_dn_tn_ac_amount: 'ค่ากะ D/N/TN/AC',
            shift_tab_bc_am_amount: 'ค่ากะ T/AB/BC/AM',

            // ===== หัก =====
            deduct_ss: 'ประกันสังคม',
            social_security: 'ประกันสังคม',
            deduct_student_loan: 'กยศ.',
            student_loan: 'กยศ.',
            deduct_advance: 'เบิกล่วงหน้า',
            advance_payment: 'เบิกล่วงหน้า',
            deduct_uniform: 'หักชุดยูนิฟอร์ม',
            deduct_legal: 'หักทางกฎหมาย',
            deduct_withholding_tax: 'ภาษีหัก ณ ที่จ่าย',
            withholding_tax: 'ภาษีหัก ณ ที่จ่าย',
            tax: 'ภาษี',
            other_deduction: 'หักอื่นๆ'
        };

        const qtyMap = {
            work_days_amount: ['work_days','workday'],
            workdays_amount: ['work_days','workday'],
            ot_1_amount: ['ot_1_hours','ot1_hours'],
            ot1_amount: ['ot_1_hours','ot1_hours'],
            ot_1_5_amount: ['ot_1_5_hours','ot15_hours'],
            ot15_amount: ['ot_1_5_hours','ot15_hours'],
            ot_2_amount: ['ot_2_hours'],
            ot_3_amount: ['ot_3_hours'],
            tradition_amount: ['tradition_days','holiday_days'],
            holiday_amount: ['holiday_days']
        };

        const incomeKeys = [
            'work_days_amount','workdays_amount',
            'ot_1_amount','ot1_amount','ot_1_5_amount','ot15_amount','ot_2_amount','ot_3_amount',
            'tradition_amount','holiday_amount',
            'meal_allowance','transport_allowance','driving_allowance',
            'daily_diligence','monthly_diligence','diligence_allowance','special_diligence','special_allowance',
            'cost_of_living','living_allowance',
            'car_allowance','shift_allowance','frozen_allowance',
            'bonus','incentive','other_income',

            // ค่ากะจาก tb_payroll_data
            'shift_a_26','shift_b_45','shift_c_90','shift_d_49','shift_n_113',
            'shift_dn_tn_ac_amount','shift_tab_bc_am_amount'
        ];

        const deductionKeys = [
            'deduct_ss','social_security','deduct_student_loan','student_loan',
            'deduct_advance','advance_payment','deduct_uniform','deduct_legal',
            'deduct_withholding_tax','withholding_tax','tax','other_deduction'
        ];

        function firstNonNull(obj, keys){
            for(const k of keys){
                if (Object.prototype.hasOwnProperty.call(obj, k) && obj[k] !== null && obj[k] !== '' && obj[k] !== undefined) {
                    return obj[k];
                }
            }
            return null;
        }
        function rowIfPositive(label, qty, amount){
            if(!nz(amount)) return '';
            const q = (qty!==null && qty!==undefined && qty!=='') ? qty : '-';
            const qStr = (typeof q === 'number') ? (Number.isInteger(q)? q : q.toFixed(2)) : q;
            return `<tr><td>${label}</td><td class="amount">${qStr}</td><td class="amount">${fmt(amount)}</td></tr>`;
        }

        // ====== View Modal =====
        async function openView(id, src){
            try{
                const res = await fetch(`payroll_list.php?ajax=get&src=${encodeURIComponent(src)}&id=${id}`);
                const j = await res.json();
                if(!j.success) throw new Error(j.message || 'โหลดข้อมูลไม่สำเร็จ');

                document.getElementById('viewSrcBadge').textContent = src.toUpperCase();
                const d = j.data;
                const container = document.getElementById('viewContent');
                container.innerHTML = `
                    <div class="col-md-6">
                        <div class="p-3 border rounded-3">
                            <h6 class="mb-2 text-primary"><i class="fas fa-user me-1"></i>ข้อมูลพนักงาน</h6>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">รหัสพนักงาน</div><div class="v">${safe(d.employee_code)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">ชื่อ-นามสกุล</div><div class="v">${safe(d.employee_name)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">บริษัท</div><div class="v">${safe(d.company_name)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">หน่วยงาน</div><div class="v">${safe(d.unit_name)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">แผนก</div><div class="v">${safe(d.department)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">งวด</div><div class="v">${safe(d.pay_period)} ${d.pay_period_title ? ' ('+d.pay_period_title+')' : ''}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">วันที่จ่าย</div><div class="v">${thaiDate(d.pay_date)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">เลขบัญชี</div><div class="v">${safe(d.account_number)}</div></div>
                            <div class="kv d-flex justify-content-between py-1"><div class="k">ติดต่อเจ้าหน้าที่</div><div class="v">${safe(d.employee_contact)}</div></div>
                            <div class="kv d-flex justify-content-between py-1"><div class="k">สร้างโดย</div><div class="v">${safe(d.created_by_name, '-')}</div></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="p-3 border rounded-3">
                            <h6 class="mb-2 text-success"><i class="fas fa-wallet me-1"></i>สรุปยอด</h6>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">วันทำงาน</div><div class="v">${safe(d.work_days,0)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">รายได้รวม</div><div class="v text-success">${fmt(d.total_income)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">หักรวม</div><div class="v text-danger">${fmt(d.total_deduction)}</div></div>
                            <div class="kv d-flex justify-content-between py-1"><div class="k">รับสุทธิ</div><div class="v text-primary">${fmt(d.net_pay)}</div></div>
                            <div class="kv d-flex justify-content-between py-1"><div class="k">หมายเหตุ</div><div class="v">${safe(d.remark,'-')}</div></div>
                            <div class="kv d-flex justify-content-between py-1"><div class="k">สถานะลายเซ็น</div><div class="v">${(parseInt(d.signature_status||0)===1)?'ลงนามแล้ว':'-'}</div></div>
                        </div>
                    </div>
                `;
                new bootstrap.Modal(document.getElementById('viewPayrollModal')).show();
            }catch(e){
                Swal.fire({title:'เกิดข้อผิดพลาด', text:e.message, icon:'error'});
            }
        }

        // ===== Edit Modal =====
        async function openEdit(id, src){
            try{
                const res = await fetch(`payroll_list.php?ajax=get&src=${encodeURIComponent(src)}&id=${id}`);
                const j = await res.json();
                if(!j.success) throw new Error(j.message || 'โหลดข้อมูลไม่สำเร็จ');

                document.getElementById('editSrcBadge').textContent = src.toUpperCase();
                document.getElementById('editId').value  = id;
                document.getElementById('editSrc').value = src;

                const d = j.data;
                document.getElementById('editCompany').value         = d.company_name || '';
                document.getElementById('editUnit').value            = d.unit_name || '';
                document.getElementById('editDept').value            = d.department || '';
                document.getElementById('editPayPeriodTitle').value  = (d.pay_period_title && d.pay_period_title.length===10) ? d.pay_period_title : '';
                document.getElementById('editPayDate').value         = (d.pay_date && d.pay_date.length===10) ? d.pay_date : '';
                document.getElementById('editAccountNumber').value   = d.account_number || '';
                document.getElementById('editContact').value         = d.employee_contact || '';
                document.getElementById('editRemark').value          = d.remark || '';
                document.getElementById('editSign').checked          = parseInt(d.signature_status||0)===1;

                new bootstrap.Modal(document.getElementById('editPayrollModal')).show();
            }catch(e){
                Swal.fire({title:'เกิดข้อผิดพลาด', text:e.message, icon:'error'});
            }
        }

        document.getElementById('editForm').addEventListener('submit', async (e)=>{
            e.preventDefault();
            const payload = {
                id: parseInt(document.getElementById('editId').value,10),
                src: document.getElementById('editSrc').value,
                company_name: document.getElementById('editCompany').value.trim(),
                unit_name: document.getElementById('editUnit').value.trim(),
                department: document.getElementById('editDept').value.trim(),
                pay_period_title: document.getElementById('editPayPeriodTitle').value || null,
                pay_date: document.getElementById('editPayDate').value || null,
                account_number: document.getElementById('editAccountNumber').value.trim(),
                employee_contact: document.getElementById('editContact').value.trim(),
                remark: document.getElementById('editRemark').value.trim(),
                signature_status: document.getElementById('editSign').checked ? 1 : 0
            };

            try{
                const res = await fetch(`payroll_list.php?ajax=update&src=${encodeURIComponent(payload.src)}`, {
                    method: 'POST',
                    headers: {'Content-Type':'application/json'},
                    body: JSON.stringify(payload)
                });
                const j = await res.json();
                if(!j.success) throw new Error(j.message || 'อัปเดตไม่สำเร็จ');

                Swal.fire({title:'สำเร็จ', text:'บันทึกข้อมูลเรียบร้อย', icon:'success'});
                bootstrap.Modal.getInstance(document.getElementById('editPayrollModal')).hide();
                setTimeout(()=> location.reload(), 800);
            }catch(err){
                Swal.fire({title:'เกิดข้อผิดพลาด', text:err.message, icon:'error'});
            }
        });

        // ===== ฟังก์ชันสลิป =====
        function numberToThaiTextSimple(amount){
            const n = parseFloat(amount||0);
            const baht = Math.floor(n);
            const satang = Math.round((n - baht) * 100);
            return satang>0 ? (baht.toLocaleString('th-TH')+' บาท '+satang+' สตางค์') : (baht.toLocaleString('th-TH')+' บาทถ้วน');
        }

        function renderSlipHTML(d){
            let incomeRows = '';
            let deductionRows = '';
            let totalIncome = parseFloat(d.total_income ?? 0) || 0;
            let totalDed = parseFloat(d.total_deduction ?? 0) || 0;

            const dynamicIncome = [];
            for (const key in d){
                if(!d.hasOwnProperty(key)) continue;
                if(key.endsWith('_allowance') && !incomeKeys.includes(key)){
                    dynamicIncome.push(key);
                }
            }

            [...incomeKeys, ...dynamicIncome].forEach(k=>{
                const amount = parseFloat(d[k] ?? 0) || 0;
                if(!nz(amount)) return;
                let qty = null;
                if(qtyMap[k]){
                    qty = firstNonNull(d, qtyMap[k]);
                    if(qty !== null && !isNaN(qty)) qty = parseFloat(qty);
                }
                const label = labelMap[k] || k.replaceAll('_',' ');
                incomeRows += rowIfPositive(label, qty, amount);
            });

            if(!nz(totalIncome)){
                totalIncome = 0;
                [...incomeKeys, ...dynamicIncome].forEach(k=>{
                    const v = parseFloat(d[k] ?? 0) || 0;
                    if(nz(v)) totalIncome += v;
                });
            }

            const dynamicDeduction = [];
            for (const key in d){
                if(!d.hasOwnProperty(key)) continue;
                if(key.startsWith('deduct_') && !deductionKeys.includes(key)){
                    dynamicDeduction.push(key);
                }
            }

            [...deductionKeys, ...dynamicDeduction].forEach(k=>{
                const amount = parseFloat(d[k] ?? 0) || 0;
                if(!nz(amount)) return;
                const label = labelMap[k] || k.replaceAll('_',' ');
                deductionRows += `<tr><td>${label}</td><td class="amount">${fmt(amount)}</td></tr>`;
            });

            if(!nz(totalDed)){
                totalDed = 0;
                [...deductionKeys, ...dynamicDeduction].forEach(k=>{
                    const v = parseFloat(d[k] ?? 0) || 0;
                    if(nz(v)) totalDed += v;
                });
            }

            const netPay = nz(d.net_pay) ? parseFloat(d.net_pay) : (totalIncome - totalDed);

            return `
                <div class="slip-header">
                    <img src="../assets/img/logo.png" alt="" style="width:70px;height:auto;" onerror="this.style.display='none'">
                    <div class="company-name">${safe(d.company_name,'S.T.M. PRO SERVICE CO.,LTD.')}</div>
                    <div class="unit-name">${safe(d.unit_name,'')}</div>
                    <div class="slip-title">ใบจ่ายเงินเดือน / PAYSLIP</div>
                </div>

                <div class="slip-info">
                    <div>
                        <div class="info-row"><div>รหัสพนักงาน</div><div><strong>${safe(d.employee_code)}</strong></div></div>
                        <div class="info-row"><div>ชื่อ-นามสกุล</div><div>${safe(d.employee_name)}</div></div>
                        <div class="info-row"><div>แผนก</div><div>${safe(d.department,'-')}</div></div>
                    </div>
                    <div>
                        <div class="info-row"><div>งวดเงินเดือน</div><div>${safe(d.pay_period,'-')}</div></div>
                        <div class="info-row"><div>วันที่จ่าย</div><div>${safe(d.pay_date ? thaiDate(d.pay_date) : '-', '-')}</div></div>
                        <div class="info-row"><div>เลขบัญชี</div><div>${safe(d.account_number,'-')}</div></div>
                    </div>
                </div>

                <table class="slip-table">
                    <thead>
                        <tr><th colspan="3" class="section-head">รายได้ (INCOME)</th></tr>
                        <tr><th style="width:50%;">รายการ</th><th style="width:20%;text-align:center;">จำนวน</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
                    </thead>
                    <tbody>
                        ${incomeRows || `<tr><td colspan="3" class="text-center text-muted">ไม่มีรายการรายได้ที่มากกว่า 0</td></tr>`}
                        <tr style="background:#e3f2fd;font-weight:700;"><td>รวมรายได้ทั้งหมด</td><td class="amount">-</td><td class="amount">${fmt(totalIncome)}</td></tr>
                    </tbody>
                </table>

                <table class="slip-table">
                    <thead>
                        <tr><th colspan="2" class="section-head">รายการหัก (DEDUCTION)</th></tr>
                        <tr><th style="width:70%;">รายการ</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
                    </thead>
                    <tbody>
                        ${deductionRows || `<tr><td>ไม่มีรายการหัก</td><td class="amount">0.00</td></tr>`}
                        <tr style="background:#ffebee;font-weight:700;"><td>รวมรายการหัก</td><td class="amount">${fmt(totalDed)}</td></tr>
                    </tbody>
                </table>

                <div class="summary-box">
                    <div class="summary-row"><div>รวมรายได้ทั้งหมด</div><div class="amount">${fmt(totalIncome)} บาท</div></div>
                    <div class="summary-row"><div>หัก รวมรายการหัก</div><div class="amount">${fmt(totalDed)} บาท</div></div>
                    <div class="summary-row"><div>คงเหลือรับสุทธิ</div><div class="amount" style="color:#28a745;">${fmt(netPay)} บาท</div></div>
                </div>

                <div class="amount-words">จำนวนเงิน (ตัวอักษร): ${numberToThaiTextSimple(netPay)}</div>
                ${d.employee_contact ? `<div class="contact-box"><strong>ติดต่อเจ้าหน้าที่ ${d.employee_contact}</strong></div>` : ``}
                <div style="text-align:center;color:#888;font-size:11px;margin-top:6px;">*** สลิปนี้ออกโดยระบบอัตโนมัติ ***</div>
            `;
        }

        async function openSlip(id, src){
            try{
                const res = await fetch(`payroll_list.php?ajax=get&src=${encodeURIComponent(src)}&id=${id}`);
                const j = await res.json();
                if(!j.success) throw new Error(j.message || 'โหลดข้อมูลไม่สำเร็จ');
                const d = j.data;
                document.getElementById('slipSrcBadge').textContent = src.toUpperCase();
                document.getElementById('slipContent').innerHTML = renderSlipHTML(d);

                document.getElementById('slipContent').dataset.emp = `${safe(d.employee_code,'')}-${(safe(d.employee_name,'')).replace(/\s+/g,'')}`;
                document.getElementById('slipContent').dataset.period = safe(d.pay_period,'');
                new bootstrap.Modal(document.getElementById('slipModal')).show();
            }catch(e){
                Swal.fire({title:'เกิดข้อผิดพลาด', text:e.message, icon:'error'});
            }
        }

        // Download PDF
        document.getElementById('btnPdfSlip').addEventListener('click', ()=>{
            const el = document.getElementById('slipContent');
            const emp   = el.dataset.emp || 'payslip';
            const period= el.dataset.period || new Date().toISOString().slice(0,7);
            const filename = `${emp}_${period}.pdf`;

            const opt = {
                margin:       [8,8,8,8],
                filename,
                image:        { type: 'jpeg', quality: 0.98 },
                html2canvas:  { scale: 2, useCORS: true },
                jsPDF:        { unit: 'mm', format: 'a4', orientation: 'portrait' },
                pagebreak:    { mode: ['css','legacy'] }
            };
            html2pdf().set(opt).from(el).save();
        });

        // ===== Delete (AJAX) =====
        let deleteCtx = {id: null, src: 'lotus'};
        function confirmDelete(id, src){
            deleteCtx = {id, src};
            const modal = new bootstrap.Modal(document.getElementById('deleteModal'));
            modal.show();
        }
        document.getElementById('deleteConfirmBtn').addEventListener('click', async ()=>{
            try{
                const res = await fetch('payroll_list.php?ajax=delete', {
                    method: 'POST',
                    headers: {'Content-Type':'application/json'},
                    body: JSON.stringify(deleteCtx)
                });
                const j = await res.json();
                if(!j.success) throw new Error(j.message || 'ลบไม่สำเร็จ');
                bootstrap.Modal.getInstance(document.getElementById('deleteModal')).hide();
                Swal.fire({title:'สำเร็จ', text:'ลบข้อมูลเรียบร้อย', icon:'success'});
                setTimeout(()=> location.reload(), 700);
            }catch(e){
                Swal.fire({title:'เกิดข้อผิดพลาด', text:e.message, icon:'error'});
            }
        });

        // ===== Bind action buttons =====
        document.addEventListener('click', (e)=>{
            const t = e.target.closest('.js-view, .js-edit, .js-slip, .js-del');
            if(!t) return;
            const id = parseInt(t.dataset.id, 10);
            const src = t.dataset.src || 'lotus';
            if (t.classList.contains('js-view'))  { e.preventDefault(); openView(id, src); }
            if (t.classList.contains('js-edit'))  { e.preventDefault(); openEdit(id, src); }
            if (t.classList.contains('js-slip'))  { e.preventDefault(); openSlip(id, src); }
            if (t.classList.contains('js-del'))   { e.preventDefault(); confirmDelete(id, src); }
        });

        // Auto-submit filter + UX hover
        document.addEventListener('DOMContentLoaded', ()=>{
            document.querySelectorAll('select[name="pay_period"],select[name="company"],select[name="unit"],select[name="department"]').forEach(sel=>{
                sel.addEventListener('change', ()=> sel.form.submit());
            });

            const actionButtons = document.querySelectorAll('.btn-action');
            actionButtons.forEach(btn=>{
                btn.addEventListener('mouseenter', ()=> btn.style.transform='translateY(-2px) scale(1.05)');
                btn.addEventListener('mouseleave', ()=> btn.style.transform='translateY(0) scale(1)');
            });
        });
    </script>


<?php
// เปิดทัวร์เมื่อมีพารามิเตอร์ ?tour=list
$shouldStartTour = isset($_GET['tour']) && $_GET['tour'] === 'list';
if ($shouldStartTour):
?>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intro.js@7/minified/introjs.min.css">
  <script src="https://cdn.jsdelivr.net/npm/intro.js@7/minified/intro.min.js" defer></script>
  <script src="js/tours/payroll_list.tour.js?v=1" defer></script>
<?php endif; ?>

</body>
</html>
