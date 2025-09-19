/* payroll_list.tour.js */
'use strict';

/* ===== Theme Kanit + โทนแดง (กันโหลดซ้ำด้วย id) ===== */
(function injectIntroTheme(){
  if (document.getElementById('intro-kanit-red-style')) return;
  if (!document.querySelector('link[href*="Kanit"]')) {
    const f=document.createElement('link');
    f.rel='stylesheet';
    f.href='https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap';
    document.head.appendChild(f);
  }
  const css = `
    .introjs-tooltip, .introjs-tooltip *{font-family:'Kanit',sans-serif!important}
    .introjs-progress .introjs-progressbar{background:#c70000!important}
    .introjs-nextbutton,.introjs-donebutton{background:#c70000!important;border-color:#a50000!important;color:#fff!important;border-radius:10px}
    .introjs-prevbutton,.introjs-skipbutton{background:#fff!important;color:#c70000!important;border:1px solid #c70000!important;border-radius:10px}
    .introjs-helperLayer{border:2px solid #c70000!important;border-radius:12px!important}
  `;
  const s=document.createElement('style');
  s.id='intro-kanit-red-style';
  s.textContent=css;
  document.head.appendChild(s);
})();

/* ===== รองรับ Intro.js v7 (.tour()) และรุ่นเก่า (introJs()) ===== */
function tourInstance(){
  const g = window.introJs;
  if (!g) throw new Error('Intro.js not found');
  if (typeof g.tour === 'function') return g.tour();   // v7+
  if (typeof g === 'function') return g();             // legacy (v5/v6)
  throw new Error('Unsupported Intro.js build');
}

/* ===== Helpers ===== */
const q = sel => document.querySelector(sel);
const exists = sel => !!q(sel);

/* ===== เริ่มทัวร์หน้า "รายการข้อมูลเงินเดือน" ===== */
function startPayrollListTour(){
  const url = new URL(location.href);
  if (url.searchParams.get('tour') !== 'list') return; // เปิดเฉพาะเมื่อมี ?tour=list

  // เก็บ element ที่จะใช้ชี้
  const elSearch     = q('input[name="search"]');
  const elPeriod     = q('select[name="pay_period"]');
  const elCompany    = q('select[name="company"]');
  const elUnit       = q('select[name="unit"]');
  const elDept       = q('select[name="department"]');
  const elTable      = q('.data-table-card table');
  const elFirstRow   = q('.data-table-card tbody tr');
  const elBtnsGroup  = elFirstRow ? elFirstRow.querySelector('.btn-group') : null;
  const btnView      = elBtnsGroup ? elBtnsGroup.querySelector('.js-view') : null;
  const btnEdit      = elBtnsGroup ? elBtnsGroup.querySelector('.js-edit') : null;
  const btnSlip      = elBtnsGroup ? elBtnsGroup.querySelector('.js-slip') : null;
  const btnDel       = elBtnsGroup ? elBtnsGroup.querySelector('.js-del') : null;
  const btnImport    = q('a[href="import_excel.php"]');

  let steps = [
    { intro: 'ยินดีต้อนรับสู่หน้ารายการเงินเดือน! มาดูวิธีค้นหา/จัดการกันแบบทีละขั้นนะครับ' },
    ...(exists('.search-form')
      ? [{ element: q('.search-form'), position:'bottom',
           intro: 'ส่วนฟิลเตอร์ค้นหา: ใส่คำค้น, เลือกงวด/บริษัท/หน่วยงาน/แผนก แล้วระบบจะกรองรายการให้ทันที' }]
      : []),
    ...(elSearch ? [{ element: elSearch, position:'bottom', intro: 'พิมพ์รหัสหรือชื่อพนักงานที่นี่' }] : []),
    ...(elPeriod ? [{ element: elPeriod, position:'bottom', intro: 'เลือก “งวดจ่าย” เพื่อดูรายการเฉพาะงวดนั้น' }] : []),
    ...(elCompany ? [{ element: elCompany, position:'bottom', intro: 'กรองตาม “บริษัท”' }] : []),
    ...(elUnit ? [{ element: elUnit, position:'bottom', intro: 'กรองตาม “หน่วยงาน”' }] : []),
    ...(elDept ? [{ element: elDept, position:'bottom', intro: 'กรองตาม “แผนก”' }] : []),
    ...(elTable ? [{ element: elTable, position:'top',
           intro: 'ตารางจะแสดงรหัส/ชื่อ/หน่วยงาน/งวด/ยอดต่าง ๆ และผู้สร้างรายการ' }] : []),
    ...(btnView ? [{ element: btnView, position:'left',  intro: 'กดปุ่มนี้เพื่อ “ดูรายละเอียด”' }] : []),
    ...(btnEdit ? [{ element: btnEdit, position:'left',  intro: 'กดปุ่มนี้เพื่อ “แก้ไขแบบเร็ว” เช่น แก้หน่วยงาน/เลขบัญชี/วันจ่าย' }] : []),
    ...(btnSlip ? [{ element: btnSlip, position:'left',  intro: 'ปุ่ม “สลิป” เพื่อพิมพ์หรือดาวน์โหลด PDF' }] : []),
    ...(btnDel  ? [{ element: btnDel,  position:'left',  intro: 'ปุ่ม “ลบ” จะขอคอนเฟิร์มก่อนเสมอ' }] : []),
    ...(btnImport ? [{ element: btnImport, position:'left',
           intro: 'ต้องการนำเข้าข้อมูลใหม่? กด “Import Excel” กลับไปหน้าที่แล้วได้เลย' }] : []),
    { intro: 'เรียบร้อย! ขอให้ใช้งานได้ลื่นไหลครับ 🙌' }
  ];

  // ถ้าไม่พบข้อมูลในตาราง ให้โฟกัสปุ่ม Import
  if (!elFirstRow && btnImport){
    steps = [
      { intro: 'ตอนนี้ยังไม่พบรายการที่จะแสดง' },
      ...(exists('.search-form') ? [{
        element: q('.search-form'),
        position: 'bottom',
        intro: 'คุณสามารถกำหนดตัวกรองด้านบนได้ หรือ…'
      }] : []),
      { element: btnImport, position: 'left', intro: 'กดที่นี่เพื่อนำเข้าข้อมูลจากไฟล์ Excel' },
      { intro: 'เสร็จสิ้น — พร้อมเริ่มใช้งานได้เลย!' }
    ];
  }

  const tour = tourInstance();
  tour.setOptions({
    steps,
    showProgress: true,
    nextLabel: 'ถัดไป',
    prevLabel: 'ย้อนกลับ',
    doneLabel: 'เสร็จสิ้น',
    skipLabel: 'ข้าม'
  });

  tour.start();
}

// auto-run เมื่อ DOM พร้อม และ export ให้เรียกเองได้ถ้าต้องการ
document.addEventListener('DOMContentLoaded', () => {
  try { startPayrollListTour(); } catch (e) { console.warn('[tour] ', e); }
});
window.startPayrollListTour = startPayrollListTour;
