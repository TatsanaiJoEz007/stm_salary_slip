// js/mapping_lotus.js
// Auto-mapping สำหรับ LOTUS โดยอ้างอิง "ตำแหน่งคอลัมน์ตามตัวอักษร" ที่ผู้ใช้กำหนดไว้
// พึ่งพาตัวแปร/ฟังก์ชันจากหน้า import_excel.php:
//   - window.excelMeta (headers, dataStartIndex, ...)
//   - toYMD(value), num(v), getCellDisplayText(rowIndex, colIndex)
// ผลลัพธ์ต้องมี showFieldMapping() และ mapRowToDatabase() บน window

(function () {
  // ===== helpers =====
  const A_CODE = 'A'.charCodeAt(0);
  function colLetterToIndex(letter) {
    const s = String(letter).trim().toUpperCase();
    // รองรับ A..Z, AA..AZ, BA..BZ ...
    let n = 0;
    for (let i = 0; i < s.length; i++) {
      n = n * 26 + (s.charCodeAt(i) - A_CODE + 1);
    }
    return n - 1; // 0-based
  }

  function money2(x) {
    return (typeof x === 'number' && isFinite(x)) ? x.toFixed(2) : '0.00';
  }

  // ===== mapping: column letter -> db field =====
  // อ้างอิงตามที่คุณระบุไว้ในแชท
  const MAP = [
    ['A',  'sequence_no'],
    ['B',  'employee_code'],
    ['C',  'employee_name'],
    ['D',  'start_date'],
    ['E',  'daily_wage'],
    ['F',  'work_days'],
    ['G',  'work_days_amount'],
    ['H',  'covid_quarantine_days'],
    ['I',  'covid_quarantine_amount'],
    ['J',  'tradition_days'],
    ['K',  'tradition_amount'],
    ['L',  'ot_1_hours'],
    ['M',  'ot_1_amount'],
    ['N',  'ot_1_5_hours'],
    ['O',  'ot_1_5_amount'],
    ['P',  'ot_2_hours'],
    ['Q',  'ot_2_amount'],
    ['R',  'ot_3_hours'],
    ['S',  'ot_3_amount'],
    ['T',  'shift_a_26'],
    ['U',  'shift_b_45'],
    ['V',  'shift_c_90'],
    ['W',  'shift_d_49'],
    ['X',  'shift_n_113'],
    ['Y',  'shift_dn_tn_ac_amount'],
    ['Z',  'shift_tab_bc_am_amount'],
    ['AA', 'sick_days'],              // (บางไฟล์อาจเป็น sick_day ฝั่ง PHP มี fallback แล้ว)
    ['AB', 'sick_amount'],
    ['AC', 'vacation_days'],
    ['AD', 'vacation_amount'],
    ['AE', 'cost_of_living'],
    ['AF', 'driving_allowance'],
    ['AG', 'diligence_allowance_day'],
    ['AH', 'diligence_allowance_week'],
    ['AI', 'special_diligence'],
    ['AJ', 'allowance'],
    ['AK', 'covid_support'],
    ['AL', 'frozen_allowance'],
    ['AM', 'meal_allowance'],
    ['AN', 'transport_allowance'],
    ['AO', 'total_income'],
    ['AP', 'social_security'],
    ['AQ', 'student_loan'],
    ['AR', 'medical_checkup'],
    ['AS', 'advance_payment'],
    ['AT', 'total_deduction'],
    ['AU', 'net_pay'],
    ['AV', 'account_number'],
    ['AW', 'signature_status'],
    // ข้าม AX ตามที่ให้มา
    ['AY', 'department'],
  ];

  const NUMERIC_KEYS = new Set([
    'sequence_no',
    'daily_wage','work_days','work_days_amount',
    'covid_quarantine_days','covid_quarantine_amount',
    'tradition_days','tradition_amount',
    'ot_1_hours','ot_1_amount','ot_1_5_hours','ot_1_5_amount',
    'ot_2_hours','ot_2_amount','ot_3_hours','ot_3_amount',
    'shift_a_26','shift_b_45','shift_c_90','shift_d_49','shift_n_113',
    'shift_dn_tn_ac_amount','shift_tab_bc_am_amount',
    'sick_days','sick_amount','vacation_days','vacation_amount',
    'cost_of_living','driving_allowance','diligence_allowance_day','diligence_allowance_week',
    'special_diligence','allowance','covid_support','frozen_allowance',
    'meal_allowance','transport_allowance',
    'total_income','social_security','student_loan','medical_checkup','advance_payment','total_deduction','net_pay',
    'signature_status'
  ]);

  const MONEY_KEYS = new Set([
    'work_days_amount','covid_quarantine_amount','tradition_amount',
    'ot_1_amount','ot_1_5_amount','ot_2_amount','ot_3_amount',
    'shift_dn_tn_ac_amount','shift_tab_bc_am_amount',
    'sick_amount','vacation_amount',
    'cost_of_living','driving_allowance','diligence_allowance_day','diligence_allowance_week',
    'special_diligence','allowance','covid_support','frozen_allowance',
    'meal_allowance','transport_allowance',
    'total_income','social_security','student_loan','medical_checkup','advance_payment','total_deduction','net_pay'
  ]);

  // ===== UI: แสดงสรุป mapping แบบอัตโนมัติ =====
  function showFieldMapping() {
    const mc = document.getElementById('mappingContainer');
    if (!mc) return;

    const rows = MAP.map(([col, field]) => {
      const idx = colLetterToIndex(col);
      const header = (window.excelMeta?.headers?.combined?.[idx]) ?? '';
      return `
        <div class="d-flex justify-content-between border-bottom py-1">
          <span><span class="badge bg-light text-dark me-2">${col}</span>${header}</span>
          <span class="text-primary">${field}</span>
        </div>`;
    }).join('');

    mc.innerHTML = `
      <div class="alert alert-success" style="border-left:4px solid #198754">
        ✅ จับคู่คอลัมน์อัตโนมัติตามเลตเตอร์แล้ว ${MAP.length} ฟิลด์ (Lotus)
        <div class="small text-muted mt-1">ใช้ตำแหน่งคอลัมน์ตรงตามที่กำหนดไว้</div>
      </div>
      <div class="card shadow-sm">
        <div class="card-body">
          <div class="mb-2 fw-semibold">สรุปการจับคู่:</div>
          <div style="max-height:260px; overflow:auto; font-size:.9rem;">
            ${rows}
          </div>
        </div>
      </div>`;
  }

  // ===== แปลง 1 แถว → payload ส่ง AJAX =====
  function mapRowToDatabase(_headers, row) {
    const data = {};

    // meta จากฟอร์ม
    data.company_name       = (document.getElementById('companyNameInput')?.value || '').trim();
    data.company_department = (document.getElementById('departmentInput')?.value || '').trim(); // เผื่อให้ PHP ใช้เป็น unit_name ได้
    data.contact_person     = (document.getElementById('contactPersonInput')?.value || '').trim();

    const payPeriodDate = document.getElementById('payPeriodDateInput')?.value || '';
    const payDateInput  = document.getElementById('payDateInput')?.value || '';

    data.pay_period = payPeriodDate ? payPeriodDate.slice(0,7) : '';
    data.pay_date   = (typeof toYMD === 'function') ? toYMD(payDateInput) : null;

    // helper เลือกค่าจากคอลัมน์ตาม letter
    function pick(letter){
      const i = colLetterToIndex(letter);
      return row[i];
    }

    // เติมค่าตาม MAP
    for (const [col, field] of MAP) {
      let v = pick(col);

      if (field === 'start_date') {
        data.start_date = (typeof toYMD === 'function') ? toYMD(v) : null;
        continue;
      }
      if (field === 'sequence_no') {
        data.sequence_no = parseInt(v) || 0;
        continue;
      }
      if (field === 'account_number') {
        // ใช้ display text เพื่อคงเลขศูนย์นำหน้า
        try {
          const idx = colLetterToIndex(col);
          const realRowIndex = (window.excelMeta?.dataStartIndex ?? 0) + (window.currentRowIndex ?? 0);
          const text = (typeof getCellDisplayText === 'function')
            ? getCellDisplayText(realRowIndex, idx)
            : (v ?? '');
          data.account_number = String(text || '').replace(/\s/g,'');
        } catch {
          data.account_number = String(v ?? '').trim();
        }
        continue;
      }
      if (field === 'department') {
        // ถ้าในไฟล์ว่าง ให้ใช้ค่าจากฟอร์ม
        const dep = (v==null || v==='') ? data.company_department : v;
        data.department = String(dep || '').trim();
        continue;
      }

      if (NUMERIC_KEYS.has(field)) {
        v = (typeof num === 'function') ? num(v) : parseFloat(v) || 0;
        data[field] = MONEY_KEYS.has(field) ? Number(v).toFixed(2) : v;
      } else {
        data[field] = (v==null) ? '' : String(v).trim();
      }
    }

    // ตรวจความสัมพันธ์ยอดสุทธิ
    const ti = parseFloat(data.total_income || 0);
    const td = parseFloat(data.total_deduction || 0);
    const np = parseFloat(data.net_pay || 0);
    const calc = Math.round((ti - td) * 100) / 100;
    if (isFinite(calc) && Math.abs(np - calc) > 0.01) {
      data.net_pay = money2(calc);
    }

    return data;
  }

  // expose
  window.showFieldMapping = showFieldMapping;
  window.mapRowToDatabase = mapRowToDatabase;
})();
