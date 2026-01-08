<?php
// admin/widget/sidebar.php
// Left Sidebar with Permission Access Control

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

$user_type = isset($_SESSION['user_type']) ? (int)$_SESSION['user_type'] : 1;

// กำหนดหน้าปัจจุบัน สำหรับ highlight menu
$current_page = basename($_SERVER['PHP_SELF'], '.php');

// ---- Permission Matrix ----
// ใช้ "slug" เป็นคีย์ของเมนู เพื่อเช็คสิทธิ์แสดงผล
$PERMISSIONS = [
    9999 => ['*','problem'], // superadmin: ทุกอย่าง
    999  => ['dashboard','users','import_excel','payroll_list','active_sessions','backup','help','contact'],
    1    => ['dashboard','import_excel','payroll_list','help','contact'],
];

// helper ตรวจสอบสิทธิ์
function canAccess($slug) {
    global $user_type, $PERMISSIONS;
    $allow = $PERMISSIONS[$user_type] ?? [];
    if (in_array('*', $allow, true)) return true;
    return in_array($slug, $allow, true);
}

// helper สำหรับ active menu
function isActiveMenu($page_name) {
    global $current_page;
    return $current_page === $page_name ? 'active' : '';
}

// helper เช็คว่ามีเมนูลูกที่เข้าถึงได้อย่างน้อย 1 รายการ
function sectionVisible($slugs = []) {
    foreach ($slugs as $s) {
        if (canAccess($s)) return true;
    }
    return false;
}
?>

<!-- Left Sidebar -->
<nav class="sidebar" id="sidebar">
    <div class="sidebar-menu">
        <!-- หน้าหลัก -->
        <?php if (canAccess('dashboard')): ?>
        <div class="menu-section">หน้าหลัก</div>
        <a href="dashboard" class="menu-item <?= isActiveMenu('dashboard') ?>">
            <i class="fas fa-tachometer-alt"></i>
            <span>Dashboard</span>
        </a>
        <?php endif; ?>

        <!-- จัดการผู้ใช้ -->
        <?php if (sectionVisible(['users'])): ?>
        <div class="menu-section">จัดการผู้ใช้</div>
        <?php if (canAccess('users')): ?>
        <a href="users" class="menu-item <?= isActiveMenu('users') ?>">
            <i class="fas fa-users"></i>
            <span>ผู้ใช้งาน</span>
        </a>
        <?php endif; ?>
        <?php endif; ?>

        <!-- เงินเดือน -->
        <?php if (sectionVisible(['import_excel','payroll_list'])): ?>
        <div class="menu-section">เงินเดือน</div>
        <?php if (canAccess('import_excel')): ?>
        <a href="import_excel" class="menu-item <?= isActiveMenu('import_excel') ?>">
            <i class="fas fa-file-excel"></i>
            <span>Import ข้อมูลเงินเดือน</span>
        </a>
        <?php endif; ?>
        <?php if (canAccess('payroll_list')): ?>
        <a href="payroll_list" class="menu-item <?= isActiveMenu('payroll_list') ?>">
            <i class="fas fa-chart-line"></i>
            <span>รายงานเงินเดือน</span>
        </a>
        <?php endif; ?>
        <?php endif; ?>


        <!-- ระบบ -->
        <?php if (sectionVisible(['logs','active_sessions','system_settings','backup'])): ?>
        <div class="menu-section">ระบบ</div>
        <?php if (canAccess('logs')): ?>
        <a href="logs" class="menu-item <?= isActiveMenu('logs') ?>">
            <i class="fas fa-list-alt"></i>
            <span>บันทึกการใช้งาน</span>
        </a>
        <?php endif; ?>
        <!-- <?php if (canAccess('active_sessions')): ?>
        <a href="active_sessions.php" class="menu-item <?= isActiveMenu('active_sessions') ?>">
            <i class="fas fa-shield-alt"></i>
            <span>เซสชันที่ใช้งาน</span>
        </a>
        <?php endif; ?> -->
        <!-- <?php if (canAccess('system_settings')): ?>
        <a href="system_settings.php" class="menu-item <?= isActiveMenu('system_settings') ?>">
            <i class="fas fa-cogs"></i>
            <span>การตั้งค่าระบบ</span>
        </a>
        <?php endif; ?> -->
        <?php if (canAccess('backup')): ?>
        <a href="backup" class="menu-item <?= isActiveMenu('backup') ?>">
            <i class="fas fa-database"></i>
            <span>สำรองข้อมูล</span>
        </a>
        <?php endif; ?>

        <?php if (canAccess('problem')): ?>
        <a href="problem" class="menu-item <?= isActiveMenu('problem') ?>">
        <i class="fas fa-bug"></i>
        <span>บันทึกการใช้งาน (ปัญหา)</span>
        </a>
        <?php endif; ?>
        

        <?php endif; ?>

        <!-- ช่วยเหลือ -->
        <?php if (sectionVisible(['help','contact'])): ?>
        <div class="menu-section">ช่วยเหลือ</div>
        <?php if (canAccess('help')): ?>
        <a href="tutorial" class="menu-item <?= isActiveMenu('help') ?>">
            <i class="fas fa-question-circle"></i>
            <span>คู่มือการใช้งาน</span>
        </a>
        <?php endif; ?>
        <?php if (canAccess('contact')): ?>
        <a href="help" class="menu-item <?= isActiveMenu('contact') ?>">
            <i class="fas fa-envelope"></i>
            <span>ติดต่อสนับสนุน</span>
        </a>
        <?php endif; ?>
        <?php endif; ?>

        <!-- เวอร์ชัน -->
        <div class="sidebar-footer">
            <div class="version-info">
                <small class="text-muted">
                    <i class="fas fa-code-branch me-1"></i>
                    เวอร์ชัน 1.2.2
                </small>
            </div>
        </div>
    </div>
</nav>

<!-- Mobile sidebar overlay -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<style>
/* (คงสไตล์ทั้งหมดจากของเดิม) */
.sidebar {
    position: fixed;
    top: var(--topbar-height);
    left: 0;
    width: var(--sidebar-width);
    height: calc(100vh - var(--topbar-height));
    background: white;
    box-shadow: var(--card-shadow);
    z-index: 999;
    overflow-y: auto;
    transition: all 0.3s ease;
    scrollbar-width: thin;
    scrollbar-color: rgba(199, 0, 0, 0.3) transparent;
}
.sidebar::-webkit-scrollbar{width:6px;}
.sidebar::-webkit-scrollbar-track{background:transparent;}
.sidebar::-webkit-scrollbar-thumb{background:rgba(199,0,0,.3);border-radius:3px;}
.sidebar::-webkit-scrollbar-thumb:hover{background:rgba(199,0,0,.5);}
.sidebar-menu{padding:1rem 0;}
.menu-section{padding:1rem 1.5rem .5rem;font-size:.8rem;font-weight:600;color:#6c757d;text-transform:uppercase;letter-spacing:.5px;margin-top:.5rem;}
.menu-section:first-child{margin-top:0;}
.menu-item{display:flex;align-items:center;padding:.75rem 1.5rem;color:#495057;text-decoration:none;transition:all .3s ease;border-left:3px solid transparent;position:relative;animation:slideInLeft .3s ease;}
.menu-item:hover{background:rgba(199,0,0,.05);color:var(--primary-red);border-left-color:rgba(199,0,0,.3);}
.menu-item.active{background:rgba(199,0,0,.1);color:var(--primary-red);border-left-color:var(--primary-red);font-weight:500;}
.menu-item i{width:20px;margin-right:.75rem;text-align:center;font-size:.9rem;}
.menu-item span{flex:1;font-size:.9rem;}
.sidebar-footer{position:absolute;bottom:0;left:0;right:0;padding:1rem 1.5rem;border-top:1px solid #e9ecef;background:#f8f9fa;}
.version-info{text-align:center;}
.sidebar-overlay{display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,.5);z-index:998;}
@media (max-width:768px){
  .sidebar{transform:translateX(-100%);}
  .sidebar.mobile-open{transform:translateX(0);}
  .sidebar-overlay.show{display:block;}
}
@keyframes slideInLeft{from{opacity:0;transform:translateX(-20px);}to{opacity:1;transform:translateX(0);}}
.sidebar.collapsed{width:70px;}
.sidebar.collapsed .menu-section,
.sidebar.collapsed .menu-item span,
.sidebar.collapsed .sidebar-footer{display:none;}
.sidebar.collapsed .menu-item{justify-content:center;padding:1rem;}
.sidebar.collapsed .menu-item i{margin-right:0;}
</style>

<script>
// Close sidebar on mobile after clicking a menu item
document.querySelectorAll('.menu-item').forEach(item => {
    item.addEventListener('click', function() {
        if (window.innerWidth <= 768) {
            setTimeout(() => { toggleSidebar(); }, 200);
        }
    });
});

window.addEventListener('resize', function() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    if (window.innerWidth > 768) {
        sidebar.classList.remove('mobile-open');
        overlay.classList.remove('show');
    }
});

// Tooltip for collapsed (future feature)
function initSidebarTooltips() {
    if (document.querySelector('.sidebar.collapsed')) {
        const menuItems = document.querySelectorAll('.sidebar.collapsed .menu-item');
        menuItems.forEach(item => {
            const text = item.querySelector('span')?.textContent;
            if (text) {
                item.setAttribute('title', text);
                item.setAttribute('data-bs-toggle', 'tooltip');
                item.setAttribute('data-bs-placement', 'right');
            }
        });
    }
}
</script>
