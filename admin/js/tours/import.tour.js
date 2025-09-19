// admin/js/tours/import.tour.js  (รองรับ Intro.js รุ่นใหม่ และทำงานได้กับรุ่นเดิม)
// - ใช้ Kanit + progress สีแดง
// - จำลอง "เลือกไฟล์" ให้เอง แล้วสลับไป Step ตรวจสอบข้อมูล
// - แทรก "dummy step" เพื่อเปิดหน้า Mapping และหน้า Progress ให้แน่ๆ
(function () {
  /* ---------- THEME: Kanit + Red ---------- */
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
      .introjs-progress .introjs-progressbar { background-color:#c70000 !important; }
      .introjs-button { font-family:'Kanit',sans-serif !important; border-radius:10px !important; }
      .introjs-nextbutton, .introjs-donebutton { background:#c70000 !important; border-color:#a50000 !important; color:#fff !important; }
      .introjs-prevbutton, .introjs-skipbutton { background:#fff !important; color:#c70000 !important; border:1px solid #c70000 !important; }
      .introjs-helperLayer { border:2px solid #c70000 !important; border-radius:12px !important; }
    `;
    const style = document.createElement('style');
    style.id = 'intro-kanit-red-style';
    style.textContent = css;
    document.head.appendChild(style);
  })();

  /* ---------- Utils: รองรับทั้ง API เก่า/ใหม่ ---------- */
  function getTourInstance() {
    try {
      // ถ้าเป็น Intro.js รุ่นใหม่ จะมี introJs.tour()
      if (typeof introJs === 'object' && typeof introJs.tour === 'function') {
        return introJs.tour();
      }
    } catch {}
    // รุ่นเดิม (มีคำเตือน deprecate แต่ยังทำงานได้)
    return typeof window.introJs === 'function' ? window.introJs() : window.introJs;
  }
  function onEvent(tour, evtName, handler) {
    // รุ่นใหม่มี tour.on(name, fn)
    if (tour && typeof tour.on === 'function') return tour.on(evtName, handler);
    // รุ่นเดิมมี onafterchange / onbeforechange / oncomplete / onexit
    const map = {
      afterchange: 'onafterchange',
      beforechange: 'onbeforechange',
      complete: 'oncomplete',
      exit: 'onexit',
    };
    const m = map[evtName];
    if (m && typeof tour[m] === 'function') tour[m](handler);
  }

  /* ---------- DEMO: จำลองการเลือกไฟล์ ---------- */
  function simulateDemoFile() {
    if (window.__importDemoInjected) return;
    window.__importDemoInjected = true;

    const mainHeaders = ['ที่','รหัส','ชื่อ - นามสกุล','วัน','ค่าแรง','รวมรายรับ','ประกันสังคม','รวมหัก','รับสุทธิ','เลขที่บัญชี','แผนก'];
    const subHeaders  = ['','','เริ่มงาน','','','','','','','',''];
    const dataRows    = [
      [1,'STM0001','ตัวอย่าง พนักงานหนึ่ง','2024-01-01',350,10762.5,438,438,10324.5,'0123456789','Sorter'],
      [2,'STM0002','ตัวอย่าง พนักงานสอง','2024-01-03',350,9860,    438,438, 9422,   '1234567890','Picker'],
      [3,'STM0003','ตัวอย่าง พนักงานสาม','2024-01-05',350,11200,   438,438, 10762,  '9876543210','Checker']
    ];
    const combined = mainHeaders.map((m,i)=> {
      const s = (subHeaders[i]||'').trim();
      return (s && s!==m) ? `${m}_${s}` : m;
    });

    // ให้สคริปต์หลักมี meta/ตัวแปรพร้อม
    window.workbook = null;
    window.excelData = dataRows.slice();
    window.excelMeta = {
      sheetName: 'ก่อนSlip',
      headerRowIndex: 3,
      subHeaderRowIndex: 4,
      dataStartIndex: 0,
      headers: { main: mainHeaders, sub: subHeaders, combined },
      headerMap: {}
    };

    // เรียก UI จริง; ถ้าไม่มี ให้ fallback สลับ DOM เอง
    try {
      if (typeof window.showAnalysisResults === 'function') {
        // *** ต้องส่ง combined เป็นอาร์กิวเมนต์ที่ 2 ***
        window.showAnalysisResults('ก่อนSlip', combined, dataRows, mainHeaders, subHeaders);
      } else {
        throw new Error('showAnalysisResults is not defined');
      }
    } catch (e) {
      // Fallback DOM switch -> เปิด "ตรวจสอบข้อมูล"
      document.getElementById('step1')?.classList.remove('active');
      document.getElementById('step1')?.classList.add('completed');
      document.getElementById('step2')?.classList.add('active');
      const up = document.getElementById('upload-section');
      const an = document.getElementById('analysis-section');
      if (up) up.style.display = 'none';
      if (an) an.style.display = 'block';

      // พรีวิว/สถิติอย่างย่อ
      const thead = document.getElementById('previewHeader');
      const tbody = document.getElementById('previewBody');
      if (thead) {
        let h = '<tr>'+mainHeaders.slice(0,12).map(h=>`<th>${h}</th>`).join('')+'</tr>';
        h += '<tr>'+subHeaders.slice(0,12).map(h=>`<th>${h||''}</th>`).join('')+'</tr>';
        thead.innerHTML = h;
      }
      if (tbody) {
        tbody.innerHTML = dataRows.map(r => '<tr>'+r.slice(0,12).map(c=>`<td>${c??''}</td>`).join('')+'</tr>').join('');
      }
      const stats = document.getElementById('fileStats');
      if (stats) {
        stats.innerHTML = `
          <div class="col-md-4"><div class="p-3 border rounded bg-white h-100"><div class="h5 mb-1">ก่อนSlip</div><div class="text-muted">Sheet ที่ใช้</div></div></div>
          <div class="col-md-4"><div class="p-3 border rounded bg-white h-100"><div class="h5 mb-1">${combined.length}</div><div class="text-muted">จำนวนคอลัมน์</div></div></div>
          <div class="col-md-4"><div class="p-3 border rounded bg-white h-100"><div class="h5 mb-1">${dataRows.length}</div><div class="text-muted">จำนวนพนักงาน</div></div></div>`;
      }
      const vm = document.getElementById('validationMessages');
      if (vm) vm.innerHTML = `<div class="alert alert-success">ข้อมูลสาธิตพร้อมสำหรับ Import</div>`;
    }

    if (window.Swal?.fire) {
      Swal.fire({ title:'โหมดสาธิต', text:'ระบบจำลองไฟล์ตัวอย่างให้แล้ว', icon:'info', timer:1000, showConfirmButton:false });
    }
  }

  /* ---------- DEMO: หน้า Progress ---------- */
  function showImportDemo() {
    const s3 = document.getElementById('step3');
    const s4 = document.getElementById('step4');
    s3 && s3.classList.remove('active');
    s3 && s3.classList.add('completed');
    s4 && s4.classList.add('active');

    const mapSec = document.getElementById('mapping-section');
    const impSec = document.getElementById('import-section');
    if (mapSec) mapSec.style.display = 'none';
    if (impSec) impSec.style.display = 'block';

    const progressWrap = document.querySelector('#import-section .progress-container');
    if (progressWrap) progressWrap.style.display = 'block';

    const bar = document.getElementById('progressBar');
    const txt = document.getElementById('progressText');
    const log = document.getElementById('importLog');

    if (log) {
      log.innerHTML = `
        <div class="text-success">เริ่มต้นการ Import ข้อมูล... (โหมดสาธิต)</div>
        <div class="text-info">พบข้อมูล 3 รายการ</div>
        <div class="text-info">โปรไฟล์: LOTUS</div>`;
    }

    let p = 0;
    const timer = setInterval(() => {
      p += Math.floor(Math.random()*15)+5;
      if (p > 100) p = 100;
      if (bar) bar.style.width = p + '%';
      if (txt) txt.textContent = p + '%';
      if (log && p >= 25 && !log.__25) { log.__25 = true; log.innerHTML += `<div class="text-success">สำเร็จ: STM0001 - ตัวอย่าง พนักงานหนึ่ง (insert)</div>`; }
      if (log && p >= 55 && !log.__55) { log.__55 = true; log.innerHTML += `<div class="text-success">สำเร็จ: STM0002 - ตัวอย่าง พนักงานสอง (insert)</div>`; }
      if (log && p >= 85 && !log.__85) { log.__85 = true; log.innerHTML += `<div class="text-success">สำเร็จ: STM0003 - ตัวอย่าง พนักงานสาม (insert)</div>`; }
      if (log) log.scrollTop = log.scrollHeight;
      if (p >= 100) {
        clearInterval(timer);
        document.getElementById('importResults')?.style && (document.getElementById('importResults').style.display = 'block');
        const a = document.getElementById('importedCount');
        const e = document.getElementById('errorCount');
        const s = document.getElementById('skippedCount');
        if (a) a.textContent = '3';
        if (e) e.textContent = '0';
        if (s) s.textContent = '0';
      }
    }, 500);
  }

  /* ---------- MAIN TOUR ---------- */
  window.startImportTour = function () {
    const elUpload = document.querySelector('#upload-section #uploadZone') || document.getElementById('upload-section');
    const elStats  = document.getElementById('fileStats');
    const elMsg    = document.getElementById('validationMessages');
    const elPrev   = document.getElementById('previewTable');
    const elNextBtn= document.querySelector('#analysis-section .btn-import');
    const elMapBox = document.querySelector('#mapping-section .company-info-card') || document.getElementById('mapping-section');
    const elProfile= document.getElementById('mappingProfile');
    const elStart  = document.querySelector('#mapping-section .btn-import');
    const elProg   = document.querySelector('#import-section .progress') || document.getElementById('progressBar');
    const elResult = document.getElementById('importResults');

    const steps = [
      { intro: 'ยินดีต้อนรับสู่ <b>คู่มือ Import ข้อมูลเงินเดือน</b>! โหมดสาธิตนี้ไม่ต้องอัปโหลดไฟล์จริง' },
      { element: elUpload,  position:'bottom', intro:'ขั้นตอนที่ 1: <b>เลือกไฟล์ Excel</b> — ระบบจะสร้างไฟล์ตัวอย่างให้อัตโนมัติ' },
      { element: elStats,   position:'top',    intro:'ระบบจะแสดง <b>ชื่อชีต / จำนวนคอลัมน์ / จำนวนพนักงาน</b>' },
      { element: elMsg,     position:'top',    intro:'สรุป <b>ข้อผิดพลาด/คำเตือน</b> หากมี' },
      { element: elPrev,    position:'top',    intro:'พรีวิวข้อมูลตัวอย่าง (สูงสุด 5 แถว)' },
      { element: elNextBtn, position:'left',   intro:'เมื่อข้อมูลถูกต้องแล้ว กด <b>ดำเนินการต่อ</b> เพื่อไปตั้งค่าบริษัท/โปรไฟล์ และ Mapping' },
      { intro: 'กำลังเปิดหน้าตั้งค่า/Mapping ให้…' }, // DUMMY: ใช้สำหรับเรียก proceedToMapping()
      { element: elMapBox,  position:'top',    intro:'กรอก <b>ชื่อบริษัท / หน่วยงาน / ประจำงวด / วันจ่าย</b> ระบบจะสร้าง Pay Period อัตโนมัติ' },
      { element: elProfile, position:'top',    intro:'เลือก <b>โปรไฟล์การ Mapping</b> (Lotus/Hitachi)' },
      { element: elStart,   position:'left',   intro:'พร้อมแล้วกด <b>เริ่ม Import ข้อมูล</b> — โหมดสาธิตจะโชว์ความคืบหน้าแบบจำลอง' },
      { intro: 'กำลังแสดงหน้าความคืบหน้า…' },        // DUMMY: ใช้สำหรับเปิด Progress demo
      { element: elProg,    position:'top',    intro:'ดู <b>ความคืบหน้า</b> และ <b>Log</b> การนำเข้า' },
      { element: elResult,  position:'top',    intro:'สรุปผล <b>สำเร็จ / ผิดพลาด / ข้าม</b> และลิงก์ไปดูรายการ' }
    ];

    const tour = getTourInstance();
    tour.setOptions({
      steps,
      nextLabel:'ถัดไป', prevLabel:'ย้อนกลับ', doneLabel:'เสร็จสิ้น', skipLabel:'ข้าม',
      showProgress:true
    });

    // หลังเปลี่ยน step -> ฉีดไฟล์สาธิตทันทีที่เริ่ม (กันพลาดข้ามเร็ว)
    onEvent(tour, 'afterchange', function () {
      if (!window.__importDemoInjected) {
        setTimeout(simulateDemoFile, 50); // หน่วงนิดให้ DOM พร้อม
      }
    });

    // ก่อนเปลี่ยนไป step ถัดไป: step[6] = dummy mapping, step[10] = dummy progress
    onEvent(tour, 'beforechange', function (targetEl) {
      // ถ้าจะไปยัง "dummy mapping" ให้เปิดหน้า mapping
      const activeTooltip = document.querySelector('.introjs-showElement');
      const stepIndexEl = document.querySelector('.introjs-progressbar'); // ใช้ progressbar แยก step ไม่ได้ จึงพึ่ง dummy step
      // ใช้เงื่อนไขตำแหน่งลำดับจาก steps array:
      const currentStepIdx = tour._currentStep ?? tour?.currentStep ?? null; // รองรับรุ่นเก่า/ใหม่
      if (currentStepIdx === 5) { // จะก้าวจากปุ่ม "ดำเนินการต่อ" ไป dummy mapping
        if (typeof window.proceedToMapping === 'function') {
          const mapSec = document.getElementById('mapping-section');
          if (mapSec && mapSec.style.display === 'none') window.proceedToMapping();
        }
      }
      if (currentStepIdx === 9) { // จะก้าวจากปุ่ม "เริ่ม Import" ไป dummy progress
        showImportDemo();
      }
    });

    tour.start();
  };
})();
