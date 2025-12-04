/* ====== js/tours/logs.tour.js ====== */
/* ธีม Kanit + โทนแดงให้ Intro.js */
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
  const s=document.createElement('style'); s.id='intro-kanit-red-style'; s.textContent=css; document.head.appendChild(s);
})();

/* รองรับทั้ง Intro.js v7 (tour()) และรุ่นเก่า */
function tourInstance(){
  const g = window.introJs;
  if (!g) throw new Error('Intro.js not found');
  if (typeof g.tour === 'function') return g.tour();  // v7+
  if (typeof g === 'function') return g();            // legacy
  throw new Error('Unsupported Intro.js build');
}

/* ช่วยเลือก element */
const q  = sel => document.querySelector(sel);
const has = sel => !!q(sel);

/* เริ่มทัวร์หน้า Logs */
(function startLogsTour(){
  // ใน logs.php มีการโหลดไฟล์นี้เฉพาะตอน ?tour=logs อยู่แล้ว
  document.addEventListener('DOMContentLoaded', () => {
    // --- เก็บ element หลัก ๆ ---
    const elHeaderExport = q('.page-header a.btn.btn-outline-secondary[href*="export=csv"]');
    const elFiltersCard  = q('.filters-card');
    const elQ            = q('input[name="q"]');
    const elAction       = q('select[name="action"]');
    const elUser         = q('select[name="user_id"]');
    const elFrom         = q('input[name="from"]');
    const elTo           = q('input[name="to"]');
    const btnSearch      = q('.filters-card button.btn.btn-primary');
    const btnReset       = q('.filters-card a[href="logs.php"]');

    const elResultCard   = q('.result-card');
    const elTable        = q('.result-card table');
    const elTbodyRows    = Array.from(document.querySelectorAll('.result-card tbody tr'));
    const hasRealRow     = elTbodyRows.some(tr => !/ไม่พบข้อมูล/.test(tr.textContent || ''));
    const btnDetail      = q('.result-card tbody button[onclick^="showDetail"]');
    const perPageSelect  = q('.result-card select[name="per_page"]');
    const elPaging       = q('.result-card nav .pagination');

    // --- สร้าง steps แบบยืดหยุ่น ---
    const steps = [
      { intro: 'ยินดีต้อนรับสู่หน้า <b>ประวัติกิจกรรม (Activity Logs)</b> — มาดูวิธีค้นหา/กรอง/ดูรายละเอียด/ส่งออก กันแบบเร็ว ๆ ครับ' },
      ...(elFiltersCard ? [{
        element: elFiltersCard, position:'bottom',
        intro: 'แผง <b>ตัวกรอง</b> — สามารถพิมพ์คำค้น เลือก Action/ผู้ใช้ และกำหนดช่วงวันที่ได้'
      }] : []),
      ...(elQ ? [{ element: elQ, position:'bottom', intro: 'พิมพ์คำค้น เช่น action, entity, IP หรือคำใน User-Agent' }] : []),
      ...(elAction ? [{ element: elAction, position:'bottom', intro: 'เลือก <b>Action</b> ที่ต้องการกรอง' }] : []),
      ...(elUser ? [{ element: elUser, position:'bottom', intro: 'กรองเฉพาะกิจกรรมของ <b>ผู้ใช้</b> รายใดรายหนึ่ง' }] : []),
      ...((elFrom || elTo) ? [{
        element: (elFrom||elTo), position:'bottom',
        intro: 'กำหนดช่วงวันที่ <b>จากวันที่</b> - <b>ถึงวันที่</b>'
      }] : []),
      ...(btnSearch ? [{ element: btnSearch, position:'right', intro: 'กด <b>ค้นหา</b> เพื่อใช้ตัวกรอง' }] : []),
      ...(btnReset ? [{ element: btnReset, position:'right', intro: 'หรือกด <b>ล้างตัวกรอง</b> เพื่อเริ่มต้นใหม่' }] : []),

      ...(elResultCard ? [{
        element: elResultCard, position:'top',
        intro: 'ส่วนแสดงผลลัพธ์ — มีจำนวนรายการ, ปรับจำนวนต่อหน้า และตารางกิจกรรม'
      }] : []),

      ...(elTable ? [{
        element: elTable, position:'top',
        intro: 'ตารางจะแสดง <b>วันที่/เวลา, ผู้ใช้, Action, Entity, รายละเอียด, IP, User-Agent</b>'
      }] : []),

      ...(hasRealRow && btnDetail ? [{
        element: btnDetail, position:'left',
        intro: 'กด <b>รายละเอียด</b> เพื่อดู JSON แบบเต็ม (แสดงในหน้าต่างป็อปอัป)'
      }] : hasRealRow ? [] : [{
        intro: 'ตอนนี้ยังไม่พบรายการ — ลอง <b>ขยายช่วงวันที่</b> หรือ <b>ล้างตัวกรอง</b> แล้วค้นหาใหม่'
      }]),

      ...(perPageSelect ? [{
        element: perPageSelect, position:'left',
        intro: 'ปรับจำนวน <b>แสดงต่อหน้า</b> ได้ตามต้องการ'
      }] : []),

      ...(elPaging ? [{
        element: elPaging, position:'top',
        intro: 'ใช้ <b>ตัวแบ่งหน้า</b> เพื่อเลื่อนดูหน้าถัดไป/ก่อนหน้า'
      }] : []),

      ...(elHeaderExport ? [{
        element: elHeaderExport, position:'left',
        intro: 'ต้องการนำออก? กด <b>ส่งออก CSV</b> จะส่งออกตามตัวกรองที่ตั้งไว้'
      }] : []),

      { intro: 'เสร็จเรียบร้อย! ขอให้ใช้งานได้สะดวกครับ 🙌' }
    ];

    // --- เริ่มทัวร์ ---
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
      console.error('[logs.tour] cannot start tour:', e);
    }
  });
})();
