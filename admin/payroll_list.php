<?php
session_start();
require_once '../config/connect.php';
require_once '../function/fx_logs.php'; // สำหรับบันทึกกิจกรรม visit page

/* ===== Helpers: safe DB fetchers (define only if not already defined) ===== */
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

/* ===== Login check ===== */
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header('Location: ../view/login.php');
    exit;
}

/* ===== Permission context ===== */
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
    // map src -> table
    $table = ($src === 'hitachi') ? 'tb_payroll_hitachi' : (($src === 'minebea') ? 'tb_payroll_minebea' : 'tb_payroll_data');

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

    // --- UPDATE quick fields (ทนทานตาม schema จริง) ---
    if ($_GET['ajax'] === 'update' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);
        if (!is_array($data)) $fail('Invalid JSON');

        $id  = (int)($data['id'] ?? 0);
        $src = isset($_GET['src']) ? trim($_GET['src']) : 'lotus';
        $table = ($src === 'hitachi') ? 'tb_payroll_hitachi' : (($src === 'minebea') ? 'tb_payroll_minebea' : 'tb_payroll_data');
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

        // ฟิลด์ที่อนุญาตให้แก้จาก UI (รวมชื่อที่ต่างกันของ minebea)
        $allowed = [
            'account_number',      // lotus/hitachi
            'bank_account_no',     // minebea
            'employee_contact',
            'remark',
            'signature_status',
            'department',          // lotus/hitachi
            'unit_name',
            'company_name',
            'pay_date',
            'pay_date_title',
            'pay_period_title'
        ];

        // ตรวจคอลัมน์จริงในตาราง
        $existingCols = [];
        $resCols = $conn->query("SHOW COLUMNS FROM {$table}");
        if ($resCols) {
            while ($c = $resCols->fetch_assoc()) {
                $existingCols[strtolower($c['Field'])] = true;
            }
            $resCols->close();
        }
        $hasUpdatedAt = isset($existingCols['updated_at']);

        // สร้าง SET เฉพาะคอลัมน์ที่มีจริง + แปลง '' เป็น NULL
        $sets  = [];
        $binds = [];
        $types = '';

        foreach ($allowed as $col) {
            if (!array_key_exists($col, $data)) continue;
            if (!isset($existingCols[strtolower($col)])) continue;

            if ($col === 'signature_status') {
                $sets[] = "{$col} = ?";
                $types .= 'i';
                $binds[] = (int)$data[$col];
            } else {
                $sets[] = "{$col} = NULLIF(?, '')";
                $types .= 's';
                $binds[] = (string)($data[$col] ?? '');
            }
        }

        if (empty($sets)) $fail('ไม่มีฟิลด์ให้อัปเดต');

        if ($hasUpdatedAt) {
            $sets[] = "updated_at = NOW()";
        }

        try {
            $sql  = "UPDATE {$table} SET ".implode(', ', $sets)." WHERE id = ?";
            $stmt = $conn->prepare($sql);
            if (!$stmt) $fail('Prepare failed: '.$conn->error);

            $types .= 'i';
            $binds[] = $id;

            $stmt->bind_param($types, ...$binds);
            if (!$stmt->execute()) {
                error_log("UPDATE failed SQL: {$sql}");
                error_log("UPDATE failed types: {$types}");
                error_log("UPDATE failed msg: ".$stmt->error);
                $fail('อัปเดตไม่สำเร็จ: '.$stmt->error, 500);
            }
            $ok(['message' => 'อัปเดตสำเร็จ']);
        } catch (Throwable $e) {
            error_log("AJAX update error: ".$e->getMessage());
            $fail('เกิดข้อผิดพลาดขณะอัปเดตข้อมูล', 500);
        } finally {
            if (isset($stmt)) $stmt->close();
            $conn->close();
        }
    }

    // --- DELETE row (เดี่ยว) ---
    if ($_GET['ajax'] === 'delete' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);
        if (!is_array($data)) $fail('Invalid JSON');

        $id  = (int)($data['id'] ?? 0);
        $src = (string)($data['src'] ?? 'lotus');
        $table = ($src === 'hitachi') ? 'tb_payroll_hitachi' : (($src === 'minebea') ? 'tb_payroll_minebea' : 'tb_payroll_data');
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

    // --- BULK DELETE rows (ลบหลายรายการ ข้ามตารางได้) ---
    if ($_GET['ajax'] === 'bulk_delete' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['items']) || !is_array($data['items'])) {
            $fail('Invalid JSON');
        }

        $items = $data['items'];
        $deleted = 0;

        try {
            foreach ($items as $it) {
                $id  = (int)($it['id'] ?? 0);
                $src = (string)($it['src'] ?? 'lotus');
                $table = ($src === 'hitachi') ? 'tb_payroll_hitachi' : (($src === 'minebea') ? 'tb_payroll_minebea' : 'tb_payroll_data');
                if ($id <= 0) continue;

                // permission check
                if (!in_array($current_user_type, $adminTypes, true)) {
                    $chk = $conn->prepare("SELECT created_by FROM {$table} WHERE id = ?");
                    if (!$chk) continue;
                    $chk->bind_param('i', $id);
                    $chk->execute();
                    $rs = $chk->get_result();
                    $rowChk = $rs->fetch_assoc();
                    $chk->close();
                    if (!$rowChk || (int)$rowChk['created_by'] !== $current_user_id) {
                        continue; // ข้ามรายการที่ไม่มีสิทธิ์
                    }
                }

                $stmt = $conn->prepare("DELETE FROM {$table} WHERE id = ?");
                if (!$stmt) continue;
                $stmt->bind_param('i', $id);
                if ($stmt->execute() && $stmt->affected_rows > 0) {
                    $deleted++;
                }
                $stmt->close();
            }

            $ok(['message' => 'ลบข้อมูลสำเร็จ', 'deleted' => $deleted]);
        } catch (Throwable $e) {
            error_log("AJAX bulk_delete error: ".$e->getMessage());
            $fail('เกิดข้อผิดพลาดขณะลบข้อมูลแบบหลายรายการ', 500);
        } finally {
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

// ===== builder: WHERE (รองรับตารางที่ไม่มี department โดยส่ง $departmentColumn = null) =====
function build_where_with_alias($alias, $search, $pay_period, $company, $unit, $department, $restrictCreatedBy = null, $departmentColumn = 'department') {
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
    if ($department !== '' && $departmentColumn) {
        $where[]  = "{$alias}.{$departmentColumn} LIKE ?";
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

list($where_sql_d, $params_d) = build_where_with_alias('d', $search, $pay_period, $company, $unit, $department, $restrictCreatedBy, 'department');  // lotus
list($where_sql_h, $params_h) = build_where_with_alias('h', $search, $pay_period, $company, $unit, $department, $restrictCreatedBy, 'department');  // hitachi
list($where_sql_m, $params_m) = build_where_with_alias('m', $search, $pay_period, $company, $unit, $department, $restrictCreatedBy, null);          // minebea ไม่มี department

// ===== แบ่งหน้า =====
$records_per_page = 20;
$page   = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $records_per_page;

// ===== COUNT (รวม 3 ตาราง) =====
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

        UNION ALL

        SELECT m.id
        FROM tb_payroll_minebea m
        {$where_sql_m}
    ) x
";
$params_count = array_merge($params_d, $params_h, $params_m);

try {
    $count_row     = fetchOne($count_sql, $params_count);
    $total_records = $count_row ? (int)$count_row['total'] : 0;
} catch (Exception $e) {
    error_log('Count query error: '.$e->getMessage());
    $total_records = 0;
}
$total_pages = ($total_records > 0) ? (int)ceil($total_records / $records_per_page) : 1;

// ===== LIST (รวม 3 ตาราง) + JOIN ผู้สร้าง =====
$data_sql = "
    SELECT *
    FROM (
        SELECT
            'lotus'   AS source,
            d.id, d.employee_code, d.employee_name, d.company_name, d.unit_name, d.department,
            d.pay_period,  d.work_days, d.total_income, d.total_deduction, d.net_pay,
            d.created_by,
            CONCAT_WS(' ', u.user_firstname, u.user_lastname) AS created_by_name
        FROM tb_payroll_data d
        LEFT JOIN tb_user u ON u.user_id = d.created_by
        {$where_sql_d}

        UNION ALL

        SELECT
            'hitachi' AS source,
            h.id, h.employee_code, h.employee_name, h.company_name, h.unit_name, h.department,
            h.pay_period,  h.work_days, h.total_income, h.total_deduction, h.net_pay,
            h.created_by,
            CONCAT_WS(' ', uu.user_firstname, uu.user_lastname) AS created_by_name
        FROM tb_payroll_hitachi h
        LEFT JOIN tb_user uu ON uu.user_id = h.created_by
        {$where_sql_h}

        UNION ALL

        SELECT
            'minebea' AS source,
            m.id, m.employee_code, m.employee_name, m.company_name, m.unit_name,
            NULL AS department,
            m.pay_period,
            m.work_days,
            /* ชื่อคอลัมน์ต่างกัน -> map เป็นชื่อกลาง */
            m.total_earnings  AS total_income,
            m.total_deductions AS total_deduction,
            m.net_pay,
            m.created_by,
            CONCAT_WS(' ', u3.user_firstname, u3.user_lastname) AS created_by_name
        FROM tb_payroll_minebea m
        LEFT JOIN tb_user u3 ON u3.user_id = m.created_by
        {$where_sql_m}
    ) u
    ORDER BY u.pay_period DESC, u.employee_code ASC
    LIMIT {$records_per_page} OFFSET {$offset}
";
$params_list = array_merge($params_d, $params_h, $params_m);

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
        UNION
        SELECT DISTINCT pay_period FROM tb_payroll_minebea WHERE pay_period IS NOT NULL
    ) p
    ORDER BY pay_period DESC
";
try { $pay_periods = fetchAll($period_sql); } catch (Exception $e) { $pay_periods = []; }

$company_sql = "
    SELECT company_name FROM (
        SELECT DISTINCT company_name FROM tb_payroll_data    WHERE company_name IS NOT NULL AND company_name <> ''
        UNION
        SELECT DISTINCT company_name FROM tb_payroll_hitachi WHERE company_name IS NOT NULL AND company_name <> ''
        UNION
        SELECT DISTINCT company_name FROM tb_payroll_minebea WHERE company_name IS NOT NULL AND company_name <> ''
    ) c
    ORDER BY company_name ASC
";
try { $companies = fetchAll($company_sql); } catch (Exception $e) { $companies = []; }

$unit_sql = "
    SELECT unit_name FROM (
        SELECT DISTINCT unit_name FROM tb_payroll_data    WHERE unit_name IS NOT NULL AND unit_name <> ''
        UNION
        SELECT DISTINCT unit_name FROM tb_payroll_hitachi WHERE unit_name IS NOT NULL AND unit_name <> ''
        UNION
        SELECT DISTINCT unit_name FROM tb_payroll_minebea WHERE unit_name IS NOT NULL AND unit_name <> ''
    ) u
    ORDER BY unit_name ASC
";
try { $units = fetchAll($unit_sql); } catch (Exception $e) { $units = []; }

$dept_sql = "
    SELECT department FROM (
        SELECT DISTINCT department FROM tb_payroll_data    WHERE department IS NOT NULL AND department <> ''
        UNION
        SELECT DISTINCT department FROM tb_payroll_hitachi WHERE department IS NOT NULL AND department <> ''
        /* minebea ไม่มี department ข้ามได้ */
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
        .slip-table { width:100%; border-collapse:collapse; font-size:12px; margin-bottom:8px; page-break-inside:auto; }
        .slip-table th { background:#333; color:#fff; padding:6px 8px; text-align:left; }
        .slip-table td { padding:6px 8px; border-bottom:1px solid #eee; }
        .slip-table tr { page-break-inside:avoid; page-break-after:auto; }
        .section-head { text-align:center; background:#ff3333; color:#fff; font-weight:700; }
        .amount { text-align:right; font-weight:600; }
        .summary-box { background:#f0f8ff; border:2px solid #0d6efd; border-radius:8px; padding:10px; }
        .summary-row { display:flex; justify-content:space-between; padding:4px 0; border-bottom:1px solid #dee2e6; font-size:12px; }
        .summary-row:last-child { border-bottom:none; font-weight:700; color:#0d6efd; }
        .amount-words { background:#fff3cd; border:1px solid #ffeaa7; border-radius:6px; padding:6px; text-align:center; margin:8px 0; font-size:12px; font-weight:600; }
        .contact-box { background:#f8f9fa; border:1px solid #dee2e6; border-radius:6px; padding:6px; text-align:center; font-size:11px; color:#666; }

        /* NEW: bulk toolbar (ลอยซ้าย) */
        .bulk-toolbar{
          left: 12px;
          top: calc(var(--topbar-height) + 16px);
          z-index: 1100;
          background: #fff;
          border: 1px solid #e9ecef;
          border-radius: 12px;
          padding: 10px 12px;
          min-width: 160px;
        }
        @media (max-width: 992px){
          .bulk-toolbar{ left: 8px; top: auto; bottom: 16px; }
        }

        @media (max-width: 768px) {
            .main-content { margin-left: 0; padding: 1rem; }
            .slip-info { grid-template-columns:1fr; }
            .topbar { padding: 0 1rem; }
            .topbar .search-box { display: none; }
            .user-info { display: none; }
        }

        /* manual page-break helper */
        .page-break { page-break-before: always; }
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
        add_activity_log($conn, [
            'action'      => 'visit_page',
            'entity_type' => 'payroll_list',
            'entity_id'   => null,
            'details'     => $visit_details
        ]);
    } catch (Throwable $e) {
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

        <!-- แถบปุ่ม BULK ACTION (ซ่อนจนกว่าจะมีรายการถูกเลือก) -->
        <div id="bulkToolbar" class="bulk-toolbar shadow" style="display:none;">
          <div class="d-flex align-items-center gap-2">
            <span class="badge bg-danger" id="bulkCount">0</span>
            <span class="fw-semibold">รายการที่เลือก</span>
          </div>
          <div class="mt-2 d-grid gap-2">
            <button id="btnBulkDelete" class="btn btn-danger btn-sm">
              <i class="fas fa-trash me-1"></i> ลบที่เลือก
            </button>
            <!-- ปุ่มอื่น ๆ เพิ่มภายหลังได้ -->
          </div>
        </div>

        <!-- ตารางข้อมูล -->
        <div class="data-table-card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped table-hover mb-0">
                        <thead>
                            <tr>
                                <!-- NEW: select-all -->
                                <th class="text-center" style="width:40px;">
                                  <input type="checkbox" id="chkAll">
                                </th>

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
                                    $period_display =  $row['pay_period'];
                                ?>
                                <tr>
                                    <!-- NEW: per-row checkbox -->
                                    <td class="text-center">
                                        <input type="checkbox"
                                               class="rowChk"
                                               data-id="<?php echo (int)$row['id'];?>"
                                               data-src="<?php echo htmlspecialchars($src);?>">
                                    </td>

                                    <td class="text-center"><?php echo $no++; ?></td>
                                    <td><strong class="text-primary"><?php echo htmlspecialchars($row['employee_code']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($row['employee_name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['company_name'] ?? ''); ?></td>
                                    <td>
                                        <span class="badge bg-secondary text-white">
                                            <?php echo htmlspecialchars($row['unit_name'] ?? ''); ?>
                                            <?php if ($src === 'hitachi'): ?>
                                                <small class="ms-1 badge bg-dark">HITACHI</small>
                                            <?php elseif ($src === 'minebea'): ?>
                                                <small class="ms-1 badge bg-info text-dark">MID</small>
                                            <?php endif; ?>
                                        </span>
                                    </td>
                                    <td><span class="badge bg-light text-dark"><?php echo htmlspecialchars($row['department'] ?? ''); ?></span></td>
                                    <td class="text-center"><strong><?php echo htmlspecialchars($period_display ?? ''); ?></strong></td>
                                    <td class="text-center"><?php echo number_format((float)($row['work_days'] ?? 0)); ?></td>
                                    <td class="text-end text-success"><strong><?php echo number_format((float)($row['total_income'] ?? 0), 2); ?></strong></td>
                                    <td class="text-end text-danger"><?php echo number_format((float)($row['total_deduction'] ?? 0), 2); ?></td>
                                    <td class="text-end"><strong class="text-primary"><?php
                                        // net_pay ของ minebea เป็น varchar ให้ cast แสดงผล
                                        echo number_format((float)($row['net_pay'] ?? 0), 2);
                                    ?></strong></td>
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
                                <tr><td colspan="14" class="py-5 text-center text-muted"><i class="fas fa-inbox fa-2x mb-2"></i><div>ไม่พบข้อมูลตามเงื่อนไข</div></td></tr>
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
    <div class="modal fade" id="viewPayrollModal" tabindex="-1">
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
    <div class="modal fade" id="editPayrollModal" tabindex="-1">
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
                                <input type="text" class="form-control" id="editPayPeriodTitle" placeholder="ข้อความหัวงวด (ถ้ามี)">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">วันที่จ่าย (pay_date)</label>
                                <input type="date" class="form-control" id="editPayDate">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">เลขบัญชี</label>
                                <input type="text" class="form-control" id="editAccountNumber" placeholder="เช่น 1234567890">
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
    <div class="modal fade" id="slipModal" tabindex="-1">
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
    <div class="modal fade" id="deleteModal" tabindex="-1">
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
        function fmt(n){
            // แค่ฟอร์แมตแสดงผล ไม่คำนวณใหม่
            if (n===null || n===undefined || n==='') return '0.00';
            const s = String(n).replace(/,/g,'').trim();
            const v = parseFloat(s);
            if (isNaN(v)) return String(n);
            return v.toLocaleString('th-TH', {minimumFractionDigits:2, maximumFractionDigits:2});
        }
        function safe(v, d='-'){ return (v===null||v===undefined||v==='') ? d : v; }
        function thaiDate(iso){
            if(!iso) return '-';
            const d = new Date(iso);
            if (isNaN(d)) return iso;
            const thMonths = ['มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
            return d.getDate() + ' ' + thMonths[d.getMonth()] + ' ' + (d.getFullYear()+543);
        }
        function isZeroLike(v){
            if (v===null || v===undefined) return true;
            const s = String(v).replace(/,/g,'').trim();
            if (s==='') return true;                // ว่าง = ซ่อน
            if (s==='0' || s==='0.0' || s==='0.00' || s==='-0.00' || s==='-0' ) return true;
            const num = Number(s);
            return (!isFinite(num) ? false : Math.abs(num) === 0);
        }
        function numberToThaiTextSimple(amount){
            // แปลงเฉพาะเพื่อแสดงคำอ่าน ไม่คำนวณรวม
            const s = String(amount ?? '0').replace(/,/g,'');
            const n = parseFloat(s || 0) || 0;
            const baht = Math.floor(n);
            const satang = Math.round((n - baht) * 100);
            return satang>0 ? (baht.toLocaleString('th-TH')+' บาท '+satang+' สตางค์') : (baht.toLocaleString('th-TH')+' บาทถ้วน');
        }
        // แปลง "2025/11/01 - 2025/11/30" หรือ "2025-11-01 - 2025-11-30" เป็น "1 พฤศจิกายน 2568 - 30 พฤศจิกายน 2568"
        function formatPayPeriodThai(periodStr){
            if(!periodStr) return '';
            const parts = String(periodStr).split('-');
            if(parts.length < 2) return periodStr;

            function parseYMD(dstr){
                // รับได้ทั้ง "YYYY/MM/DD" และ "YYYY-MM-DD"
                const s = dstr.trim().replace(/\//g,'-');
                const m = s.match(/^(\d{4})-(\d{2})-(\d{2})$/);
                if(!m) return null;
                const y = parseInt(m[1],10), mo = parseInt(m[2],10), d = parseInt(m[3],10);
                if(isNaN(y)||isNaN(mo)||isNaN(d)) return null;
                return { y, mo, d };
            }

            const thMonths = ['มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];

            const left  = parseYMD(parts[0]);
            const right = parseYMD(parts[1]);
            if(!left || !right) return periodStr;

            const leftStr  = `${left.d} ${thMonths[left.mo-1]} ${left.y + 543}`;
            const rightStr = `${right.d} ${thMonths[right.mo-1]} ${right.y + 543}`;
            return `${leftStr} - ${rightStr}`;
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
                const acc = d.account_number || d.bank_account_no || '-';
                container.innerHTML = `
                    <div class="col-md-6">
                        <div class="p-3 border rounded-3">
                            <h6 class="mb-2 text-primary"><i class="fas fa-user me-1"></i>ข้อมูลพนักงาน</h6>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">รหัสพนักงาน</div><div class="v">${safe(d.employee_code)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">ชื่อ-นามสกุล</div><div class="v">${safe(d.employee_name)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">บริษัท</div><div class="v">${safe(d.company_name)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">หน่วยงาน</div><div class="v">${safe(d.unit_name)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">แผนก</div><div class="v">${safe(d.department)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">งวด</div><div class="v">${safe(d.pay_period)} </div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">วันที่จ่าย</div><div class="v">${thaiDate(d.pay_date)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">เลขบัญชี</div><div class="v">${safe(acc)}</div></div>
                            <div class="kv d-flex justify-content-between py-1"><div class="k">สร้างโดย</div><div class="v">${safe(d.created_by_name, '-')}</div></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="p-3 border rounded-3">
                            <h6 class="mb-2 text-success"><i class="fas fa-wallet me-1"></i>สรุปยอด</h6>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">วันทำงาน</div><div class="v">${safe(d.work_days,0)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">รายได้รวม</div><div class="v text-success">${fmt(d.total_income || d.total_earnings)}</div></div>
                            <div class="kv d-flex justify-content-between border-bottom py-1"><div class="k">หักรวม</div><div class="v text-danger">${fmt(d.total_deduction || d.total_deductions)}</div></div>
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
                document.getElementById('editPayDate').value         = (d.pay_date && d.pay_date.length===10) ? d.pay_date : '';
                document.getElementById('editAccountNumber').value   = d.account_number || d.bank_account_no || '';
                document.getElementById('editContact').value         = d.employee_contact || '';
                document.getElementById('editRemark').value          = d.remark || '';
                document.getElementById('editSign').checked          = parseInt(d.signature_status||0)===1;
                document.getElementById('editPayPeriodTitle').value  = d.pay_period_title || '';
                new bootstrap.Modal(document.getElementById('editPayrollModal')).show();
            }catch(e){
                Swal.fire({title:'เกิดข้อผิดพลาด', text:e.message, icon:'error'});
            }
        }

        document.getElementById('editForm').addEventListener('submit', async (e)=>{
            e.preventDefault();
            const srcVal = document.getElementById('editSrc').value;
            const basePayload = {
                id: parseInt(document.getElementById('editId').value,10),
                src: srcVal,
                company_name: document.getElementById('editCompany').value.trim(),
                unit_name: document.getElementById('editUnit').value.trim(),
                department: document.getElementById('editDept').value.trim(),
                pay_period_title: document.getElementById('editPayPeriodTitle').value.trim(),
                pay_date: document.getElementById('editPayDate').value || null,
                account_number: document.getElementById('editAccountNumber').value.trim(),
                employee_contact: document.getElementById('editContact').value.trim(),
                remark: document.getElementById('editRemark').value.trim(),
                signature_status: document.getElementById('editSign').checked ? 1 : 0
            };

            // สำหรับ minebea ต้องส่ง bank_account_no ด้วย (ชื่อคอลัมน์ต่างกัน)
            if ((srcVal||'').toLowerCase()==='minebea') {
                basePayload.bank_account_no = basePayload.account_number;
            }

            try{
                const res = await fetch(`payroll_list.php?ajax=update&src=${encodeURIComponent(basePayload.src)}`, {
                    method: 'POST',
                    headers: {'Content-Type':'application/json'},
                    body: JSON.stringify(basePayload)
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
        function renderSlipHeader(d){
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
                        <div class="info-row"><div>วันเริ่มงาน</div><div>${d.start_date ? thaiDate(d.start_date) : (d.start_work_date ? thaiDate(d.start_work_date) : '-')}</div></div>
                        <div class="info-row"><div>แผนก</div><div>${safe(d.department,'-')}</div></div>
                    </div>
                    <div>
                        <div class="info-row"><div>งวดเงินเดือน</div><div>${formatPayPeriodThai(d.pay_period) || safe(d.pay_period,'-')}</div></div>
                        <div class="info-row"><div>วันที่จ่าย</div><div>${d.pay_date ? thaiDate(d.pay_date) : '-'}</div></div>
                        <div class="info-row"><div>เลขที่บัญชี</div><div>${safe(d.account_number || d.bank_account_no,'-')}</div></div>
                    </div>
                </div>
            `;
        }

        function rowIncome(label, qty, amount){
            if (isZeroLike(amount)) return ''; // ซ่อน 0/ว่าง
            const qStr = (qty===undefined || qty===null || String(qty).trim()==='') ? '-' : qty;
            return `<tr><td>${label}</td><td class="amount">${qStr}</td><td class="amount">${fmt(amount)}</td></tr>`;
        }
        function rowDeduct(label, amount){
            if (isZeroLike(amount)) return '';
            return `<tr><td>${label}</td><td class="amount">${fmt(amount)}</td></tr>`;
        }

        // Lotus: tb_payroll_data
        function renderSlipLotus(d){
            const header = renderSlipHeader(d);
            const dailyWage = safe(d.daily_wage,'-');

            let incomeRows = '';
            incomeRows += rowIncome('ค่าแรง (วันทำงาน)',           d.work_days,                 d.work_days_amount);
            incomeRows += rowIncome('กักตัว Covid 19',             d.covid_quarantine_days,     d.covid_quarantine_amount);
            incomeRows += rowIncome('วันประเพณี',                  d.tradition_days,            d.tradition_amount);
            incomeRows += rowIncome('OT 1.0 ชม.',                  d.ot_1_hours,                d.ot_1_amount);
            incomeRows += rowIncome('OT 1.5 ชม.',                  d.ot_1_5_hours,              d.ot_1_5_amount);
            incomeRows += rowIncome('OT 2.0 ชม.',                  d.ot_2_hours,                d.ot_2_amount);
            incomeRows += rowIncome('OT 3.0 ชม.',                  d.ot_3_hours,                d.ot_3_amount);

            incomeRows += rowIncome('กะเช้า A',                    '-',                         d.shift_a_26);
            incomeRows += rowIncome('กะบ่าย B',                    '-',                         d.shift_b_45);
            incomeRows += rowIncome('กะบ่าย C',                    '-',                         d.shift_c_90);
            incomeRows += rowIncome('กะบ่าย D',                    '-',                         d.shift_d_49);
            incomeRows += rowIncome('กะกลางคืน N',                 '-',                         d.shift_n_113);
            incomeRows += rowIncome('กะ D/N/TN/AC',                 '-',                         d.shift_dn_tn_ac_amount);
            incomeRows += rowIncome('กะ T/AB/BC/AM',                '-',                         d.shift_tab_bc_am_amount);

            incomeRows += rowIncome('วันลาป่วย',                   d.sick_days,                 d.sick_amount);
            incomeRows += rowIncome('วันลาพักร้อน',                d.vacation_days,             d.vacation_amount);

            incomeRows += rowIncome('ค่าครองชีพ/วัน',             '-',                         d.cost_of_living);
            incomeRows += rowIncome('ค่าขับรถ RT',                 '-',                         d.driving_allowance);
            incomeRows += rowIncome('ค่าเบี้ยขยัน/วัน',            '-',                         d.diligence_allowance_day);
            incomeRows += rowIncome('ค่าเบี้ยขยัน/วีค',            '-',                         d.diligence_allowance_week);
            incomeRows += rowIncome('เบี้ยขยันพิเศษ',              '-',                         d.special_diligence);
            incomeRows += rowIncome('เบี้ยเลี้ยง',                 '-',                         d.allowance);
            incomeRows += rowIncome('เบี้ยขยันพิเศษช่วยเหลือ Covid 19', '-',                   d.covid_support);
            incomeRows += rowIncome('Frozen',                       '-',                         d.frozen_allowance);
            incomeRows += rowIncome('ค่าอาหาร/วัน',                '-',                         d.meal_allowance);
            incomeRows += rowIncome('ค่าเดินทาง',                  '-',                         d.transport_allowance);

            let deductRows = '';
            deductRows += rowDeduct('ประกันสังคม',  d.social_security);
            deductRows += rowDeduct('กยศ.',         d.student_loan);
            deductRows += rowDeduct('หักค่าตรวจโรค/ชุด', d.medical_checkup);
            deductRows += rowDeduct('เบิกล่วงหน้า/อื่นๆ', d.advance_payment);

            const totalIncome = d.total_income;     // ใช้ค่าจาก DB ตรงๆ
            const totalDeduct = d.total_deduction;  // ใช้ค่าจาก DB ตรงๆ
            const netPay      = d.net_pay;          // ใช้ค่าจาก DB ตรงๆ

            return `
                ${header}
                <div class="slip-info" style="margin-top:-8px; margin-bottom:8px;">
                  <div><div class="info-row"><div>ค่าแรง (บาท/วัน)</div><div>${dailyWage}</div></div></div>
                  <div><div class="info-row"><div>ผู้ติดต่อ</div><div>${safe(d.employee_contact,'-')}</div></div></div>
                </div>

                <table class="slip-table">
                  <thead>
                    <tr><th colspan="3" class="section-head">รายได้ (INCOME)</th></tr>
                    <tr><th style="width:50%;">รายการ</th><th style="width:20%;text-align:center;">จำนวน</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
                  </thead>
                  <tbody>
                    ${incomeRows || `<tr><td colspan="3" class="text-center text-muted">ไม่มีรายการรายได้</td></tr>`}
                    <tr style="background:#e3f2fd;font-weight:700;"><td>รวมรายได้ทั้งหมด</td><td class="amount">-</td><td class="amount">${fmt(totalIncome)}</td></tr>
                  </tbody>
                </table>

                <table class="slip-table">
                  <thead>
                    <tr><th colspan="2" class="section-head">รายการหัก (DEDUCTION)</th></tr>
                    <tr><th style="width:70%;">รายการ</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
                  </thead>
                  <tbody>
                    ${deductRows || `<tr><td>ไม่มีรายการหัก</td><td class="amount">0.00</td></tr>`}
                    <tr style="background:#ffebee;font-weight:700;"><td>รวมรายการหัก</td><td class="amount">${fmt(totalDeduct)}</td></tr>
                  </tbody>
                </table>

                <div class="summary-box">
                    <div class="summary-row"><div>รวมรายได้ทั้งหมด</div><div class="amount">${fmt(totalIncome)} บาท</div></div>
                    <div class="summary-row"><div>หัก รวมรายการหัก</div><div class="amount">${fmt(totalDeduct)} บาท</div></div>
                    <div class="summary-row"><div>คงเหลือรับสุทธิ</div><div class="amount" style="color:#28a745;">${fmt(netPay)} บาท</div></div>
                </div>

                <div class="amount-words">จำนวนเงิน (ตัวอักษร): ${numberToThaiTextSimple(netPay)}</div>
                ${d.employee_contact ? `<div class="contact-box"><strong>ติดต่อเจ้าหน้าที่ ${d.employee_contact}</strong></div>` : ``}
                <div style="text-align:center;color:#888;font-size:11px;margin-top:6px;">*** สลิปนี้ออกโดยระบบอัตโนมัติ ***</div>
            `;
        }

        // Hitachi: tb_payroll_hitachi
        function renderSlipHitachi(d){
            const header = renderSlipHeader(d);
            const dailyWage = safe(d.daily_wage,'-');

            let incomeRows = '';
            incomeRows += rowIncome('ค่าแรง (วันทำงาน)',          d.work_days,               d.work_days_amount);
            incomeRows += rowIncome('วันหยุดประเพณี',             d.tradition_days,          d.tradition_amount);
            incomeRows += rowIncome('ชม. วันหยุด (แปลงเป็นวัน)',  d.holiday_hours_to_days,   d.holiday_amount);
            incomeRows += rowIncome('OT 1.5 เท่า (ชม.)',          d.ot_1_5_hours,            d.ot_1_5_amount);
            incomeRows += rowIncome('OT 2 เท่า (ชม.)',            d.ot_2_hours,              d.ot_2_amount);
            incomeRows += rowIncome('OT 3 เท่า (ชม.)',            d.ot_3_hours,              d.ot_3_amount);

            incomeRows += rowIncome('ค่ากะ',                       '-',                       d.shift_allowance);
            incomeRows += rowIncome('ค่ารถ',                       '-',                       d.car_allowance);
            incomeRows += rowIncome('ค่าอาหาร',                    '-',                       d.meal_allowance);
            incomeRows += rowIncome('ค่าเดินทาง',                  '-',                       d.transport_allowance);
            incomeRows += rowIncome('เบี้ยขยันรายวัน',             '-',                       d.daily_diligence);
            incomeRows += rowIncome('เบี้ยขยันรายเดือน',           '-',                       d.monthly_diligence);
            incomeRows += rowIncome('ค่าครองชีพ',                  '-',                       d.cost_of_living);
            incomeRows += rowIncome('ค่าเสี่ยงภัย',                 '-',                       d.risk_allowance);

            incomeRows += rowIncome('วันลาป่วย',                   d.sick_days,               d.sick_amount);
            incomeRows += rowIncome('วันลาพักร้อน',                d.vacation_days,           d.vacation_amount);
            incomeRows += rowIncome('ลากิจจำเป็น',                 d.business_leave_days,     d.business_leave_amount);

            incomeRows += rowIncome('อื่นๆ',                        '-',                       d.other_income);
            incomeRows += rowIncome('ค่าคลอด',                      '-',                       d.maternity_fee);
            incomeRows += rowIncome('โบนัส',                        '-',                       d.bonus_amount);
            incomeRows += rowIncome('จ่ายค่าแรง 75% (วัน)',        d.pay75_days,              d.pay75_amount);
            incomeRows += rowIncome('(เบี้ยขยันปี)',                '-',                       d.annual_diligence);

            let deductRows = '';
            deductRows += rowDeduct('ปกส.',              d.deduct_ss);
            deductRows += rowDeduct('เบิกล่วงหน้า',      d.deduct_advance);
            deductRows += rowDeduct('ค่าชุด',            d.deduct_uniform);
            deductRows += rowDeduct('หัก / กยศ.',        d.deduct_student_loan);
            deductRows += rowDeduct('กรมบังคับคดี',      d.deduct_legal);
            deductRows += rowDeduct('ภงด.',              d.deduct_withholding_tax);

            const totalIncome = d.total_income;
            const totalDeduct = d.total_deduction;
            const netPay      = d.net_pay;

            return `
                ${header}
                <div class="slip-info" style="margin-top:-8px; margin-bottom:8px;">
                  <div>
                    <div class="info-row"><div>ค่าแรง (บาท/วัน)</div><div>${dailyWage}</div></div>
                    <div class="info-row"><div>รายได้หักปกส.</div><div>${fmt(d.income_ss_base)}</div></div>
                  </div>
                  <div>
                    <div class="info-row"><div>เลขบัญชี (หักประกัน)</div><div>${safe(d.account_ins_deduct,'-')}</div></div>

                  </div>
                </div>

                <table class="slip-table">
                  <thead>
                    <tr><th colspan="3" class="section-head">รายได้ (INCOME)</th></tr>
                    <tr><th style="width:50%;">รายการ</th><th style="width:20%;text-align:center;">จำนวน (วัน/ชม.)</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
                  </thead>
                  <tbody>
                    ${incomeRows || `<tr><td colspan="3" class="text-center text-muted">ไม่มีรายการรายได้</td></tr>`}
                    <tr style="background:#e3f2fd;font-weight:700;"><td>รวมรับ</td><td class="amount">-</td><td class="amount">${fmt(totalIncome)}</td></tr>
                  </tbody>
                </table>

                <table class="slip-table">
                  <thead>
                    <tr><th colspan="2" class="section-head">รายการหัก (DEDUCTION)</th></tr>
                    <tr><th style="width:70%;">รายการ</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
                  </thead>
                  <tbody>
                    ${deductRows || `<tr><td>ไม่มีรายการหัก</td><td class="amount">0.00</td></tr>`}
                    <tr style="background:#ffebee;font-weight:700;"><td>รวมหัก</td><td class="amount">${fmt(totalDeduct)}</td></tr>
                  </tbody>
                </table>

                <div class="summary-box">
                  <div class="summary-row"><div>รวมรับ</div><div class="amount">${fmt(totalIncome)} บาท</div></div>
                  <div class="summary-row"><div>รวมหัก</div><div class="amount">${fmt(totalDeduct)} บาท</div></div>
                  <div class="summary-row"><div>สุทธิรับเงิน</div><div class="amount" style="color:#28a745;">${fmt(netPay)} บาท</div></div>
                </div>

                <div class="amount-words">จำนวนเงิน (ตัวอักษร): ${numberToThaiTextSimple(netPay)}</div>
                ${d.employee_contact ? `<div class="contact-box"><strong>ติดต่อเจ้าหน้าที่ ${d.employee_contact}</strong></div>` : ``}
                <div style="text-align:center;color:#888;font-size:11px;margin-top:6px;">*** สลิปนี้ออกโดยระบบอัตโนมัติ ***</div>
            `;
        }

        // Minebea: tb_payroll_minebea
        function renderSlipMinebea(d){
            const header = renderSlipHeader(d);
            const dailyWage = safe(d.daily_wage,'-');

            let incomeRows = '';
            incomeRows += rowIncome('ค่าแรง (วันทำงาน)',          d.work_days,              d.work_amount);
            incomeRows += rowIncome('วันหยุดพิเศษ',                d.special_holiday_days,   d.special_holiday_amount);
            incomeRows += rowIncome('วันหยุดประเพณี',             d.trad_holiday_days,      d.trad_holiday_amount);
            incomeRows += rowIncome('จ่าย 75% (วัน)',             d.pay75_days,             d.pay75_amount);
            incomeRows += rowIncome('จ่าย 50% (วัน)',             d.pay50_days,             d.pay50_amount);

            incomeRows += rowIncome('OT 1.0 เท่า (ชม.)',         d.ot1_hours,              d.ot1_amount);
            incomeRows += rowIncome('OT 1.5 เท่า (ชม.)',         d.ot15_hours,             d.ot15_amount);
            incomeRows += rowIncome('OT 1.5 เท่า (3.5) ชม.',     d.ot15_35_hours,          d.ot15_35_amount);
            incomeRows += rowIncome('OT 2.0 เท่า (ชม.)',         d.ot2_hours,              d.ot2_amount);
            incomeRows += rowIncome('OT 3.0 เท่า (ชม.)',         d.ot3_hours,              d.ot3_amount);
            incomeRows += rowIncome('OT 3.0 เท่า (3.5) ชม.',     d.ot3_35_hours,           d.ot3_35_amount);

            incomeRows += rowIncome('ค่ากะเช้า',                  d.shift_morning_days,     d.shift_morning_amount);
            incomeRows += rowIncome('ค่ากะบ่าย',                  d.shift_afternoon_days,   d.shift_afternoon_amount);
            incomeRows += rowIncome('ค่ากะดึก',                   d.shift_night_days,       d.shift_night_amount);
            incomeRows += rowIncome('กะ A',                        d.shift_a_days,           d.shift_a_amount);
            incomeRows += rowIncome('กะ B',                        d.shift_b_days,           d.shift_b_amount);
            incomeRows += rowIncome('กะ C',                        d.shift_c_days,           d.shift_c_amount);

            incomeRows += rowIncome('ค่าอาหาร',                   '-',                      d.meal_allowance);
            incomeRows += rowIncome('ค่าอาหาร OT',                '-',                      d.meal_ot_allowance);
            incomeRows += rowIncome('เบี้ยขยัน/วิค',              '-',                      d.diligence_week);
            incomeRows += rowIncome('เบี้ยขยันรายเดือน',          '-',                      d.diligence_month);
            incomeRows += rowIncome('ค่าทำงานต่อเนื่อง',          '-',                      d.continuous_work_allowance);
            incomeRows += rowIncome('เงินประเมิน (รายเดือน)',     '-',                      d.evaluation_income_monthly);
            incomeRows += rowIncome('เงินพิเศษ',                  '-',                      d.special_income);
            incomeRows += rowIncome('ค่าพลัดถิ่น',                '-',                      d.remote_allowance);
            incomeRows += rowIncome('คืนพักร้อน',                 '-',                      d.vacation_refund);

            incomeRows += rowIncome('ลาพักร้อน',                  d.leave_vacation,         d.leave_vacation);
            incomeRows += rowIncome('ลาป่วย',                      d.leave_sick,             d.leave_sick);
            incomeRows += rowIncome('ลากิจ',                        d.leave_business,         d.leave_business);
            incomeRows += rowIncome('ลาเมตราจิต',                   d.leave_merit,            d.leave_merit);
            incomeRows += rowIncome('ลาคลอด',                      d.leave_maternity,        d.leave_maternity);

            incomeRows += rowIncome('โบนัส',                        '-',                      d.bonus);
            incomeRows += rowIncome('Extrapay',                     '-',                      d.extrapay);
            incomeRows += rowIncome('Incentive',                    '-',                      d.incentive);
            incomeRows += rowIncome('Special',                      '-',                      d.special2);
            incomeRows += rowIncome('ค่าเบี้ยประสบการณ์',         '-',                      d.experience_allowance);
            incomeRows += rowIncome('ค่าความชำนาญ',                '-',                      d.skill_allowance);
            incomeRows += rowIncome('ค่าเบี้ยเลี้ยง',              '-',                      d.per_diem);
            incomeRows += rowIncome('ค่าอาหารกะดึก',                '-',                      d.night_meal_allowance);
            incomeRows += rowIncome('ค่ากล้อง',                    '-',                      d.camera_allowance);
            incomeRows += rowIncome('ค่ากระดาษ',                   '-',                      d.paper_allowance);
            incomeRows += rowIncome('ค่ารถ (เดินทางเอง)',          '-',                      d.transport_self_allowance);
            incomeRows += rowIncome('ค่าเปื้อน',                   '-',                      d.stain_allowance);
            incomeRows += rowIncome('ค่าร้อน',                     '-',                      d.heat_allowance);
            incomeRows += rowIncome('ค่าทักษะ',                    '-',                      d.skill2_allowance);
            incomeRows += rowIncome('เงินเพิ่ม/อื่นๆ (รวม)',        '-',                      d.mixed_small_additions);
            incomeRows += rowIncome('ค่าตำแหน่ง/ค่าขับรถ',         '-',                      d.position_driver_allowance);
            incomeRows += rowIncome('ค่าความเสี่ยง/ค่ายืนเครื่อง/ค่าฝุ่น', '-',             d.risk_machine_dust_allowance);
            incomeRows += rowIncome('ย้อนหลัง',                     '-',                      d.retroactive);

            let deductRows = '';
            deductRows += rowDeduct('ปกส.',              d.deduct_ssf);
            deductRows += rowDeduct('ค่าชุด',            d.deduct_uniform);
            deductRows += rowDeduct('ชำระคืนเงินเบิกล่วงหน้า', d.deduct_advance_repay);
            deductRows += rowDeduct('ชำระหนี้บังคับคดี', d.deduct_garnishment);
            deductRows += rowDeduct('ชำระหนี้ กยศ.',     d.deduct_student_loan);
            deductRows += rowDeduct('หักสาย',            d.deduct_wirecut);
            deductRows += rowDeduct('อื่นๆ',             d.deduct_other);

            const totalIncome = d.total_earnings;
            const totalDeduct = d.total_deductions;
            const netPay      = d.net_pay;

            return `
                ${header}
                <div class="slip-info" style="margin-top:-8px; margin-bottom:8px;">
                  <div>
                    <div class="info-row"><div>ค่าแรง (บาท/วัน)</div><div>${dailyWage}</div></div>
                  </div>
                  <div>
                    <div class="info-row"><div>ผู้ติดต่อ</div><div>${safe(d.employee_contact,'-')}</div></div>
                  </div>
                </div>

                <table class="slip-table">
                  <thead>
                    <tr><th colspan="3" class="section-head">รายได้ (INCOME)</th></tr>
                    <tr><th style="width:50%;">รายการ</th><th style="width:20%;text-align:center;">จำนวน</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
                  </thead>
                  <tbody>
                    ${incomeRows || `<tr><td colspan="3" class="text-center text-muted">ไม่มีรายการรายได้</td></tr>`}
                    <tr style="background:#e3f2fd;font-weight:700;"><td>รวมรับ</td><td class="amount">-</td><td class="amount">${fmt(totalIncome)}</td></tr>
                  </tbody>
                </table>

                <table class="slip-table">
                  <thead>
                    <tr><th colspan="2" class="section-head">รายการหัก (DEDUCTION)</th></tr>
                    <tr><th style="width:70%;">รายการ</th><th style="width:30%;text-align:right;">จำนวนเงิน (บาท)</th></tr>
                  </thead>
                  <tbody>
                    ${deductRows || `<tr><td>ไม่มีรายการหัก</td><td class="amount">0.00</td></tr>`}
                    <tr style="background:#ffebee;font-weight:700;"><td>รวมหัก</td><td class="amount">${fmt(totalDeduct)}</td></tr>
                  </tbody>
                </table>

                <div class="summary-box">
                  <div class="summary-row"><div>รวมรับ</div><div class="amount">${fmt(totalIncome)} บาท</div></div>
                  <div class="summary-row"><div>รวมหัก</div><div class="amount">${fmt(totalDeduct)} บาท</div></div>
                  <div class="summary-row"><div>สุทธิรับเงิน</div><div class="amount" style="color:#28a745;">${fmt(netPay)} บาท</div></div>
                </div>

                <div class="amount-words">จำนวนเงิน (ตัวอักษร): ${numberToThaiTextSimple(netPay)}</div>
                ${d.employee_contact ? `<div class="contact-box"><strong>ติดต่อเจ้าหน้าที่ ${d.employee_contact}</strong></div>` : ``}
                <div style="text-align:center;color:#888;font-size:11px;margin-top:6px;">*** สลิปนี้ออกโดยระบบอัตโนมัติ ***</div>
            `;
        }

        function renderSlipHTMLBySrc(d, src){
            const s = (src||'').toLowerCase();
            if (s === 'hitachi') return renderSlipHitachi(d);
            if (s === 'minebea') return renderSlipMinebea(d);
            return renderSlipLotus(d);
        }

        async function openSlip(id, src){
            try{
                const res = await fetch(`payroll_list.php?ajax=get&src=${encodeURIComponent(src)}&id=${id}`);
                const j = await res.json();
                if(!j.success) throw new Error(j.message || 'โหลดข้อมูลไม่สำเร็จ');
                const d = j.data;

                const badge = document.getElementById('slipSrcBadge');
                badge.textContent = (src.toLowerCase() === 'minebea') ? 'MID' : src.toUpperCase();
                
                const wrap = document.getElementById('slipContent');
                wrap.innerHTML = renderSlipHTMLBySrc(d, src);
                wrap.dataset.emp    = `${safe(d.employee_code,'')}-${(safe(d.employee_name,'')).replace(/\s+/g,'')}`;
                wrap.dataset.period = safe(d.pay_period,'');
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
                pagebreak:    { mode: ['css','legacy'] } // สำคัญ: ให้เคารพ CSS page-break
            };
            html2pdf().set(opt).from(el).save();
        });

        // ===== Delete (เดี่ยว - AJAX) =====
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

        // ===== Bulk select state =====
        const selected = new Map(); // key: `${src}:${id}` -> {id, src}
        function keyOf(id, src){ return `${src}:${id}`; }

        function updateBulkUI(){
            const count = selected.size;
            document.getElementById('bulkCount').textContent = count;
            document.getElementById('bulkToolbar').style.display = count > 0 ? 'block' : 'none';
            const allRowChks = Array.from(document.querySelectorAll('.rowChk'));
            const checkedInPage = allRowChks.filter(chk => selected.has(keyOf(parseInt(chk.dataset.id,10), chk.dataset.src))).length;
            const chkAll = document.getElementById('chkAll');
            chkAll.checked = (allRowChks.length>0 && checkedInPage === allRowChks.length);
            chkAll.indeterminate = (checkedInPage>0 && checkedInPage<allRowChks.length);
        }

        // เมื่อคลิก checkbox รายแถว
        document.addEventListener('change', (e)=>{
            if(!e.target.classList?.contains('rowChk')) return;
            const id = parseInt(e.target.dataset.id,10);
            const src = e.target.dataset.src || 'lotus';
            const k = keyOf(id, src);
            if(e.target.checked){
                selected.set(k, {id, src});
            }else{
                selected.delete(k);
            }
            updateBulkUI();
        });

        // select-all เฉพาะรายการในหน้านี้
        document.getElementById('chkAll').addEventListener('change', (e)=>{
            const toCheck = e.target.checked;
            document.querySelectorAll('.rowChk').forEach(chk=>{
                chk.checked = toCheck;
                const id = parseInt(chk.dataset.id,10);
                const src = chk.dataset.src || 'lotus';
                const k = keyOf(id, src);
                if(toCheck){ selected.set(k, {id, src}); }
                else       { selected.delete(k); }
            });
            updateBulkUI();
        });

        // ===== Bulk Delete =====
        document.getElementById('btnBulkDelete').addEventListener('click', async ()=>{
            if(selected.size === 0) return;

            const items = Array.from(selected.values());
            const htmlList = items.slice(0,8).map(x=>`<li><code>${x.src.toUpperCase()}</code> #${x.id}</li>`).join('') + (items.length>8? `<li>...อีก ${items.length-8} รายการ</li>` : '');
            const ok = await Swal.fire({
              title: 'ยืนยันลบหลายรายการ?',
              html: `<p class="text-start">คุณกำลังจะลบทั้งหมด <b>${items.length}</b> รายการ:</p><ul class="text-start">${htmlList}</ul><p class="text-danger small mb-0">การลบจะไม่สามารถยกเลิกได้</p>`,
              icon: 'warning',
              showCancelButton: true,
              confirmButtonText: 'ลบเลย',
              cancelButtonText: 'ยกเลิก'
            }).then(r=>r.isConfirmed);

            if(!ok) return;

            try{
              const res = await fetch('payroll_list.php?ajax=bulk_delete', {
                method: 'POST',
                headers: {'Content-Type':'application/json'},
                body: JSON.stringify({ items })
              });
              const j = await res.json();
              if(!j.success) throw new Error(j.message || 'ลบไม่สำเร็จ');

              Swal.fire({title:'สำเร็จ', text:`ลบแล้ว ${j.deleted||0} รายการ`, icon:'success'});
              setTimeout(()=> location.reload(), 800);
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
