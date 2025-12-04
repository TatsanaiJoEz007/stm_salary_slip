<?php
// เริ่ม session
session_start();

// Include database connection
require_once('../config/connect.php');
require_once('../function/fx_logs.php'); // เพิ่มใช้บันทึกกิจกรรม

// ตรวจสอบการเข้าสู่ระบบ
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header('Location: ../view/login.php');
    exit;
}

$allowed_user_types = [9999, 999, 1];
if (!in_array($_SESSION['user_type'], $allowed_user_types)) {
    header('Location: dashboard.php');
    exit;
}

// Log visit
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  if (function_exists('add_activity_log')) {
    add_activity_log($conn, [
      'action'      => 'visit_import_excel',
      'entity_type' => 'import excel page',
      'entity_id'   => null,
      'details'     => [
        'path'  => $_SERVER['REQUEST_URI'] ?? 'admin/import_excel.php',
        'query' => $_GET
      ]
    ]);
  }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Import ไฟล์เงินเดือน Excel - STM Salary Slip</title>

    <!-- Vendor CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" href="../assets/img/logo.png" type="image/x-icon">

    <!-- Vendor JS (head safe) -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>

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
        .page-header { background: white; border-radius: var(--border-radius); padding: 2rem; margin-bottom: 2rem; box-shadow: var(--card-shadow); border-left: 4px solid var(--primary-red); }
        .page-header h2 { color: #2c3e50; font-weight: 700; margin-bottom: 0.5rem; }
        .page-header p { color: #6c757d; margin-bottom: 0; font-size: 1.1rem; }
        .progress { height: 25px; border-radius: 15px; background: #e9ecef; overflow: hidden; box-shadow: inset 0 2px 4px rgba(0,0,0,0.1); }
        .progress-bar { background: linear-gradient(90deg, #28a745 0%, #34ce57 100%); transition: width 0.4s ease; position: relative; overflow: hidden; }
        .progress-bar::before { content: ''; position: absolute; top: 0; left: -100%; width: 100%; height: 100%; background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent); animation: shimmer 2s infinite; }
        @keyframes shimmer { 0% { left: -100%; } 100% { left: 100%; } }
        #importLog { border: 1px solid #e9ecef; border-radius: 12px; padding: 1.5rem; background: #f8f9fa; font-family: 'Monaco', 'Menlo', monospace; font-size: 0.85rem; line-height: 1.6; }
        .import-results { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .result-card { background: white; border-radius: 12px; padding: 2rem 1.5rem; text-align: center; box-shadow: var(--card-shadow); border-top: 4px solid; transition: transform 0.3s ease; }
        .result-card:hover { transform: translateY(-5px); }
        .result-card:nth-child(1) { border-top-color: #28a745; }
        .result-card:nth-child(2) { border-top-color: #dc3545; }
        .result-card:nth-child(3) { border-top-color: #ffc107; }
        .import-card { background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%); border-radius: var(--border-radius); box-shadow: var(--card-shadow); padding: 2.5rem; margin-bottom: 2rem; border: 1px solid rgba(0,0,0,0.05); position: relative; overflow: hidden; }
        .import-card::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 4px; background: linear-gradient(90deg, var(--primary-red) 0%, #ff6b6b 100%); }
        .upload-zone { border: 3px dashed #dee2e6; border-radius: var(--border-radius); padding: 4rem 2rem; text-align: center; background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%); transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1); cursor: pointer; position: relative; overflow: hidden; }
        .upload-zone::before { content: ''; position: absolute; top: -50%; left: -50%; width: 200%; height: 200%; background: radial-gradient(circle, rgba(199,0,0,0.1) 0%, transparent 70%); transform: scale(0); transition: transform 0.6s ease; }
        .upload-zone:hover::before { transform: scale(1); }
        .upload-zone.dragover { border-color: var(--primary-red); background: linear-gradient(135deg, rgba(199,0,0,0.05) 0%, rgba(255,107,107,0.05) 100%); transform: scale(1.02); box-shadow: 0 20px 40px rgba(199,0,0,0.15); }
        .upload-icon { margin-bottom: 1.5rem; transition: all 0.3s ease; }
        .upload-zone:hover .upload-icon { transform: translateY(-5px); }
        .upload-zone h5 { color: #2c3e50; font-weight: 600; margin-bottom: 1rem; }
        .upload-zone p { color: #6c757d; font-size: 0.9rem; }
        .file-input { position: absolute; top: 0; left: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
        .preview-table { border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.05); background: white; }
        .preview-table th { background: linear-gradient(135deg, var(--primary-red) 0%, #e63946 100%); color: white; font-weight: 600; padding: 1rem 0.75rem; font-size: 0.85rem; text-align: center; border: none; position: relative; }
        .preview-table th::after { content: ''; position: absolute; bottom: 0; left: 0; right: 0; height: 2px; background: rgba(255,255,255,0.3); }
        .preview-table td { padding: 0.75rem 0.5rem; text-align: center; border-bottom: 1px solid #f1f3f4; font-size: 0.8rem; transition: background-color 0.2s ease; vertical-align: middle; }
        .preview-table tbody tr:hover { background-color: rgba(199,0,0,0.02); }
        .preview-table tbody tr:nth-child(even) { background-color: rgba(248,249,250,0.5); }
        .btn-import { background: linear-gradient(135deg, var(--primary-red) 0%, #e63946 100%); border: none; color: white; padding: 0.875rem 2.5rem; font-weight: 600; border-radius: 12px; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); position: relative; overflow: hidden; text-transform: uppercase; letter-spacing: 0.5px; font-size: 0.9rem; }
        .btn-import::before { content: ''; position: absolute; top: 0; left: -100%; width: 100%; height: 100%; background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent); transition: left 0.5s ease; }
        .btn-import:hover::before { left: 100%; }
        .btn-import:hover { transform: translateY(-3px); box-shadow: 0 12px 30px rgba(199,0,0,0.4); color: #fff; background: linear-gradient(135deg, #e63946 0%, var(--primary-red-dark) 100%); }
        .btn-outline-primary { border: 2px solid #007bff; color: #007bff; background: transparent; padding: 0.5rem 1.5rem; border-radius: 8px; font-weight: 500; transition: all 0.3s ease; }
        .btn-outline-primary:hover { background: #007bff; color: white; transform: translateY(-2px); box-shadow: 0 8px 20px rgba(0,123,255,0.3); }
        .btn-outline-secondary { border: 2px solid #6c757d; color: #6c757d; background: transparent; padding: 0.75rem 1.5rem; border-radius: 8px; font-weight: 500; transition: all 0.3s ease; }
        .btn-secondary { background: linear-gradient(135deg, #6c757d 0%, #5a6169 100%); border: none; color: white; padding: 0.875rem 2rem; border-radius: 12px; font-weight: 600; transition: all 0.3s ease; }
        .step-indicator{ display:flex; justify-content:center; margin-bottom:3rem; background: white; padding: 2rem; border-radius: var(--border-radius); box-shadow: var(--card-shadow); }
        .step{ display:flex; align-items:center; position:relative; padding:0 1.5rem; transition: all 0.3s ease; }
        .step:not(:last-child)::after{ content:''; position:absolute; right:-1.5rem; top:50%; transform:translateY(-50%); width:3rem; height:3px; background: linear-gradient(90deg, #dee2e6 0%, #f8f9fa 100%); z-index:1; border-radius: 2px; }
        .step.active::after{ background: linear-gradient(90deg, var(--primary-red) 0%, #ff6b6b 100%); }
        .step.completed::after{ background: linear-gradient(90deg, #28a745 0%, #34ce57 100%); }
        .step-number{ width:50px; height:50px; border-radius:50%; background: linear-gradient(135deg, #dee2e6 0%, #f8f9fa 100%); color:#6c757d; display:flex; align-items:center; justify-content:center; font-weight:700; margin-right:1rem; z-index:2; position: relative; transition: all 0.3s ease; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .step.active .step-number{ background: linear-gradient(135deg, #c70000 0%, #ff6b6b 100%); color:#fff; transform: scale(1.1); box-shadow: 0 6px 20px rgba(199,0,0,0.3); }
        .step.completed .step-number{ background: linear-gradient(135deg, #28a745 0%, #34ce57 100%); color:#fff; box-shadow: 0 6px 20px rgba(40,167,69,0.3); }
        .step span { font-weight: 500; color: #6c757d; }
        .summary-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .stat-card { background: linear-gradient(135deg, #fff 0%, #f8f9fa 100%); border-radius: 12px; padding: 1.5rem; text-align: center; border: 1px solid rgba(0,0,0,0.05); position: relative; overflow: hidden; }
        .company-info-card { background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%); border-radius: 12px; padding: 2rem; margin-bottom: 2rem; box-shadow: var(--card-shadow); border: 1px solid rgba(0,0,0,0.05); border-left: 4px solid var(--primary-red); }
        @media (max-width: 768px) { 
            .main-content { margin-left: 0; padding: 1rem; }
            .topbar .search-box { display: none; }
            .user-info { display: none; }
            .topbar { padding: 0 1rem; }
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
                <h2 class="mb-1"><i class="fas fa-file-excel me-2 text-success"></i>Import ไฟล์เงินเดือน Excel</h2>
                <p class="text-muted mb-0">นำเข้าข้อมูลเงินเดือนจากไฟล์ Excel เข้าสู่ระบบอย่างง่ายดาย</p>
            </div>
            <div>
                <a href="payroll_list.php" class="btn btn-outline-secondary">
                    <i class="fas fa-list me-2"></i>ดูรายการเงินเดือน
                </a>
            </div>
        </div>

        <!-- Step Indicator -->
        <div class="step-indicator">
            <div class="step active" id="step1"><div class="step-number">1</div><span>เลือกไฟล์</span></div>
            <div class="step" id="step2"><div class="step-number">2</div><span>ตรวจสอบข้อมูล</span></div>
            <div class="step" id="step3"><div class="step-number">3</div><span>ข้อมูลบริษัท & Mapping ฟิลด์</span></div>
            <div class="step" id="step4"><div class="step-number">4</div><span>Import ข้อมูล</span></div>
        </div>

        <!-- Step 1: File Upload -->
        <div class="import-card" id="upload-section">
            <h5 class="mb-3"><i class="fas fa-cloud-upload-alt me-2"></i>เลือกไฟล์ Excel</h5>
            <div class="upload-zone" id="uploadZone">
                <input type="file" class="file-input" id="fileInput" accept=".xlsx,.xls" />
                <div class="upload-icon"><i class="fas fa-cloud-upload-alt fa-3x text-secondary"></i></div>
                <h5>ลากไฟล์มาวางที่นี่ หรือคลิกเพื่อเลือกไฟล์</h5>
                <p class="text-muted mb-0">รองรับไฟล์ .xlsx และ .xls เท่านั้น (ขนาดไม่เกิน 10MB)</p>
            </div>
            <div class="text-center mt-3">
                <button class="btn btn-outline-primary btn-sm" onclick="downloadTemplate()">
                    <i class="fas fa-download me-2"></i>ดาวน์โหลดไฟล์ตัวอย่าง (ก่อนSlip)
                </button>
            </div>
        </div>

        <!-- Step 2: File Analysis -->
        <div class="import-card" id="analysis-section" style="display:none;">
            <h5 class="mb-3"><i class="fas fa-chart-line me-2"></i>การวิเคราะห์ไฟล์</h5>
            <div class="summary-stats" id="fileStats"></div>
            <div id="validationMessages"></div>

            <div class="table-responsive">
                <table class="table table-bordered preview-table" id="previewTable">
                    <thead id="previewHeader"></thead>
                    <tbody id="previewBody"></tbody>
                </table>
            </div>

            <div class="d-flex justify-content-between mt-3">
                <button class="btn btn-secondary" onclick="resetImport()">
                    <i class="fas fa-arrow-left me-2"></i>เลือกไฟล์ใหม่
                </button>
                <button class="btn btn-import" onclick="proceedToMapping()">
                    <i class="fas fa-arrow-right me-2"></i>ดำเนินการต่อ
                </button>
            </div>
        </div>

        <!-- Step 3: Company Info + Field Mapping -->
        <div class="import-card" id="mapping-section" style="display:none;">
            <h5 class="mb-3"><i class="fas fa-building me-2"></i>ข้อมูลบริษัทและการจ่ายเงิน & Mapping ฟิลด์</h5>

            <!-- Company Information Form -->
            <div class="company-info-card">
                <h6><i class="fas fa-info-circle me-2"></i>ข้อมูลบริษัทและการจ่ายเงิน</h6>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">ชื่อบริษัท <span class="text-danger">*</span></label>
                        <input type="text" id="companyNameInput" class="form-control" 
                               placeholder="เช่น บริษัท เอส.ที.เอ็ม. โปร เซอร์วิส จำกัด" 
                               value="บริษัท เอส.ที.เอ็ม. โปร เซอร์วิส จำกัด" required />
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">หน่วยงาน <span class="text-danger">*</span></label>
                        <!-- คุณสามารถเพิ่ม <input id="unitName"> ใหม่ได้ โค้ดจะอ่านจาก id นี้ก่อน -->
                        <input type="text" id="departmentInput" class="form-control" 
                               placeholder="เช่น คลังสินค้าโลตัส ขอนแก่น" 
                               value="คลังสินค้าโลตัส ขอนแก่น" required />
                    </div>

                    <!-- ประจำงวดแบบช่วงวันที่ -->
                    <div class="col-md-3">
                        <label class="form-label">ประจำงวด (เริ่ม) <span class="text-danger">*</span></label>
                        <input type="date" id="payPeriodStartInput" class="form-control" required />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">ประจำงวด (สิ้นสุด) <span class="text-danger">*</span></label>
                        <input type="date" id="payPeriodEndInput" class="form-control" required />
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">จ่ายวันที่ <span class="text-danger">*</span></label>
                        <input type="date" id="payDateInput" class="form-control" required />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">ติดต่อพนักงาน</label>
                        <input type="text" id="contactPersonInput" class="form-control" 
                               placeholder="เช่น นางสาว สมหวัง ใจดี" />
                    </div>
                </div>
                <div class="row mt-3">
                    <div class="col-md-6">
                        <div class="alert alert-info mb-0" style="background: linear-gradient(135deg, rgba(0,123,255,.08) 0%, rgba(33,150,243,.05) 100%); border-left: 4px solid #007bff; border-radius: 8px;">
                            <small><i class="fas fa-info-circle me-1"></i>
                                ระบบจะแสดง <strong>Pay Period</strong> ในรูปแบบ <strong>YYYY/MM/DD - YYYY/MM/DD</strong> จากช่วงวันที่ด้านบน
                            </small>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="d-flex align-items-center">
                            <strong class="me-2">Pay Period:</strong>
                            <span id="generatedPayPeriod" class="badge bg-primary fs-6">-</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Profile Selection -->
            <div class="profile-card">
                <h6><i class="fas fa-cogs me-2"></i>การตั้งค่าโปรไฟล์การ Import</h6>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">
                            โปรไฟล์การ Mapping <span class="text-danger">*</span>
                        </label>
                        <select id="mappingProfile" class="form-select">
                            <option value="lotus">Lotus</option>
                            <option value="hitachi">Hitachi</option>
                            <option value="mid" selected>Mid</option>
                        </select>
                        <small class="text-muted">
                            <i class="fas fa-info-circle me-1"></i>ระบบจะโหลดกฎการแม็พและตั้งค่าปลายทางนำเข้าตามโปรไฟล์ที่เลือก
                        </small>
                    </div>
                </div>
            </div>

            <div class="alert alert-info" style="background: linear-gradient(135deg, rgba(0,123,255,.08) 0%, rgba(33,150,243,.05) 100%); border-left: 4px solid #007bff; border-radius: 12px;">
                <i class="fas fa-info-circle me-2"></i>
                กรุณาตรวจสอบการ mapping ฟิลด์ระหว่างไฟล์ Excel และฐานข้อมูล
            </div>
            <div id="mappingContainer"></div>

            <div class="d-flex justify-content-between mt-3">
                <button class="btn btn-secondary" onclick="backToAnalysis()">
                    <i class="fas fa-arrow-left me-2"></i>กลับไปแก้ไข
                </button>
                <button class="btn btn-import" onclick="startImport()">
                    <i class="fas fa-download me-2"></i>เริ่ม Import ข้อมูล
                </button>
            </div>
        </div>

        <!-- Step 4: Import Progress -->
        <div class="import-card" id="import-section" style="display:none;">
            <h5 class="mb-3"><i class="fas fa-cogs me-2"></i>กำลัง Import ข้อมูล</h5>
            <div class="progress-container">
                <div class="d-flex justify-content-between mb-2">
                    <span>ความคืบหน้า:</span><span id="progressText">0%</span>
                </div>
                <div class="progress mb-3">
                    <div class="progress-bar bg-success" id="progressBar" role="progressbar" style="width: 0%"></div>
                </div>
                <div id="importLog" class="border rounded p-3" style="height: 350px; overflow-y: auto;"></div>
            </div>

            <div id="importResults" style="display:none;">
                <div class="import-results">
                    <div class="result-card"><div class="h2" id="importedCount">0</div><div>นำเข้าสำเร็จ</div></div>
                    <div class="result-card"><div class="h2" id="errorCount">0</div><div>ข้อผิดพลาด</div></div>
                    <div class="result-card"><div class="h2" id="skippedCount">0</div><div>ข้าม</div></div>
                </div>
                <div class="d-flex justify-content-center mt-3">
                    <a href="payroll_list.php" class="btn btn-import">
                        <i class="fas fa-list me-2"></i>ดูข้อมูลที่นำเข้า
                    </a>
                </div>
            </div>
        </div>
    </main>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- ====== Global flags for mapping UI ====== -->
    <script>
        window.MAP_AUTO = true;            // เปิด Auto เสมอ
        window.MAP_AUTO_THRESHOLD = 0.0;   // เดานิดเดียวก็ผ่าน
    </script>

    <!-- ====== Main JS ====== -->
    <script>
        /* ================= โปรไฟล์ + ชื่อชีตที่อนุญาต ================= */
        const SHEET_NAME_BY_PROFILE = { 
            lotus:   'Webslip_Lotus', 
            hitachi: 'Webslip_Hitachi',
            mid:     'Webslip_Mid'
        };
        const SHEET_ALIASES = {
            mid: ['Webslip_Mid','Mid']
        };

        function detectProfileFromSheet(sheetName){
            const s = String(sheetName||'').toLowerCase();
            if (s.includes('hitachi')) return 'hitachi';
            if (s.includes('mid')) return 'mid';
            return 'lotus';
        }

        function sheetExists(nameList, candidates){
            for (const c of candidates) {
                if (nameList.includes(c)) return c;
            }
            // เผื่อกรณีมีชื่อคล้าย ๆ
            const lower = nameList.map(n=>String(n).toLowerCase());
            for (const c of candidates){
                const cl = c.toLowerCase();
                const found = lower.find(n => n.includes(cl));
                if (found) return nameList[lower.indexOf(found)];
            }
            return null;
        }

        function pickTargetSheetName() {
            if (!workbook || !Array.isArray(workbook.SheetNames)) {
                throw new Error('ไม่พบข้อมูลชีตในไฟล์');
            }
            const names = workbook.SheetNames;

            const hasLotus   = !!sheetExists(names, ['Webslip_Lotus','Lotus']);
            const hasHitachi = !!sheetExists(names, ['Webslip_Hitachi','Hitachi']);
            const midSheet = sheetExists(names, SHEET_ALIASES.mid || ['Webslip_Mid','Mid']);

            // ถ้ามีหลายชีต พร้อมกัน ให้เลือกตามโปรไฟล์ที่ตั้งไว้
            if ((hasLotus || hasHitachi || midSheet)) {
                const want = SHEET_NAME_BY_PROFILE[currentProfile] || 'Webslip_Lotus';
                if (currentProfile === 'mid' && midSheet) return midSheet;
                if (currentProfile === 'hitachi' && hasHitachi) return 'Webslip_Hitachi';
                if (currentProfile === 'lotus'   && hasLotus)   return 'Webslip_Lotus';
                // ถ้าโปรไฟล์กับชีตไม่ตรง ลองเดาตามที่มี
                if (hasHitachi) return 'Webslip_Hitachi';
                if (midSheet) return midSheet;
                if (hasLotus) return 'Webslip_Lotus';
            }

            throw new Error('ไม่พบชีตที่อนุญาต กรุณาใช้ชีตชื่อ "Webslip_Lotus", "Webslip_Hitachi" หรือ "Webslip_Mid"');
        }

        // ====== State ======
        let workbook = null;
        let excelData = null;
        let fieldMapping = {};
        window.excelMeta = null;

        // สำรองไฟล์
        window._selectedFile = null;
        window._backupId = null;
        window._backupDone = false;

        // โปรไฟล์ / mapping scripts / endpoints
        let currentProfile = 'mid'; // << ค่าเริ่มต้น Mid
        let mappingScriptsLoaded = { lotus: false, hitachi: false, mid: false };
        const IMPORT_ENDPOINTS = {
            lotus:   'ajax/import_payroll_row_lotus.php',
            hitachi: 'ajax/import_payroll_row_hitachi.php',
            mid:     'ajax/import_payroll_row_mid.php'
        };

        function loadMappingScript(profile) {
            return new Promise((resolve, reject) => {
                if (mappingScriptsLoaded[profile]) return resolve();
                const src = profile === 'hitachi'
                    ? 'js/mapping_hitachi.js?v=1'
                    : (profile === 'mid' ? 'js/mapping_mid.js?v=5' : 'js/mapping_lotus.js?v=1');
                const s = document.createElement('script');
                s.src = src;
                s.onload = () => { mappingScriptsLoaded[profile] = true; resolve(); };
                s.onerror = () => reject(new Error('โหลดสคริปต์ไม่สำเร็จ: ' + src));
                document.body.appendChild(s);
            });
        }

        function getImportEndpoint() {
            return IMPORT_ENDPOINTS[currentProfile] || IMPORT_ENDPOINTS.lotus;
        }

        /* ===== Helper: Date / Number / Display Text (SAFE, no UTC shift) ===== */

        // คืนค่า YYYY-MM-DD โดยไม่แตะ UTC เลย
        function formatYMDLocalFromParts(y, m, d){
          const yy = String(y).padStart(4,'0');
          const mm = String(m).padStart(2,'0');
          const dd = String(d).padStart(2,'0');
          return `${yy}-${mm}-${dd}`;
        }

        // Excel serial → YYYY-MM-DD (local) — base 1899-12-30
        function excelSerialToYMDLocal(serial){
          const n = Number(serial);
          if (!isFinite(n) || n <= 0) return null;
          const base = new Date(1899, 11, 30); // local base
          base.setDate(base.getDate() + Math.floor(n));
          return formatYMDLocalFromParts(base.getFullYear(), base.getMonth()+1, base.getDate());
        }

        // parse "YYYY-MM-DD" แบบไม่ใช้ new Date()
        function parseYMDStringSafe(s){
          const m = String(s||'').match(/^(\d{4})-(\d{2})-(\d{2})$/);
          if (!m) return null;
          const y = +m[1], mm = +m[2], dd = +m[3];
          if (!y || mm<1 || mm>12 || dd<1 || dd>31) return null;
          return { y, m:mm, d:dd };
        }

        // parse "DD/MM/YYYY"
        function parseDMYSlash(s){
          const m = String(s||'').match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
          if (!m) return null;
          return { y:+m[3], m:+m[2], d:+m[1] };
        }

        // รวมทุกกรณี → YYYY-MM-DD (ห้ามใช้ toISOString)
        function toYMD(value){
          if (value==null || value==='') return null;

          // รองรับ serial ที่เป็น "สตริงตัวเลขล้วน 3–6 หลัก"
          if (typeof value === 'number' && isFinite(value)) {
            return excelSerialToYMDLocal(value);
          }
          if (typeof value === 'string' && /^\d{3,6}$/.test(value.trim())) {
            return excelSerialToYMDLocal(Number(value.trim()));
          }

          if (value instanceof Date && !isNaN(value)) {
            return formatYMDLocalFromParts(value.getFullYear(), value.getMonth()+1, value.getDate());
          }

          const s = String(value).trim();

          const dmy = parseDMYSlash(s);
          if (dmy) return formatYMDLocalFromParts(dmy.y, dmy.m, dmy.d);

          const ymd = parseYMDStringSafe(s);
          if (ymd) return formatYMDLocalFromParts(ymd.y, ymd.m, ymd.d);

          if (s.includes('T')) {
            const d = new Date(s);
            if (!isNaN(d)) {
              return formatYMDLocalFromParts(d.getFullYear(), d.getMonth()+1, d.getDate());
            }
          }

          const d = new Date(s);
          if (!isNaN(d)) {
            return formatYMDLocalFromParts(d.getFullYear(), d.getMonth()+1, d.getDate());
          }

          return null;
        }

        // แสดง YYYY/MM/DD แบบปลอดภัย (ไม่สร้าง Date ถ้าไม่จำเป็น)
        function toYMDslash(value){
          const s = String(value||'').trim();
          const ymd = parseYMDStringSafe(s);
          if (ymd) return `${String(ymd.y).padStart(4,'0')}/${String(ymd.m).padStart(2,'0')}/${String(ymd.d).padStart(2,'0')}`;
          const tmp = toYMD(value);
          return tmp ? tmp.replace(/-/g,'/') : null;
        }

        // number safety
        function num(v){
          if (v==null || v==='') return 0;
          if (typeof v === 'number' && isFinite(v)) return v;
          const s = String(v).replace(/[^\d.\-]/g,'');
          const n = parseFloat(s);
          return isFinite(n) ? n : 0;
        }

        // อ่านข้อความที่ “แสดง” ในเซลล์ (ไว้ดู preview)
        function getCellDisplayText(rowIndex, colIndex){
          try{
            const sheetName = (window.excelMeta && window.excelMeta.sheetName)
              ? window.excelMeta.sheetName
              : (workbook?.SheetNames?.[0] || '');
            const sheet = workbook.Sheets[sheetName];
            const addr = XLSX.utils.encode_cell({ r: rowIndex, c: colIndex });
            const cell = sheet[addr];
            if (cell && typeof cell.w === 'string' && cell.w.trim()!=='') return cell.w.trim();
          }catch(e){}
          const v = (excelData[rowIndex] && excelData[rowIndex][colIndex]);
          return (v==null) ? '' : String(v);
        }

        /* ============= File upload handling ============= */
        const uploadZone = document.getElementById('uploadZone');
        const fileInput = document.getElementById('fileInput');

        if (uploadZone) {
            uploadZone.addEventListener('dragover', (e) => { e.preventDefault(); uploadZone.classList.add('dragover'); });
            uploadZone.addEventListener('dragleave', () => uploadZone.classList.remove('dragover'));
            uploadZone.addEventListener('drop', (e) => { e.preventDefault(); uploadZone.classList.remove('dragover'); if (e.dataTransfer.files.length) handleFile(e.dataTransfer.files[0]); });
        }
        if (fileInput) {
            fileInput.addEventListener('change', (e) => { if (e.target.files.length) handleFile(e.target.files[0]); });
        }

        function handleFile(file) {
            window._selectedFile = file;
            window._backupId = null;
            window._backupDone = false;

            if (!file.name.match(/\.(xlsx|xls)$/)) {
                Swal.fire({ title: 'ไฟล์ไม่ถูกต้อง', text: 'กรุณาเลือกไฟล์ Excel (.xlsx หรือ .xls)', icon: 'error', confirmButtonColor: '#c70000' });
                return;
            }
            if (file.size > 10 * 1024 * 1024) {
                Swal.fire({ title: 'ไฟล์ใหญ่เกินไป', text: 'ขนาดไฟล์ต้องไม่เกิน 10MB', icon: 'error', confirmButtonColor: '#c70000' });
                return;
            }
            Swal.fire({ title: 'กำลังอ่านไฟล์...', text: 'กรุณารอสักครู่', allowOutsideClick: false, showConfirmButton: false, didOpen: () => Swal.showLoading() });
            const reader = new FileReader();
            reader.onload = function(e) {
                try {
                    // FIX: ไม่ให้ XLSX แปลงเป็น Date object อัตโนมัติ เพื่อกันเลื่อนวัน
                    workbook = XLSX.read(e.target.result, { type: 'binary', cellStyles: true, cellFormulas: true, cellDates: false });
                    analyzeFile();
                } catch (error) {
                    Swal.fire({ title: 'เกิดข้อผิดพลาด', text: 'ไม่สามารถอ่านไฟล์ Excel ได้: ' + error.message, icon: 'error', confirmButtonColor: '#c70000' });
                }
            };
            reader.readAsBinaryString(file);
        }

        function analyzeFile() {
            try {
                // เลือกชีตบังคับ
                const sheetName  = pickTargetSheetName();
                const targetSheet = workbook.Sheets[sheetName];

                // raw:true รับค่าดิบ | ปิด cellDates เพื่อให้ได้ serial number เสมอ
                excelData = XLSX.utils.sheet_to_json(targetSheet, { header: 1, defval: '', raw: true, cellDates: false });
                if (!excelData.length) throw new Error('ไฟล์ว่างเปล่าหรือไม่มีข้อมูล');

                // ค้นหา header 2 แถว
                let headerRowIndex = -1, subHeaderRowIndex = -1;
                const searchPatterns = [
                    ['ที่','รหัส','ชื่อ - นามสกุล'],
                    ['ลำดับ','รหัส','ชื่อ'],
                    ['No','รหัส','ชื่อ'],
                    ['ที่','รหัสพนักงาน','ชื่อ']
                ];
                for (let pattern of searchPatterns) {
                    for (let i=0;i<Math.min(excelData.length,15);i++){
                        const row = excelData[i];
                        let matchCount = 0;
                        for (let j=0;j<Math.min(pattern.length,row.length);j++){
                            if (row[j] && (row[j].toString().includes(pattern[j]) || row[j]===pattern[j] || (pattern[j]==='ชื่อ - นามสกุล' && row[j].toString().includes('ชื่อ')))) {
                                matchCount++;
                            }
                        }
                        if (matchCount >= 2) { headerRowIndex = i; subHeaderRowIndex = i+1; break; }
                    }
                    if (headerRowIndex !== -1) break;
                }
                if (headerRowIndex===-1) throw new Error(`ไม่พบหัวตารางที่ถูกต้องใน Sheet "${sheetName}" (ต้องมีคอลัมน์ "ที่", "รหัส", "ชื่อ - นามสกุล")`);

                const mainHeaders = excelData[headerRowIndex] || [];
                const subHeaders  = excelData[subHeaderRowIndex] || [];

                // รวม header
                const combinedHeaders = [];
                let lastMain = '';
                for (let i = 0; i < Math.max(mainHeaders.length, subHeaders.length); i++) {
                    let main = (mainHeaders[i] ? String(mainHeaders[i]).trim() : '');
                    const sub  = (subHeaders[i] ? String(subHeaders[i]).trim() : '');
                    if (main) lastMain = main;
                    if (!main && sub) main = lastMain;
                    const subIsNumeric = /^[0-9]+(?:\.[0-9]+)?$/.test(sub);
                    const isGenericMain = /^(รายการ\s*)?หัก$/i.test(main);
                    if (main && sub) {
                        if (isGenericMain) {
                            combinedHeaders[i] = sub;
                        } else if (!subIsNumeric && main !== sub) {
                            combinedHeaders[i] = `${main}_${sub}`;
                        } else {
                            combinedHeaders[i] = main || sub || `Col_${i+1}`;
                        }
                    } else {
                        combinedHeaders[i] = main || sub || `Col_${i+1}`;
                    }
                }

                const dataStartIndex = Math.max(headerRowIndex + 2, subHeaderRowIndex + 1);
                const dataRows = excelData.slice(dataStartIndex);

                const validRows = dataRows.filter(row => {
                    const hasSequence = row[0] && (typeof row[0]==='number' || !isNaN(parseInt(row[0])));
                    const hasCode = row[1] && row[1].toString().trim().length > 1;
                    const hasName = row[2] && row[2].toString().trim().length > 1;
                    const hasPayrollData = row.some((cell, idx)=> idx>3 && cell && !isNaN(num(cell)) && num(cell)>0);
                    return hasSequence && hasCode && hasName && hasPayrollData;
                });
                if (!validRows.length) throw new Error('ไม่พบข้อมูลพนักงานที่ถูกต้อง กรุณาตรวจสอบรูปแบบไฟล์');

                // map aliases
                const norm = s => (s||'').toString().replace(/\s+/g,'').replace(/[-_.]+/g,'').trim();
                const headerMap = {};
                combinedHeaders.forEach((h,i)=>{ if(h) headerMap[norm(h)] = i; });
                const setAlias = (arr, idx) => arr.forEach(a => headerMap[norm(a)] = idx);
                const idxName = combinedHeaders.findIndex(h => /ชื่อ/.test(h||'')); if (idxName>-1) setAlias(['ชื่อ','ชื่อนามสกุล','ชื่อ-นามสกุล','ชื่อ–นามสกุล'], idxName);
                const idxCode = combinedHeaders.findIndex(h => /รหัส/.test(h||'')); if (idxCode>-1) setAlias(['รหัส','รหัสพนักงาน'], idxCode);
                const idxAcc  = combinedHeaders.findIndex(h => /เลข.*บัญชี/.test(h||'')); if (idxAcc>-1) setAlias(['เลขที่บัญชี','เลขบัญชี','เลข บัญชี'], idxAcc);

                window.excelMeta = {
                    sheetName,
                    headerRowIndex,
                    subHeaderRowIndex,
                    dataStartIndex,
                    headers: { main: mainHeaders, sub: subHeaders, combined: combinedHeaders },
                    headerMap
                };

                // Sync โปรไฟล์จากชื่อชีต + อัปเดต dropdown
                const detected = detectProfileFromSheet(sheetName);
                currentProfile = detected;
                const sel = document.getElementById('mappingProfile');
                if (sel) sel.value = detected;

                showAnalysisResults(sheetName, combinedHeaders, validRows, mainHeaders, subHeaders);
            } catch (error) {
                Swal.fire({ title: 'เกิดข้อผิดพลาด', text: error.message, icon: 'error', confirmButtonColor: '#c70000' });
            }
        }

        function validateData(dataRows) {
            let valid = 0, hasPayrollData = 0, errors = [], warnings = [];
            dataRows.forEach((row, idx) => {
                let isValid = true, rowErrors = [];
                if (!row[0] || isNaN(parseInt(row[0]))) { rowErrors.push('ไม่มีลำดับที่'); isValid = false; }
                if (!row[1] || row[1].toString().trim().length < 2) { rowErrors.push('รหัสพนักงานไม่ถูกต้อง'); isValid = false; }
                if (!row[2] || row[2].toString().trim().length < 2) { rowErrors.push('ชื่อพนักงานไม่ครบ'); isValid = false; }
                const hasPay = row.some((cell,i)=> i>3 && cell && !isNaN(num(cell)) && num(cell)>0);
                if (!hasPay) warnings.push(`แถว ${idx+1}: ไม่มีข้อมูลเงินเดือน`);
                if (rowErrors.length) errors.push(`แถว ${idx+1}: ${rowErrors.join(', ')}`);
                if (isValid) valid++; if (hasPay) hasPayrollData++;
            });
            return { valid, hasPayrollData, errors, warnings, totalRows: dataRows.length };
        }

        function showAnalysisResults(sheetName, headers, dataRows, mainHeaders, subHeaders) {
            Swal.close();
            document.getElementById('step1').classList.remove('active');
            document.getElementById('step1').classList.add('completed');
            document.getElementById('step2').classList.add('active');
            document.getElementById('upload-section').style.display = 'none';
            document.getElementById('analysis-section').style.display = 'block';

            const validation = validateData(dataRows);
            const statsHtml = `
                <div class="col-md-4"><div class="p-3 border rounded bg-white h-100"><div class="h5 mb-1">${sheetName}</div><div class="text-muted">Sheet ที่ใช้</div></div></div>
                <div class="col-md-4"><div class="p-3 border rounded bg-white h-100"><div class="h5 mb-1">${headers.length}</div><div class="text-muted">จำนวนคอลัมน์</div></div></div>
                <div class="col-md-4"><div class="p-3 border rounded bg-white h-100"><div class="h5 mb-1">${dataRows.length}</div><div class="text-muted">จำนวนพนักงาน</div></div></div>`;
            document.getElementById('fileStats').innerHTML = statsHtml;

            showValidationMessages(dataRows, validation);
            showPreviewTable(mainHeaders, subHeaders, dataRows.slice(0, 5));
        }

        function showValidationMessages(_dataRows, validation) {
            const c = document.getElementById('validationMessages');
            let html = '';
            if (validation.errors.length === 0 && validation.warnings.length === 0) {
                html = `<div class="alert alert-success">ข้อมูลพร้อมสำหรับ Import</div>`;
            } else {
                html = `<div class="alert alert-info">สรุป: ถูกต้อง ${validation.valid}/${validation.totalRows} | มีข้อมูลเงินเดือน ${validation.hasPayrollData}</div>`;
                if (validation.errors.length) {
                    html += `<div class="alert alert-danger"><strong>ข้อผิดพลาด (${validation.errors.length}):</strong><br>${validation.errors.slice(0,5).map(e=>'• '+e).join('<br>')}${validation.errors.length>5?`<br>และอีก ${validation.errors.length-5} รายการ...`:''}</div>`;
                }
                if (validation.warnings.length) {
                    html += `<div class="alert alert-warning"><strong>คำเตือน (${validation.warnings.length}):</strong><br>${validation.warnings.slice(0,3).map(e=>'• '+e).join('<br>')}${validation.warnings.length>3?`<br>และอีก ${validation.warnings.length-3} รายการ...`:''}</div>`;
                }
            }
            c.innerHTML = html;
        }

        function showPreviewTable(mainHeaders, subHeaders, dataRows) {
            const thead = document.getElementById('previewHeader');
            const tbody = document.getElementById('previewBody');
            let headerHtml = '<tr>';
            for (let i=0;i<Math.min(12, mainHeaders.length);i++) headerHtml += `<th>${mainHeaders[i]||''}</th>`;
            headerHtml += '</tr>';
            if (subHeaders && subHeaders.length) {
                headerHtml += '<tr>';
                for (let i=0;i<Math.min(12, subHeaders.length);i++) headerHtml += `<th>${subHeaders[i]||''}</th>`;
                headerHtml += '</tr>';
            }
            thead.innerHTML = headerHtml;

            let rowsHtml = '';
            dataRows.forEach(row => {
                rowsHtml += '<tr>';
                for (let i=0;i<Math.min(12,row.length);i++) rowsHtml += `<td>${row[i]??''}</td>`;
                rowsHtml += '</tr>';
            });
            tbody.innerHTML = rowsHtml;
        }

        async function proceedToMapping() {
            document.getElementById('step2').classList.remove('active');
            document.getElementById('step2').classList.add('completed');
            document.getElementById('step3').classList.add('active');
            document.getElementById('analysis-section').style.display = 'none';
            document.getElementById('mapping-section').style.display = 'block';

            // Default dates (ใช้ local formatter แทน toISOString)
            const today = new Date();
            const start = new Date(today.getFullYear(), today.getMonth(), 1);
            const end   = new Date(today.getFullYear(), today.getMonth()+1, 0);
            const payPeriodStartInput = document.getElementById('payPeriodStartInput');
            const payPeriodEndInput   = document.getElementById('payPeriodEndInput');
            const payDateInput = document.getElementById('payDateInput');

            payPeriodStartInput.value = toYMD(start);
            payPeriodEndInput.value   = toYMD(end);
            payDateInput.value        = toYMD(today);
            updatePayPeriod();

            // โหลด mapping script ให้ตรงโปรไฟล์ (ที่ถูก sync มาจากชื่อชีตแล้ว)
            const sel = document.getElementById('mappingProfile');
            currentProfile = (sel && sel.value) ? sel.value : currentProfile;
            await loadMappingScript(currentProfile);

            // Render mapping UI (ฟังก์ชันนี้อยู่ใน mapping_*.js)
            if (typeof showFieldMapping === 'function') {
                showFieldMapping();
            }
        }

        // ===== แสดง pay period string (ปลอดภัย, ไม่ใช้ Date แปลง) =====
        window.PAY_PERIOD_STRING = null;
        function updatePayPeriod(){
            const s = document.getElementById('payPeriodStartInput')?.value;
            const e = document.getElementById('payPeriodEndInput')?.value;
            const display = document.getElementById('generatedPayPeriod');
            if (s && e) {
                const sStr = toYMDslash(s), eStr = toYMDslash(e);
                const txt = `${sStr} - ${eStr}`;
                display.textContent = txt;
                display.className = 'badge bg-success fs-6';
                window.PAY_PERIOD_STRING = txt;
            } else {
                display.textContent = '-';
                display.className = 'badge bg-secondary fs-6';
                window.PAY_PERIOD_STRING = null;
            }
        }
        document.addEventListener('change', (e) => {
            if (!e.target) return;
            if (e.target.id === 'payPeriodStartInput' || e.target.id === 'payPeriodEndInput') updatePayPeriod();
        });

        // ===== สำรองไฟล์ก่อน import =====
        async function backupSelectedFile() {
            if (!window._selectedFile) return { ok: false, reason: 'no-file' };

            const companyName = (document.getElementById('companyNameInput')?.value || '').trim();
            // ✅ แก้: อ่านจาก unitName ถ้ามี, fallback departmentInput
            const unitName    = (document.getElementById('unitName')?.value ?? document.getElementById('departmentInput')?.value ?? '').trim();
            const payDate     = (document.getElementById('payDateInput')?.value || '');
            const profile     = (typeof currentProfile === 'string' && currentProfile) ? currentProfile : 'mid';
            const payPeriod   = (window.PAY_PERIOD_STRING || '').trim();

            let sheetName = '';
            let rowCount  = 0;
            try {
                if (window.excelMeta) {
                    sheetName = window.excelMeta.sheetName || '';
                    const start = window.excelMeta.dataStartIndex ?? 0;
                    if (Array.isArray(excelData) && excelData.length > start) {
                        rowCount = excelData.slice(start).filter(row => {
                            return Array.isArray(row) && row.some((cell, idx) => idx>1 && cell!=='' && cell!=null);
                        }).length;
                    }
                }
            } catch(_) {}

            const fd = new FormData();
            fd.append('excel_file', window._selectedFile);
            fd.append('profile', profile);
            fd.append('company_name', companyName);
            fd.append('unit_name', unitName); // ✅ ส่ง unit_name ให้ตรง
            fd.append('department', '');
            fd.append('pay_period', payPeriod); // ใช้สตริงช่วงวันที่
            fd.append('pay_date', payDate);
            fd.append('sheet_name', sheetName);
            fd.append('row_count', String(rowCount));
            fd.append('notes', 'Auto-backup from import_excel.php');
            fd.append('store_to_db', '1');

            try {
                const res = await fetch('backup.php?ajax=upload', { method: 'POST', body: fd });
                if (!res.ok) {
                    const txt = await res.text();
                    return { ok:false, message:`HTTP ${res.status}: ${txt}` };
                }
                const j = await res.json();
                if (j.success) {
                    window._backupId = j.id || null;
                    window._backupDone = true;
                    return { ok: true, id: window._backupId, duplicate: !!j.duplicate };
                }
                return { ok: false, message: j.message || 'upload failed' };
            } catch (err) {
                return { ok: false, error: err.message || String(err) };
            }
        }

        async function startImport() {
            const companyName = document.getElementById('companyNameInput').value.trim();
            // ✅ แก้: ใช้ unitName (fallback departmentInput)
            const unitName = (document.getElementById('unitName')?.value ?? document.getElementById('departmentInput')?.value ?? '').trim();
            const s = document.getElementById('payPeriodStartInput').value;
            const e = document.getElementById('payPeriodEndInput').value;
            const payDate = document.getElementById('payDateInput').value;

            if (!companyName) { Swal.fire({ title: 'กรุณากรอกชื่อบริษัท', icon: 'warning', confirmButtonColor: '#c70000' }); return; }
            if (!unitName)    { Swal.fire({ title: 'กรุณากรอกหน่วยงาน', icon: 'warning', confirmButtonColor: '#c70000' }); return; }
            if (!s || !e){ Swal.fire({ title: 'กรุณาเลือกช่วงประจำงวด', icon: 'warning', confirmButtonColor: '#c70000' }); return; }
            if (!payDate)     { Swal.fire({ title: 'กรุณาเลือกวันจ่าย', icon: 'warning', confirmButtonColor: '#c70000' }); return; }

            try {
                const bk = await backupSelectedFile();
                if (bk.ok) {
                    if (bk.duplicate) {
                        console.info('[Backup] Duplicate file exists, skip new upload.');
                        Swal.fire({ title:'มีสำเนาอยู่แล้ว', text:'ระบบพบไฟล์สำรองซ้ำในงวดนี้ จึงไม่อัปโหลดซ้ำ', icon:'info', timer:1200, showConfirmButton:false });
                    } else {
                        console.info('[Backup] Saved, id =', bk.id);
                        Swal.fire({ title:'สำรองไฟล์แล้ว', text:'ระบบได้เก็บสำเนาไฟล์สำหรับงวดนี้เรียบร้อย', icon:'success', timer:1200, showConfirmButton:false });
                    }
                } else {
                    console.warn('[Backup] failed:', bk.message || bk.error || bk.reason);
                }
            } catch (e) {
                console.warn('[Backup] exception:', e);
            }

            document.getElementById('step3').classList.remove('active');
            document.getElementById('step3').classList.add('completed');
            document.getElementById('step4').classList.add('active');
            document.getElementById('mapping-section').style.display = 'none';
            document.getElementById('import-section').style.display = 'block';
            document.querySelector('.progress-container').style.display = 'block';

            performImport();
        }

        async function performImport() {
            const log = document.getElementById('importLog');
            const progressBar = document.getElementById('progressBar');
            const progressText = document.getElementById('progressText');

            const { dataStartIndex, headers } = window.excelMeta;
            const mainHeaders = headers.combined;

            const rawRows = excelData.slice(dataStartIndex);
            const dataRows = rawRows.filter(row => row && row.length && row.some((cell, idx)=> idx>1 && cell!=='' && cell!=null));

            if (!dataRows.length) {
                log.innerHTML = '<div class="text-danger">❌ ไม่มีข้อมูลที่จะ Import</div>';
                return;
            }

            let imported = 0, errors = 0, skipped = 0;
            log.innerHTML = `<div class="text-success">เริ่มต้นการ Import ข้อมูล...</div>
                            <div class="text-info">พบข้อมูล ${dataRows.length} รายการ</div>
                            <div class="text-info">โปรไฟล์: ${currentProfile.toUpperCase()}</div>`;

            window.currentRowIndex = 0;

            for (let i=0;i<dataRows.length;i++) {
                const row = dataRows[i];
                window.currentRowIndex = i;

                // ฟังก์ชัน mapRowToDatabase มาจาก mapping_*.js
                 const payrollData = (typeof mapRowToDatabase === 'function')
                     ? mapRowToDatabase(mainHeaders, row, window.excelMeta) // << ส่ง meta เข้าไปด้วย
                     : null;

                // === ย้ำค่าจากฟอร์ม (กันหลุด) ===
                if (payrollData) {
                    // ใส่ pay_period/pay_date เหมือนเดิม
                    if (!('pay_period' in payrollData) || !payrollData.pay_period) {
                        payrollData.pay_period = window.PAY_PERIOD_STRING || '';
                    }
                    if (!('pay_date' in payrollData) || !payrollData.pay_date) {
                        payrollData.pay_date = document.getElementById('payDateInput')?.value || '';
                    }

                    // ✅ บังคับอัดค่า company_name / unit_name จากฟอร์มทุกครั้ง
                    const formCompany = document.getElementById('companyNameInput')?.value?.trim() || '';
                    const formUnit    = (document.getElementById('unitName')?.value ?? document.getElementById('departmentInput')?.value ?? '').trim();
                    payrollData.company_name = formCompany;
                    payrollData.unit_name    = formUnit;

                    // --- normalize date-only fields to YYYY-MM-DD (local) ---
                    const dateKeys = ['start_date','pay_date','pay_period_title','pay_date_title'];
                    dateKeys.forEach(k => {
                      if (!(k in payrollData) || !payrollData[k]) return;
                      const v = payrollData[k];

                      // ถ้าเป็น serial -> แปลงด้วยฐาน 1899-12-30 (กันเลื่อนวัน)
                      if (typeof v === 'number' || (typeof v === 'string' && /^\d{3,6}$/.test(v.trim()))) {
                        const ymd = excelSerialToYMDLocal(Number(v));
                        if (ymd) { payrollData[k] = ymd; return; }
                      }

                      const ymd2 = toYMD(v);
                      if (ymd2) payrollData[k] = ymd2;
                    });
                }

                if (!payrollData || !payrollData.employee_code || !payrollData.employee_name) {
                    skipped++; 
                    log.innerHTML += `<div class="text-warning">ข้าม: ข้อมูลไม่ครบ (แถวที่ ${i+1})</div>`;
                    continue;
                }

                try {
                    const endpoint = getImportEndpoint();
                    const res = await fetch(endpoint, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify(payrollData)
                    });

                    if (!res.ok) {
                        const txt = await res.text();
                        let msg = `HTTP ${res.status}`;
                        try { 
                            const j = JSON.parse(txt); 
                            msg += `: ${j.message || txt}`; 
                        } catch { 
                            msg += `: ${txt}`; 
                        }
                        throw new Error(msg);
                    }

                    const result = await res.json();
                    if (result.success) {
                        imported++;
                        log.innerHTML += `<div class="text-success">สำเร็จ: ${payrollData.employee_code} - ${payrollData.employee_name} (${result.action})</div>`;
                    } else {
                        errors++;
                        log.innerHTML += `<div class="text-danger">ข้อผิดพลาด: ${payrollData.employee_code}: ${result.message || 'Unknown error'}</div>`;
                    }
                } catch (err) {
                    errors++;
                    log.innerHTML += `<div class="text-danger">ข้อผิดพลาด แถว ${i+1} ${payrollData?.employee_code || ''}: ${err.message}</div>`;
                }

                const progress = Math.round(((i+1)/dataRows.length)*100);
                progressBar.style.width = progress + '%';
                progressText.textContent = progress + '%';
                log.scrollTop = log.scrollHeight;
                
            }

            showImportResults(imported, errors, skipped);
        }

        function showImportResults(imported, errors, skipped) {
            document.getElementById('step4').classList.remove('active');
            document.getElementById('step4').classList.add('completed');
            document.querySelector('.progress-container').style.display = 'none';
            document.getElementById('importResults').style.display = 'block';
            document.getElementById('importedCount').textContent = imported;
            document.getElementById('errorCount').textContent = errors;
            document.getElementById('skippedCount').textContent = skipped;

            if (errors === 0) {
                Swal.fire({
                    title: 'Import สำเร็จ!',
                    text: `นำเข้าสำเร็จ ${imported} รายการ`,
                    icon: 'success',
                    confirmButtonColor: '#28a745'
                });
            } else {
                Swal.fire({
                    title: 'Import เสร็จสิ้น',
                    html: `สำเร็จ: <strong>${imported}</strong> | ข้อผิดพลาด: <strong>${errors}</strong> | ข้าม: <strong>${skipped}</strong>`,
                    icon: 'warning',
                    confirmButtonColor: '#ffc107'
                });
            }
        }

        function resetImport() {
            document.querySelectorAll('.step').forEach(s => s.classList.remove('active','completed'));
            document.getElementById('step1').classList.add('active');
            document.getElementById('upload-section').style.display = 'block';
            document.getElementById('analysis-section').style.display = 'none';
            document.getElementById('mapping-section').style.display = 'none';
            document.getElementById('import-section').style.display = 'none';

            document.getElementById('companyNameInput').value = 'บริษัท เอส.ที.เอ็ม. โปร เซอร์วิส จำกัด';
            document.getElementById('departmentInput').value = 'คลังสินค้าโลตัส  ';
            document.getElementById('payPeriodStartInput').value = '';
            document.getElementById('payPeriodEndInput').value = '';
            document.getElementById('payDateInput').value = '';
            document.getElementById('contactPersonInput').value = '';
            document.getElementById('generatedPayPeriod').textContent = '-';
            document.getElementById('generatedPayPeriod').className = 'badge bg-secondary fs-6';
            window.PAY_PERIOD_STRING = null;

            const mp = document.getElementById('mappingProfile');
            if (mp) { mp.value = 'mid'; mp.removeAttribute('disabled'); }
            currentProfile = 'mid';

            workbook = null; 
            excelData = null; 
            fieldMapping = {}; 
            fileInput.value = ''; 
            window.excelMeta = null;

            window._selectedFile = null;
            window._backupId = null;
            window._backupDone = false;
        }

        // NEW: backToAnalysis เพื่อแก้ error not defined
        function backToAnalysis() {
            document.getElementById('step3').classList.remove('active');
            document.getElementById('step2').classList.add('active');
            document.getElementById('mapping-section').style.display = 'none';
            document.getElementById('analysis-section').style.display = 'block';
        }

        function downloadTemplate() {
            const templateData = [
                ['บริษัท  เอส.ที.เอ็ม. โปร เซอร์วิส  จำกัด'],
                ['หน่วยงาน  คลังสินค้าโลตัส ขอนแก่น'],
                [''],
                ['ที่','รหัส','ชื่อ - นามสกุล','วัน','ค่าแรง','วันทำงาน','','กักตัว Covid 19','','วันประเพณี','','OT 1','','OT 1.5','','รวมรายรับ','ประกันสังคม','รวมหัก','รับสุทธิ','เลขที่บัญชี','แผนก'],
                ['','','','เริ่มงาน','','วัน','จำนวนเงิน','วัน','จำนวนเงิน','วัน','จำนวนเงิน','ชม.','จำนวนเงิน','ชม.','จำนวนเงิน','','','','','',''],
                [1,'STM0001','ตัวอย่าง พนักงาน','2024-01-01',350,30,10500,0,0,0,0,0,0,4,262.5,10762.5,438,438,10324.5,'0123456789','Sorter']
            ];
            const ws = XLSX.utils.aoa_to_sheet(templateData);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'ก่อนSlip');
            XLSX.writeFile(wb, 'template_payroll_ก่อนSlip.xlsx');
        }

        // Bind globals
        window.proceedToMapping = proceedToMapping;
        window.backToAnalysis = backToAnalysis;
        window.startImport = startImport;
        window.resetImport = resetImport;
        window.downloadTemplate = downloadTemplate;

        // DOM ready
        document.addEventListener('DOMContentLoaded', function() {
            const globalSearch = document.getElementById('globalSearch');
            if (globalSearch) {
                globalSearch.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        const query = this.value.trim();
                        if (query) window.location.href = `search.php?q=${encodeURIComponent(query)}`;
                    }
                });
            }

            const mappingProfileEl = document.getElementById('mappingProfile');
            if (mappingProfileEl) {
                mappingProfileEl.addEventListener('change', async (e) => {
                    currentProfile = e.target.value || 'mid';
                    try {
                        await loadMappingScript(currentProfile);
                        fieldMapping = {};
                        if (typeof showFieldMapping === 'function') showFieldMapping();
                    } catch (err) {
                        Swal.fire({ 
                            title: 'เกิดข้อผิดพลาด', 
                            text: err.message, 
                            icon: 'error', 
                            confirmButtonColor: '#c70000' 
                        });
                    }
                });
            }
        });
    </script>
    
<?php if (isset($_GET['tour']) && $_GET['tour']==='import'): ?>
  <!-- Intro.js -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intro.js/minified/introjs.min.css">
  <script src="https://cdn.jsdelivr.net/npm/intro.js/minified/intro.min.js"></script>

  <script>
  (function(){
    /* ================= THEME (Kanit + สีแดง STM) ================= */
    (function injectOnce(){
      if (document.getElementById('intro-kanit-red-style')) return;
      if (!document.querySelector('link[href*="Kanit"]')) {
        const f=document.createElement('link');
        f.rel='stylesheet';
        f.href='https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap';
        document.head.appendChild(f);
      }
      const css=`
        .introjs-tooltip, .introjs-tooltip *{font-family:'Kanit',sans-serif!important}
        .introjs-progress .introjs-progressbar{background:#c70000!important}
        .introjs-nextbutton,.introjs-donebutton{background:#c70000!important;border-color:#a50000!important;color:#fff!important;border-radius:10px}
        .introjs-prevbutton,.introjs-skipbutton{background:#fff!important;color:#c70000!important;border:1px solid #c70000!important;border-radius:10px}
        .introjs-helperLayer{border:2px solid #c70000!important;border-radius:12px!important}
        body.tour-lockback .introjs-prevbutton,
        body.tour-lockback .introjs-skipbutton{display:none!important}
        .introjs-loading-step .introjs-tooltiptext:before{
          content:'';display:inline-block;width:1em;height:1em;border:2px solid #c70000;border-right-color:transparent;border-radius:50%;
          margin-right:.5rem;vertical-align:-2px;animation:introspin .8s linear infinite;
        }
        @keyframes introspin{to{transform:rotate(360deg)}}
      `;
      const s=document.createElement('style'); s.id='intro-kanit-red-style'; s.textContent=css; document.head.appendChild(s);
    })();

    function tourInstance(){
      try{ if (typeof introJs==='object' && typeof introJs.tour==='function') return introJs.tour(); }catch(e){}
      return introJs(); // legacy
    }
    function getStepIndex(t){
      if (typeof t.currentStep==='function'){ try{ return t.currentStep(); }catch(_){ } }
      return (typeof t._currentStep==='number') ? t._currentStep : 0;
    }

    let injected=false;
    function injectDemoFile(){
      if (injected) return; injected=true;

      const mainHeaders=['ที่','รหัส','ชื่อ - นามสกุล','วัน','ค่าแรง','รวมรายรับ','ประกันสังคม','รวมหัก','รับสุทธิ','เลขที่บัญชี','แผนก'];
      const subHeaders=['','','เริ่มงาน','','','','','','','',''];
      const rows=[
        [1,'STM0001','ตัวอย่าง พนักงานหนึ่ง','2024-01-01',350,10762.5,438,438,10324.5,'0123456789','Sorter'],
        [2,'STM0002','ตัวอย่าง พนักงานสอง','2024-01-03',350,9860,438,438,9422,'1234567890','Picker'],
        [3,'STM0003','ตัวอย่าง พนักงานสาม','2024-01-05',350,11200,438,438,10762,'9876543210','Checker']
      ];
      const combined = mainHeaders.map((m,i)=>{ const s=(subHeaders[i]||'').trim(); return (s&&s!==m)?`${m}_${s}`:m; });

      window.workbook = null;
      window.excelData = rows.slice();
      window.excelMeta = {
        sheetName:'ก่อนSlip', headerRowIndex:3, subHeaderRowIndex:4, dataStartIndex:0,
        headers:{ main:mainHeaders, sub:subHeaders, combined }, headerMap:{}
      };

      if (typeof window.showAnalysisResults==='function') {
        window.showAnalysisResults('ก่อนSlip', combined, rows, mainHeaders, subHeaders);
      } else {
        document.getElementById('step1')?.classList.remove('active');
        document.getElementById('step1')?.classList.add('completed');
        document.getElementById('step2')?.classList.add('active');
        document.getElementById('upload-section').style.display='none';
        document.getElementById('analysis-section').style.display='block';
      }
    }

    function showImportDemo(){
      const s3=document.getElementById('step3'), s4=document.getElementById('step4');
      s3&&s3.classList.remove('active'); s3&&s3.classList.add('completed'); s4&&s4.classList.add('active');
      const map=document.getElementById('mapping-section'), imp=document.getElementById('import-section');
      if (map) map.style.display='none'; if (imp) imp.style.display='block';
      document.querySelector('#import-section .progress-container').style.display='block';

      const bar=document.getElementById('progressBar'), txt=document.getElementById('progressText');
      const log=document.getElementById('importLog');
      log.innerHTML=`
        <div class="text-success">เริ่มต้นการ Import ข้อมูล... (โหมดสาธิต)</div>
        <div class="text-info">พบข้อมูล 3 รายการ</div>
        <div class="text-info">โปรไฟล์: LOTUS</div>`;

      let p=0; const timer=setInterval(()=>{
        p+=Math.floor(Math.random()*15)+5; if (p>100) p=100;
        bar.style.width=p+'%'; txt.textContent=p+'%';
        if (p>=25 && !log.__25){ log.__25=true; log.innerHTML+=`<div class="text-success">สำเร็จ: STM0001 - ตัวอย่าง พนักงานหนึ่ง (insert)</div>`; }
        if (p>=55 && !log.__55){ log.__55=true; log.innerHTML+=`<div class="text-success">สำเร็จ: STM0002 - ตัวอย่าง พนักงานสอง (insert)</div>`; }
        if (p>=85 && !log.__85){ log.__85=true; log.innerHTML+=`<div class="text-success">สำเร็จ: STM0003 - ตัวอย่าง พนักงานสาม (insert)</div>`; }
        log.scrollTop=log.scrollHeight;
        if (p>=100){
          clearInterval(timer);
          document.getElementById('importResults').style.display='block';
          document.getElementById('importedCount').textContent='3';
          document.getElementById('errorCount').textContent='0';
          document.getElementById('skippedCount').textContent='0';
        }
      }, 480);
    }

    function goToPayrollListTour(){
      try {
        const btn = document.querySelector('#importResults a[href*="stm_salary_slip/admin/js/tours/payroll_list.php"]');
        let url;
        if (btn && btn.href) { url = new URL(btn.href); }
        else { url = new URL('payroll_list.php', window.location.href); }
        url.searchParams.set('tour', 'list');
        window.location.href = url.toString();
        return;
      } catch (e) {
        var path = window.location.pathname.replace(/\/[^\/]*$/, '/payroll_list.php');
        window.location.href = path + '?tour=list';
      }
    }

    const IDX_LOADER=2, IDX_MAPPING_INT=8, IDX_PROGRESS_IN=12;

    document.addEventListener('DOMContentLoaded', function(){
      (function patchResultLink(){
        const btn = document.querySelector('#importResults a[href*="payroll_list.php"]');
        if (!btn) return;
        try{
          const u = new URL(btn.getAttribute('href'), location.origin);
          u.searchParams.set('tour','list');
          btn.setAttribute('href', u.pathname + '?' + u.searchParams.toString());
        }catch(e){}
      })();

      const elUpload = document.querySelector('#upload-section #uploadZone') || document.getElementById('upload-section');

      const steps = [
        { intro:'ยินดีต้อนรับสู่ <b>คู่มือ Import ข้อมูลเงินเดือน</b>! โหมดสาธิตไม่ต้องอัปโหลดไฟล์จริง' },
        { element: elUpload, position:'bottom', intro:'ขั้นตอนที่ 1: <b>เลือกไฟล์ Excel</b> — ในโหมดสาธิตให้กด <b>ถัดไป</b> ได้เลย' },
        { intro:'กำลังเปิดหน้าตรวจสอบข้อมูล…' },
        { element: document.getElementById('fileStats'), position:'top',  intro:'สรุป <b>ชื่อชีต / จำนวนคอลัมน์ / จำนวนพนักงาน</b>' },
        { element: document.getElementById('validationMessages'), position:'top', intro:'ดู <b>ข้อผิดพลาด/คำเตือน</b> (ถ้ามี)' },
        { element: document.getElementById('previewTable'), position:'top', intro:'ตัวอย่างข้อมูลส่วนหนึ่งเพื่อความมั่นใจ' },
        { element: document.querySelector('#analysis-section .btn-import'), position:'left', intro:'กด <b>ดำเนินการต่อ</b> เพื่อไปตั้งค่าบริษัทและโปรไฟล์' },
        { intro:'กำลังเปิดหน้าตั้งค่า/Mapping ให้…' },
        { element: document.querySelector('#mapping-section .company-info-card') || document.getElementById('mapping-section'), position:'top', intro:'กรอก <b>บริษัท/หน่วยงาน/ช่วงงวด/วันจ่าย</b>' },
        { element: document.getElementById('mappingProfile'), position:'top', intro:'เลือก <b>โปรไฟล์การ Mapping</b> (Lotus/Hitachi/Mid)' },
        { element: document.querySelector('#mapping-section .btn-import'), position:'left', intro:'กด <b>เริ่ม Import ข้อมูล</b> เพื่อไปดูความคืบหน้า (โหมดสาธิต)' },
        { intro:'กำลังแสดงหน้าความคืบหน้า…' },
        { element: document.querySelector('#import-section .progress') || document.getElementById('progressBar'), position:'top', intro:'ดู <b>Progress</b> และ <b>Log</b> ของการนำเข้า' },
        { element: document.getElementById('importResults'), position:'top', intro:'จบขั้นตอน: <b>สรุปผล</b> และกด <b>ดูข้อมูลที่นำเข้า</b> เพื่อไปหน้ารายการ' }
      ];

      const tour = tourInstance();
      tour.setOptions({
        steps,
        showProgress:true,
        nextLabel:'ถัดไป', prevLabel:'ย้อนกลับ', doneLabel:'เสร็จสิ้น', skipLabel:'ข้าม',
        exitOnEsc:false, exitOnOverlayClick:false
      });

      let lockBack=false;
      document.addEventListener('keydown', function(e){
        if (!lockBack) return;
        if (e.key==='ArrowLeft'){ e.stopPropagation(); e.preventDefault(); }
      }, true);

      tour.onbeforechange(function(){
        const i = getStepIndex(tour);

        if (i===IDX_LOADER && !injected){
          lockBack = true;
          document.body.classList.add('tour-lockback');
          injectDemoFile();
          setTimeout(()=>{ tour.refresh && tour.refresh(); tour.nextStep(); }, 600);
        }

        if (i>=IDX_MAPPING_INT && document.getElementById('mapping-section')?.style.display==='none'){
          if (typeof window.proceedToMapping==='function'){ window.proceedToMapping(); }
          setTimeout(()=> tour.refresh && tour.refresh(), 80);
        }

        if (i===IDX_PROGRESS_IN){
          showImportDemo();
          setTimeout(()=> tour.refresh && tour.refresh(), 50);
        }
      });

      tour.oncomplete(goToPayrollListTour);

      tour.start();
    });
  })();
  </script>
<?php endif; ?>

</body>
</html>
