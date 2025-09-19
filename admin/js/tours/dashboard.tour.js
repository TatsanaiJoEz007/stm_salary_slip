// admin/js/tours/dashboard.tour.js
// ต้องมี Intro.js โหลดก่อน (CSS + JS)
// แนะนำให้มี <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">

(function () {
  // --- Inject Kanit + Red theme for Intro.js (once) ---
  (function injectIntroThemeOnce() {
    if (document.getElementById('intro-kanit-red-style')) return;

    // ถ้ายังไม่มีลิงก์ฟอนต์ Kanit ให้ใส่เพิ่ม (กันพลาด)
    if (!document.querySelector('link[href*="fonts.googleapis.com"][href*="Kanit"]')) {
      const f = document.createElement('link');
      f.rel = 'stylesheet';
      f.href = 'https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap';
      document.head.appendChild(f);
    }

    const css = `
      .introjs-tooltip,
      .introjs-tooltip * {
        font-family: 'Kanit', sans-serif !important;
      }
      /* Progress bar สีแดง */
      .introjs-progress .introjs-progressbar {
        background-color: #c70000 !important;
      }
      /* ปุ่มโทนแดง */
      .introjs-button {
        font-family: 'Kanit', sans-serif !important;
        border-radius: 10px !important;
      }
      .introjs-nextbutton,
      .introjs-donebutton {
        background: #c70000 !important;
        border-color: #a50000 !important;
        color: #fff !important;
      }
      .introjs-prevbutton,
      .introjs-skipbutton {
        background: #fff !important;
        color: #c70000 !important;
        border: 1px solid #c70000 !important;
      }
      /* วง highlight ให้มีกรอบแดง */
      .introjs-helperLayer {
        border: 2px solid #c70000 !important;
        border-radius: 12px !important;
      }
    `;
    const style = document.createElement('style');
    style.id = 'intro-kanit-red-style';
    style.textContent = css;
    document.head.appendChild(style);
  })();

  // Helper: เลือก element แบบยืดหยุ่น (หลาย fallback)
  function pick(selectors) {
    for (const s of selectors) {
      const el = document.querySelector(s);
      if (el) return el;
    }
    return null;
  }

  // Helper: push step ถ้ามี element
  function pushIf(steps, element, intro, position) {
    if (element) {
      steps.push({ element, intro, position });
    }
  }

  window.startDashboardTour = function () {
    const steps = [];

    // 0) Welcome
    steps.push({
      intro:
        'ยินดีต้อนรับสู่คู่มือหน้า <b>Dashboard</b>! เราจะพาแนะนำจุดสำคัญให้รู้จักอย่างรวดเร็ว',
    });

    // 1) ชื่อหน้า + วันที่ปัจจุบัน
    pushIf(
      steps,
      pick(['.main-content h2.mb-1', '.main-content h2', 'h2']),
      'หัวข้อหลักของหน้า พร้อมคำอธิบายสั้น ๆ และวันที่ปัจจุบันอยู่ทางขวา',
      'bottom'
    );

    // 2) การ์ดหน่วยงาน (Top 4)
    pushIf(
      steps,
      pick(['.stats-grid .stat-card', '.stat-card', '.stats-grid']),
      'การ์ดสถิติหน่วยงาน (Top 4) แสดงชื่อหน่วยงานและจำนวนคน',
      'top'
    );

    // 3) กราฟ 7 วัน (line)
    pushIf(
      steps,
      document.getElementById('loginChart'),
      'กราฟสถิติการเข้าดูสลิปเงินเดือนย้อนหลัง 7 วัน',
      'top'
    );

    // 4) กราฟสัดส่วนหน่วยงาน (doughnut)
    pushIf(
      steps,
      document.getElementById('userTypeChart'),
      'สัดส่วนผู้ใช้งานแยกตามหน่วยงาน (Doughnut)',
      'left'
    );

    // 5) สถิติด่วน (Quick Stats) ใน Right Sidebar
    // จะเลือกทั้งกล่องรวม หรือเอากล่องแรกก็ได้
    const quickStatsWrap = pick(['.right-sidebar .quick-stats', '.right-sidebar']);
    const quickStatItem  = pick(['.right-sidebar .quick-stat-item']);
    pushIf(
      steps,
      quickStatsWrap || quickStatItem,
      'สถิติด่วน: แสดงจำนวนผู้ใช้งานระบบวันนี้ และจำนวนการเข้าใช้งานรวมของวันนี้',
      'left'
    );

    // 6) กิจกรรมล่าสุด (Right Sidebar)
    const recentRight = pick(['.right-sidebar .recent-activity']);
    if (recentRight) {
      steps.push({
        element: recentRight,
        position: 'left',
        intro:
          'กิจกรรมล่าสุด (แถบขวา): แสดงพฤติกรรมการเข้าดูล่าสุด 10 รายการ พร้อมรหัส/ชื่อพนักงาน เวลา และจำนวนเข้าชมรวม',
      });
    }

    // 7) กิจกรรมล่าสุด (สรุปในตารางหลัก)
    const recentTable = pick(['.activity-table', '.dashboard-card table']);
    pushIf(
      steps,
      recentTable,
      'กิจกรรมล่าสุด (สรุป): ตารางภาพรวมกิจกรรมล่าสุดในหน้า main สำหรับการดูรวมแบบรวดเร็ว',
      'top'
    );

    introJs()
      .setOptions({
        nextLabel: 'ถัดไป',
        prevLabel: 'ย้อนกลับ',
        doneLabel: 'เสร็จสิ้น',
        skipLabel: 'ข้าม',
        showProgress: true,
        steps,
      })
      .start();
  };
})();
