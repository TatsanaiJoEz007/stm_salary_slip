/* ===== Theme Kanit + ปุ่ม/ขอบโทนแดง ให้เหมือนหน้าที่อื่น ===== */
(function injectIntroTheme(){
  if (document.getElementById('intro-kanit-red-style')) return;
  if (!document.querySelector('link[href*="Kanit"]')) {
    const f = document.createElement('link');
    f.rel = 'stylesheet';
    f.href = 'https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap';
    document.head.appendChild(f);
  }
  const css = `
    .introjs-tooltip, .introjs-tooltip *{font-family:'Kanit',sans-serif!important}
    .introjs-progress .introjs-progressbar{background:#c70000!important}
    .introjs-nextbutton,.introjs-donebutton{background:#c70000!important;border-color:#a50000!important;color:#fff!important;border-radius:10px}
    .introjs-prevbutton,.introjs-skipbutton{background:#fff!important;color:#c70000!important;border:1px solid #c70000!important;border-radius:10px}
    .introjs-helperLayer{border:2px solid #c70000!important;border-radius:12px!important}
  `;
  const s = document.createElement('style');
  s.id = 'intro-kanit-red-style';
  s.textContent = css;
  document.head.appendChild(s);
})();

/* ===== รองรับทั้ง Intro.js v7 (tour()) และรุ่น legacy ===== */
function tourInstance(){
  const g = window.introJs;
  if (!g) throw new Error('Intro.js not found');
  if (typeof g.tour === 'function') return g.tour();           // v7+
  if (typeof g === 'object' && typeof g.tour === 'function') return g.tour();
  if (typeof g === 'function') return g();                      // legacy v5/v6
  throw new Error('Unsupported Intro.js build');
}

/* ===== helpers ===== */
function q(sel){ return document.querySelector(sel); }
function exists(sel){ return !!q(sel); }
function waitFor(predicate, {interval=150, timeout=3000} = {}){
  return new Promise((resolve)=>{
    const start = Date.now();
    const tick = ()=> {
      if (predicate()) return resolve(true);
      if (Date.now()-start >= timeout) return resolve(false);
      setTimeout(tick, interval);
    };
    tick();
  });
}

/* ===== เริ่มทัวร์หน้า “สำรองไฟล์” ===== */
(async function startBackupTourAuto(){
  const url = new URL(location.href);
  if (url.searchParams.get('tour') !== 'backup') return;

  // รอให้ตารางถูกโหลดครั้งแรก (loadList เรียกแบบ async หลัง DOMContentLoaded)
  await waitFor(()=> !!q('#tblBackups tbody'));

  // องค์ประกอบที่ใช้ชี้
  const elFilterQ   = q('#filterQ');
  const elProfile   = q('#filterProfile');
  const elPeriod    = q('#filterPeriod');
  const elBtnSearch = q('#btnSearch');
  const elTable     = q('#tblBackups');
  const elTbody     = elTable ? elTable.querySelector('tbody') : null;
  const elFirstRow  = elTbody ? elTbody.querySelector('tr') : null;
  const btnDownload = elFirstRow ? elFirstRow.querySelector('a.btn-success') : null;
  const btnDelete   = elFirstRow ? elFirstRow.querySelector('.js-del') : null;
  const elPagingInfo= q('#pagingInfo');
  const elPagingNav = q('#pagingNav');
  const linkImport  = q('a[href="import_excel.php"]');

  const steps = [
    { intro: 'ยินดีต้อนรับสู่หน้า <b>สำรองไฟล์ Excel</b>! มาดูวิธีค้นหา/ดาวน์โหลด/ลบไฟล์กันแบบทีละขั้นนะครับ' },
    ...(exists('.page-header') ? [{ element: q('.page-header'), position:'bottom',
      intro: 'หัวข้อหน้านี้ และปุ่มลัดไปหน้า Import' }] : []),
    ...(elFilterQ ? [{ element: elFilterQ, position:'bottom',
      intro: 'พิมพ์คำค้นได้ทั้ง <b>ชื่อไฟล์, บริษัท, หน่วยงาน, แผนก</b>' }] : []),
    ...(elProfile ? [{ element: elProfile, position:'bottom',
      intro: 'เลือก <b>โปรไฟล์</b> (Lotus/Hitachi/อื่น ๆ) เพื่อกรอง' }] : []),
    ...(elPeriod ? [{ element: elPeriod, position:'bottom',
      intro: 'เลือก <b>งวด (YYYY-MM)</b> เพื่อดูไฟล์เฉพาะงวดนั้น' }] : []),
    ...(elBtnSearch ? [{ element: elBtnSearch, position:'left',
      intro: 'กดปุ่มนี้เพื่อค้นหา' }] : []),
    ...(elTable ? [{ element: elTable, position:'top',
      intro: 'ตารางแสดงข้อมูลไฟล์สำรอง: เวลาอัปโหลด, โปรไฟล์, บริษัท/หน่วยงาน/แผนก, งวด, ขนาด และผู้อัปโหลด' }] : []),
    ...(btnDownload ? [{ element: btnDownload, position:'left',
      intro: 'กดเพื่อ <b>ดาวน์โหลด</b> ไฟล์สำรอง' }] : []),
    ...(btnDelete ? [{ element: btnDelete, position:'left',
      intro: 'ปุ่ม <b>ลบ</b> ไฟล์ (มีหน้าคอนเฟิร์มก่อนเสมอ)' }] : []),
    ...(elPagingInfo ? [{ element: elPagingInfo, position:'left',
      intro: 'สรุปจำนวนผลลัพธ์ และหน้าปัจจุบัน' }] : []),
    ...(elPagingNav ? [{ element: elPagingNav, position:'top',
      intro: 'เลื่อนดูหน้าถัดไป/ก่อนหน้าได้ที่นี่' }] : []),
    { intro: 'เรียบร้อย! ถ้ายังไม่มีไฟล์ ลองไปที่หน้า Import ก่อน แล้วระบบจะสำรองไฟล์ให้อัตโนมัติ' }
  ];

  // กรณี “ยังไม่มีรายการไฟล์” — ปรับชุด steps ให้เหมาะสม
  if (!elFirstRow && linkImport) {
    steps.splice(steps.length-1, 0, {
      element: linkImport, position:'left',
      intro: 'ตอนนี้ยังไม่มีไฟล์ในระบบ — กดที่นี่เพื่อไป <b>หน้า Import</b> แล้วเริ่มนำเข้าข้อมูล จากนั้นกลับมาดูไฟล์สำรองที่นี่ได้'
    });
  }

  // เริ่มทัวร์
  try{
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
  }catch(e){
    // ไม่หยุดหน้า หาก Intro.js ไม่พร้อม
    console.warn('[backup.tour] cannot start tour:', e);
  }
})();
