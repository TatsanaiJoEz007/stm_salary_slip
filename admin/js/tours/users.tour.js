// admin/js/tours/users.tour.js
// ต้องมี Intro.js โหลดก่อน (CSS + JS)

(function () {
  // ---------- Theme: Kanit + Red Progress (inject once) ----------
  (function injectIntroThemeOnce() {
    if (document.getElementById('intro-kanit-red-style')) return;

    if (!document.querySelector('link[href*="fonts.googleapis.com"][href*="Kanit"]')) {
      const f = document.createElement('link');
      f.rel = 'stylesheet';
      f.href = 'https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap';
      document.head.appendChild(f);
    }

    const css = `
      .introjs-tooltip, .introjs-tooltip * { font-family:'Kanit',sans-serif !important; }
      .introjs-progress .introjs-progressbar { background-color:#c70000 !important; } /* แดง */
      .introjs-button { font-family:'Kanit',sans-serif !important; border-radius:10px !important; }
      .introjs-nextbutton, .introjs-donebutton {
        background:#c70000 !important; border-color:#a50000 !important; color:#fff !important;
      }
      .introjs-prevbutton, .introjs-skipbutton {
        background:#fff !important; color:#c70000 !important; border:1px solid #c70000 !important;
      }
      .introjs-helperLayer { border:2px solid #c70000 !important; border-radius:12px !important; }
    `;
    const style = document.createElement('style');
    style.id = 'intro-kanit-red-style';
    style.textContent = css;
    document.head.appendChild(style);
  })();

  // ---------- Helpers ----------
  function pick(selectors) {
    for (const s of selectors) {
      const el = document.querySelector(s);
      if (el) return el;
    }
    return null;
  }
  function pushIf(steps, element, intro, position) {
    if (element) steps.push({ element, intro, position });
  }

  // ---------- Main ----------
  window.startUsersTour = function () {
    const steps = [];

    // 0) Welcome
    steps.push({
      intro: 'ยินดีต้อนรับสู่ <b>คู่มือหน้าจัดการผู้ใช้งาน</b>! มาดูจุดสำคัญต่าง ๆ กันแบบรวดเร็วครับ',
    });

    // 1) ส่วนหัวหน้า (หัวข้อ/ปุ่มเพิ่ม)
    const headerTitle = pick(['.page-header h2', 'h2']);
    pushIf(
      steps,
      headerTitle,
      'หัวข้อหลักของหน้า พร้อมคำอธิบายสั้น ๆ ด้านล่าง',
      'bottom'
    );

    // 2) การ์ดสถิติ (Total/Active/Inactive/New Today)
    const firstStat = pick(['.stats-grid .stat-item', '.stats-grid']);
    pushIf(
      steps,
      firstStat,
      'การ์ดสถิติภาพรวม: ผู้ใช้งานทั้งหมด, ใช้งานอยู่, ปิดใช้งาน และผู้ใช้ที่ถูกเพิ่มวันนี้',
      'top'
    );

    // 3) ปุ่ม "เพิ่มผู้ใช้งาน"
    const addBtn = document.getElementById('btnAddUser');
    pushIf(
      steps,
      addBtn,
      'กดที่นี่เพื่อเปิดฟอร์ม <b>เพิ่มผู้ใช้งานใหม่</b> — ระบบจะกำหนดรหัสผ่านเริ่มต้นและสถานะรอเปิดใช้งานให้',
      'left'
    );

    // 4) แบบฟอร์ม "กรองรายการ"
    const filterForm = document.getElementById('usersFilterForm') || pick(['.table-controls form']);
    pushIf(
      steps,
      filterForm,
      'ส่วน <b>กรองรายการ</b> สามารถค้นหา/กรองตามสิทธิ์ (Role) และสถานะ (Status) ได้',
      'bottom'
    );

    // 5) หัวตารางรายชื่อผู้ใช้งาน
    const tableHead = pick(['#usersTable thead', '.users-table thead', '.users-table']);
    pushIf(
      steps,
      tableHead,
      'ตารางรายชื่อผู้ใช้งาน: รูปภาพ, ชื่อ-อีเมล, สิทธิ์, เบอร์โทร, สถานะ, วันที่สร้าง และเครื่องมือจัดการ',
      'bottom'
    );

    // 6) ตัวอย่างแถว: สถานะผู้ใช้ (Badge)
    const statusBadge = pick(['#usersTable .status .status-badge', '.users-table .status .status-badge']);
    pushIf(
      steps,
      statusBadge,
      'ป้ายสถานะ (Badge): <b>ใช้งานอยู่</b>, <b>ปิดใช้งาน</b>, หรือ <b>รอเปิดใช้งาน</b>',
      'top'
    );

    // 7) ตัวอย่างแถว: ปุ่มจัดการ (เปิด/ปิดใช้งาน, ลบ)
    const actionsCell = pick(['#usersTable .actions .btn-group', '.users-table .actions .btn-group', '.users-table .actions']);
    pushIf(
      steps,
      actionsCell,
      'ปุ่มจัดการ: สลับเปิด/ปิดใช้งาน และลบผู้ใช้ (ระบบป้องกันการแก้ไข/ลบ Superadmin และบัญชีของตัวเอง)',
      'left'
    );

    introJs().setOptions({
      nextLabel: 'ถัดไป',
      prevLabel: 'ย้อนกลับ',
      doneLabel: 'เสร็จสิ้น',
      skipLabel: 'ข้าม',
      showProgress: true,
      steps,
    }).start();
  };
})();
