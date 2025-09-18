/* js/mapping_hitachi.js (AUTO by column letters + full summary)
 * ใช้งานร่วมกับ import_excel.php:
 * - window.excelMeta (headers.combined, dataStartIndex, headerMap)
 * - getCellDisplayText(rowIndex, colIndex)
 * - toYMD(value), num(v)
 * - global: fieldMapping (excelColIndex -> dbField)
 */

/* ====== โหมดอัตโนมัติ (อ่านค่าจากหน้าหลักได้) ====== */
const AUTO_MAP       = (typeof window !== 'undefined' ? (window.MAP_AUTO ?? true) : true);
const AUTO_THRESHOLD = (typeof window !== 'undefined' ? (window.MAP_AUTO_THRESHOLD ?? 0.0) : 0.0); // ไม่ได้ใช้แล้ว แต่คงไว้เผื่ออ้างอิง

/* ========= รายชื่อฟิลด์ทั้งหมด (รวมที่เพิ่มใหม่) ========= */
const HITACHI_DB_FIELDS = [
  { group: 'ข้อมูลพนักงาน', value: 'sequence_no',      label: 'ลำดับ (sequence_no)' },
  { group: 'ข้อมูลพนักงาน', value: 'employee_code',    label: 'รหัสพนักงาน (employee_code)' },
  { group: 'ข้อมูลพนักงาน', value: 'employee_name',    label: 'ชื่อ - นามสกุล (employee_name)' },
  { group: 'ข้อมูลพนักงาน', value: 'start_date',       label: 'วันเริ่มงาน (start_date)' },
  { group: 'ข้อมูลพนักงาน', value: 'department',       label: 'แผนก/หน่วยงาน (department)' },
  { group: 'ธนาคาร',         value: 'account_number',    label: 'เลขที่บัญชี (account_number)' },

  { group: 'ค่าจ้างหลัก',   value: 'daily_wage',        label: 'ค่าแรง/วัน (daily_wage)' },
  { group: 'ค่าจ้างหลัก',   value: 'work_days',         label: 'วันทำงาน (work_days)' },
  { group: 'ค่าจ้างหลัก',   value: 'work_days_amount',  label: 'ยอดเงินวันทำงาน (work_days_amount)' },

  // วันพิเศษ/นักขัตฤกษ์ / วันประเพณี
  { group: 'วันพิเศษ/นักขัต', value: 'tradition_days',            label: 'วันประเพณี (วัน) (tradition_days)' },
  { group: 'วันพิเศษ/นักขัต', value: 'tradition_amount',          label: 'วันประเพณี (จำนวนเงิน) (tradition_amount)' },
  { group: 'วันพิเศษ/นักขัต', value: 'holiday_hours_to_days',     label: 'ชม.วันหยุด → วัน (holiday_hours_to_days)' },
  { group: 'วันพิเศษ/นักขัต', value: 'holiday_amount',            label: 'ค่าจ้างวันหยุด (holiday_amount)' },

  // OT ชุด 1.5 / 2.0 / 3.0
  { group: 'OT', value: 'ot_1_5_hours',  label: 'OT 1.5 ชม. (ot_1_5_hours)' },
  { group: 'OT', value: 'ot_1_5_amount', label: 'OT 1.5 ยอดเงิน (ot_1_5_amount)' },
  { group: 'OT', value: 'ot_2_hours',    label: 'OT 2.0 ชม. (ot_2_hours)' },
  { group: 'OT', value: 'ot_2_amount',   label: 'OT 2.0 ยอดเงิน (ot_2_amount)' },
  { group: 'OT', value: 'ot_3_hours',    label: 'OT 3.0 ชม. (ot_3_hours)' },
  { group: 'OT', value: 'ot_3_amount',   label: 'OT 3.0 ยอดเงิน (ot_3_amount)' },

  // เบี้ย-สวัสดิการ
  { group: 'สวัสดิการ/เบี้ย', value: 'shift_allowance',    label: 'เบี้ยกะ (shift_allowance)' },
  { group: 'สวัสดิการ/เบี้ย', value: 'car_allowance',      label: 'ค่ารถ (car_allowance)' },
  { group: 'สวัสดิการ/เบี้ย', value: 'meal_allowance',     label: 'เบี้ยเลี้ยง/อาหาร (meal_allowance)' },
  { group: 'สวัสดิการ/เบี้ย', value: 'transport_allowance',label: 'ค่าเดินทาง (transport_allowance)' },
  { group: 'สวัสดิการ/เบี้ย', value: 'daily_diligence',    label: 'เบี้ยขยันรายวัน (daily_diligence)' },
  { group: 'สวัสดิการ/เบี้ย', value: 'monthly_diligence',  label: 'เบี้ยขยันรายเดือน (monthly_diligence)' },
  { group: 'สวัสดิการ/เบี้ย', value: 'cost_of_living',     label: 'ค่าครองชีพ (cost_of_living)' },
  { group: 'สวัสดิการ/เบี้ย', value: 'risk_allowance',     label: 'เสี่ยงภัย (risk_allowance)' },

  // วันลา
  { group: 'วันลา', value: 'sick_days',             label: 'วันป่วย (วัน) (sick_days)' },
  { group: 'วันลา', value: 'sick_amount',           label: 'วันป่วย (เงิน) (sick_amount)' },
  { group: 'วันลา', value: 'vacation_days',         label: 'พักร้อน (วัน) (vacation_days)' },
  { group: 'วันลา', value: 'vacation_amount',       label: 'พักร้อน (เงิน) (vacation_amount)' },
  { group: 'วันลา', value: 'business_leave_days',   label: 'ลากิจ (วัน) (business_leave_days)' },
  { group: 'วันลา', value: 'business_leave_amount', label: 'ลากิจ (เงิน) (business_leave_amount)' },

  // รายรับอื่น ๆ
  { group: 'รายรับอื่น', value: 'other_income',   label: 'รายรับอื่น (other_income)' },
  { group: 'รายรับอื่น', value: 'maternity_fee',  label: 'ค่าคลอด (maternity_fee)' },
  { group: 'รายรับอื่น', value: 'bonus_amount',   label: 'โบนัส (bonus_amount)' },
  { group: 'รายรับอื่น', value: 'pay75_days',     label: 'จ่าย 75% (วัน) (pay75_days)' },
  { group: 'รายรับอื่น', value: 'pay75_amount',   label: 'จ่าย 75% (เงิน) (pay75_amount)' },
  { group: 'รายรับอื่น', value: 'annual_diligence',label: 'เบี้ยขยันประจำปี (annual_diligence)' },

  // รวม-หัก-สุทธิ
  { group: 'สรุป', value: 'total_income',            label: 'รวมรายรับ (total_income)' },
  { group: 'สรุป', value: 'deduct_ss',               label: 'หัก ปกส. (deduct_ss)' },
  { group: 'สรุป', value: 'deduct_advance',          label: 'หัก เบิกเงินล่วงหน้า (deduct_advance)' },
  { group: 'สรุป', value: 'deduct_uniform',          label: 'หัก เครื่องแบบ (deduct_uniform)' },
  { group: 'สรุป', value: 'deduct_student_loan',     label: 'หัก กยศ. (deduct_student_loan)' },
  { group: 'สรุป', value: 'deduct_legal',            label: 'หัก ตามกฎหมาย (deduct_legal)' },
  { group: 'สรุป', value: 'deduct_withholding_tax',  label: 'หัก ภาษีหัก ณ ที่จ่าย (deduct_withholding_tax)' },
  { group: 'สรุป', value: 'total_deduction',         label: 'รวมหัก (total_deduction)' },
  { group: 'สรุป', value: 'net_pay',                 label: 'รับสุทธิ (net_pay)' },

  // ธนาคาร/อื่น ๆ
  { group: 'ธนาคาร', value: 'account_ins_deduct', label: 'หักสมทบประกัน (account_ins_deduct)' },
  { group: 'อื่น ๆ', value: 'signature_status',    label: 'สถานะลายเซ็น (signature_status)' },
  { group: 'อื่น ๆ', value: 'remark',              label: 'หมายเหตุ (remark)' },
  { group: 'อื่น ๆ', value: 'extra_info',          label: 'ข้อมูลเพิ่มเติม (extra_info)' },
  { group: 'อื่น ๆ', value: 'income_ss_base',      label: 'ฐานค่าจ้าง ปกส. (income_ss_base)' },
];

/* ========= ค่าคู่คอลัมน์ (a..ba) → ฟิลด์ ========= */
const FIXED_LETTER_MAP = {
  a:'sequence_no', b:'employee_code', c:'employee_name', d:'start_date', e:'department',
  f:'daily_wage',  g:'work_days',     h:'work_days_amount',
  i:'tradition_days', j:'tradition_amount',
  k:'holiday_hours_to_days', l:'holiday_amount',
  m:'ot_1_5_hours', n:'ot_1_5_amount',
  o:'ot_2_hours',  p:'ot_2_amount',
  q:'ot_3_hours',  r:'ot_3_amount',
  s:'shift_allowance', t:'car_allowance',
  u:'meal_allowance', v:'transport_allowance',
  w:'daily_diligence', x:'monthly_diligence',
  y:'cost_of_living',  z:'risk_allowance',
  aa:'sick_days', ab:'sick_amount',
  ac:'vacation_days', ad:'vacation_amount',
  ae:'business_leave_days', af:'business_leave_amount',
  ag:'other_income', ah:'maternity_fee', ai:'bonus_amount',
  aj:'pay75_days', ak:'pay75_amount', al:'annual_diligence',
  am:'total_income',
  an:'deduct_ss', ao:'deduct_advance', ap:'deduct_uniform',
  aq:'deduct_student_loan', ar:'deduct_legal', as:'deduct_withholding_tax',
  at:'total_deduction', au:'net_pay',
  av:'account_number', aw:'account_ins_deduct',
  ax:'signature_status', ay:'remark', az:'extra_info',
  ba:'income_ss_base'
};

/* ========= Helper: A1-style → index (0-based) ========= */
function colLetterToIndex(letter) {
  const s = String(letter).toUpperCase();
  let n = 0;
  for (let i = 0; i < s.length; i++) {
    n = n * 26 + (s.charCodeAt(i) - 64); // A=1
  }
  return n - 1;
}
function indexToColLetter(idx) {
  let n = idx + 1, s = '';
  while (n > 0) {
    const m = (n - 1) % 26;
    s = String.fromCharCode(65 + m) + s;
    n = Math.floor((n - 1) / 26);
  }
  return s;
}

/* ========= เดา header → field (fallback เก่า) ========= */
function guessDbFieldFromHeader(headerText) {
  const raw = String(headerText || '');
  const h = raw.toLowerCase().replace(/\s+/g, '');
  if (/^ที่$|^ลำดับ$|^no$/i.test(raw)) return 'sequence_no';
  if (/รหัส/.test(raw)) return 'employee_code';
  if (/ชื่อ/.test(raw)) return 'employee_name';
  if (/เริ่มงาน|start/.test(raw)) return 'start_date';
  if (/แผนก|หน่วยงาน|department/i.test(raw)) return 'department';
  if (/เลข.*บัญชี|บัญชีธนาคาร|account/i.test(raw)) return 'account_number';

  if (/ค่าแรง|ค่าจ้าง/.test(raw)) return 'daily_wage';
  if (/วันทำงาน.*วัน$|วันทำงาน$/.test(raw)) return 'work_days';
  if (/วันทำงาน.*จำนวนเงิน|ยอดวันทำงาน/.test(raw)) return 'work_days_amount';

  if (/วันประเพณี.*วัน/.test(raw)) return 'tradition_days';
  if (/วันประเพณี.*จำนวนเงิน/.test(raw)) return 'tradition_amount';
  if (/หยุด|นักขัต/i.test(raw) && /ชม|ชั่วโมง|เป็นวัน|to ?days/i.test(raw)) return 'holiday_hours_to_days';
  if (/ค่าจ้าง.*วันหยุด|holiday.*amount/i.test(raw)) return 'holiday_amount';

  if (/1\.5[^0-9]*ชม/.test(h)) return 'ot_1_5_hours';
  if (/1\.5[^0-9]*จำนวนเงิน/.test(h)) return 'ot_1_5_amount';
  if (/2(\.0)?[^0-9]*ชม/.test(h)) return 'ot_2_hours';
  if (/2(\.0)?[^0-9]*จำนวนเงิน/.test(h)) return 'ot_2_amount';
  if (/3(\.0)?[^0-9]*ชม/.test(h)) return 'ot_3_hours';
  if (/3(\.0)?[^0-9]*จำนวนเงิน/.test(h)) return 'ot_3_amount';

  if (/เบี้ย.?กะ|shift/i.test(raw)) return 'shift_allowance';
  if (/ค่ารถ|รถรับส่ง|car/i.test(raw)) return 'car_allowance';
  if (/เบี้ยเลี้ยง|ค่าอาหาร|meal/i.test(raw)) return 'meal_allowance';
  if (/เดินทาง|พาหนะ|transport/i.test(raw)) return 'transport_allowance';
  if (/เบี้ยขยัน.*วัน|daily.?diligence/i.test(raw)) return 'daily_diligence';
  if (/เบี้ยขยัน.*เดือน|monthly.?diligence/i.test(raw)) return 'monthly_diligence';
  if (/ค่าครองชีพ/i.test(raw)) return 'cost_of_living';
  if (/เสี่ยงภัย|risk/i.test(raw)) return 'risk_allowance';

  if (/วันป่วย.*วัน/.test(raw)) return 'sick_days';
  if (/วันป่วย.*(เงิน|amount)/.test(raw)) return 'sick_amount';
  if (/พักร้อน.*วัน|vacation.*days/i.test(raw)) return 'vacation_days';
  if (/พักร้อน.*(เงิน|amount)|vacation.*amount/i.test(raw)) return 'vacation_amount';
  if (/ลากิจ.*วัน|business.*days/i.test(raw)) return 'business_leave_days';
  if (/ลากิจ.*(เงิน|amount)|business.*amount/i.test(raw)) return 'business_leave_amount';

  if (/รายรับอื่น|other.?income/i.test(raw)) return 'other_income';
  if (/คลอด|maternity/i.test(raw)) return 'maternity_fee';
  if (/โบนัส|bonus/i.test(raw)) return 'bonus_amount';
  if (/75%.*วัน|pay75.*days/i.test(raw)) return 'pay75_days';
  if (/75%.*(เงิน|amount)|pay75.*amount/i.test(raw)) return 'pay75_amount';
  if (/เบี้ยขยัน.*ประจำปี|annual.*diligence/i.test(raw)) return 'annual_diligence';

  if (/รวมรายรับ|gross|total.?income/i.test(raw)) return 'total_income';
  if (/ประกันสังคม|ss.?|sso/i.test(raw)) return 'deduct_ss';
  if (/ล่วงหน้า|advance/i.test(raw)) return 'deduct_advance';
  if (/เครื่องแบบ|uniform/i.test(raw)) return 'deduct_uniform';
  if (/กยศ|student.?loan/i.test(raw)) return 'deduct_student_loan';
  if (/ตามกฎหมาย|legal/i.test(raw)) return 'deduct_legal';
  if (/ภาษี.*หัก ณ ที่จ่าย|withholding/i.test(raw)) return 'deduct_withholding_tax';
  if (/รวมหัก|total.?deduct/i.test(raw)) return 'total_deduction';
  if (/รับสุทธิ|net.?pay/i.test(raw)) return 'net_pay';

  if (/สมทบ.?ประกัน|insurance/i.test(raw)) return 'account_ins_deduct';
  if (/ลงนาม|ลายเซ็น|sign/i.test(raw)) return 'signature_status';
  if (/หมายเหตุ|remark/i.test(raw)) return 'remark';
  if (/เพิ่มเติม|extra/i.test(raw)) return 'extra_info';
  if (/ฐาน.*ประกันสังคม|income.*ss.*base/i.test(raw)) return 'income_ss_base';

  return '';
}

/* ========= UI แสดง/แก้ไข Mapping ========= */
function showFieldMapping() {
  const mc = document.getElementById('mappingContainer');
  if (!window.excelMeta || !mc) return;

  const headers = (window.excelMeta.headers && window.excelMeta.headers.combined) || [];
  fieldMapping = {};

  // 1) ทำ Auto จาก FIXED_LETTER_MAP (บังคับตามคอลัมน์อักษร)
  const autoMap = {};
  Object.entries(FIXED_LETTER_MAP).forEach(([letter, field]) => {
    const idx = colLetterToIndex(letter);
    if (idx >= 0 && idx < headers.length) {
      autoMap[idx] = field;
    }
  });

  // 2) เติมช่องที่ยังว่าง (ถ้ามี) ด้วยการเดาจากหัวตาราง
  headers.forEach((h, i) => {
    if (autoMap[i]) return;
    const g = guessDbFieldFromHeader(h);
    if (g) autoMap[i] = g;
  });

  // apply ลง fieldMapping
  Object.assign(fieldMapping, autoMap);

  // ธงสำเร็จอัตโนมัติ
  window.didAutoMap = AUTO_MAP;

  // === แสดงสรุปการจับคู่ทั้งหมด ===
  const summaryRows = [];
  const lastIdx = Math.min(headers.length,  colLetterToIndex('BA') + 1); // จำกัดถึง BA
  for (let i = 0; i < lastIdx; i++) {
    const letter = indexToColLetter(i);
    const head = headers[i] || '';
    const f = autoMap[i] || '—';
    summaryRows.push(`
      <tr>
        <td class="text-center"><span class="badge bg-light text-dark">${letter}</span></td>
        <td>${head}</td>
        <td class="text-primary">${f}</td>
      </tr>
    `);
  }

  mc.innerHTML = `
    <div class="alert alert-success" style="border-left:4px solid #198754">
      ✅ ทำ Auto-Mapping (ตามคอลัมน์ A..BA) เรียบร้อย
      <div class="small text-muted">ระบบใช้คอลัมน์ตัวอักษรเป็นหลัก และเติมที่เหลือจากการเดาหัวตาราง</div>
    </div>

    <div class="card shadow-sm">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <div class="fw-semibold">สรุปการจับคู่ทั้งหมด</div>
          <button id="btnShowManualMap" class="btn btn-outline-secondary btn-sm">
            <i class="fa fa-sliders me-1"></i> แก้ไขการแม็พเอง
          </button>
        </div>
        <div class="table-responsive" style="max-height:340px; overflow:auto;">
          <table class="table table-sm table-bordered align-middle">
            <thead class="table-light">
              <tr>
                <th style="width:80px;" class="text-center">Column</th>
                <th>Header ในไฟล์</th>
                <th style="width:280px;">Field ที่แม็พ</th>
              </tr>
            </thead>
            <tbody>
              ${summaryRows.join('')}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  `;

  // ปุ่มเปิด UI แบบแก้เอง
  const btn = document.getElementById('btnShowManualMap');
  if (btn) btn.addEventListener('click', () => renderManualMappingUI(headers, autoMap));
}

/* ========== เรนเดอร์ UI ปรับเอง (พร้อมค่า default จาก autoMap) ========== */
function renderManualMappingUI(headers, defaultMap) {
  const mc = document.getElementById('mappingContainer');
  if (!mc) return;

  const grouped = HITACHI_DB_FIELDS.reduce((acc, f) => {
    acc[f.group] = acc[f.group] || [];
    acc[f.group].push(f);
    return acc;
  }, {});

  const buildOptions = (selectedVal) => {
    let opt = `<option value="">-- ไม่ใช้ --</option>`;
    Object.keys(grouped).forEach(g => {
      opt += `<optgroup label="${g}">`;
      grouped[g].forEach(f => {
        opt += `<option value="${f.value}" ${selectedVal===f.value?'selected':''}>${f.label}</option>`;
      });
      opt += `</optgroup>`;
    });
    return opt;
  };

  fieldMapping = {};
  const blocks = headers.map((header, idx) => {
    const guessed = (defaultMap && defaultMap[idx]) || '';
    if (guessed) fieldMapping[idx] = guessed;
    return `
      <div class="row g-2 align-items-center mb-2" style="background:#fff;padding:.75rem 1rem;border-radius:10px;border:1px solid #f1f3f4;">
        <div class="col-md-5">
          <div class="p-2 border rounded bg-light" style="border-left:4px solid #c70000;">
            <strong>${header || ''}</strong>
            <small class="text-muted d-block">คอลัมน์ ${indexToColLetter(idx)}</small>
          </div>
        </div>
        <div class="col-md-1 text-center"><i class="fas fa-arrow-right text-danger fa-lg"></i></div>
        <div class="col-md-6">
          <select class="form-select hitachi-mapping" data-excel-index="${idx}">
            ${buildOptions(guessed)}
          </select>
        </div>
      </div>
    `;
  });

  mc.innerHTML = `
    <div class="alert alert-info" style="border-left:4px solid #0d6efd">
      🔧 โหมดปรับแม็พด้วยตัวเอง (ระบบใส่ค่าเริ่มต้นจาก Auto ให้แล้ว)
    </div>
    ${blocks.join('')}
  `;

  mc.querySelectorAll('select.hitachi-mapping').forEach(sel => {
    sel.addEventListener('change', (e) => {
      const idx = parseInt(e.target.getAttribute('data-excel-index'), 10);
      const v = e.target.value || '';
      if (v) fieldMapping[idx] = v; else delete fieldMapping[idx];
    });
  });
}

/* ========= ตัวช่วย pick จาก header (fallback) ========= */
function _pickByHeader(row, names, HM) {
  const keys = Object.entries(HM || {});
  const normalize = s => String(s||'')
    .toLowerCase().replace(/\s+/g,'').replace(/[()\[\]\-_.\/]/g,'');

  for (const name of names) {
    const want = normalize(name);
    if (HM && HM[want] != null) return row[HM[want]]; // exact
    for (const [hkey, idx] of keys) { // fuzzy
      const hk = normalize(hkey);
      if (hk === want || hk.endsWith(want) || hk.includes(`_${want}`) || hk.includes(want)) {
        return row[idx];
      }
    }
  }
  return undefined;
}

/* ========= Mapper: Excel Row -> Payload ========= */
function mapRowToDatabase(_headers, row) {
  const HM = (window.excelMeta && window.excelMeta.headerMap) || {};
  const norm = s => (s||'').toString().replace(/\s+/g,'').replace(/[-_.]+/g,'').trim();

  // --- Company info ---
  const companyName   = (document.getElementById('companyNameInput')   || {}).value?.trim() || '';
  const departmentInp = (document.getElementById('departmentInput')    || {}).value?.trim() || '';
  const payPeriodDate = (document.getElementById('payPeriodDateInput') || {}).value || '';
  const payDate       = (document.getElementById('payDateInput')       || {}).value || '';
  const contactPerson = (document.getElementById('contactPersonInput') || {}).value?.trim() || '';

  const data = {
    company_name: companyName,
    company_department: departmentInp,
    contact_person: contactPerson,
    pay_period: payPeriodDate ? payPeriodDate.slice(0,7) : '',
    pay_date: toYMD(payDate) || null
  };

  const pick = (...names) => _pickByHeader(row, names, HM);

  // ===== 1) เติมค่าตาม fieldMapping (บังคับด้วยคอลัมน์อักษร) =====
  // แปลงชนิดตามประเภทฟิลด์
  const moneyLike = new Set([
    'total_income','total_deduction','net_pay','work_days_amount',
    'ot_1_5_amount','ot_2_amount','ot_3_amount',
    'sick_amount','vacation_amount','cost_of_living','meal_allowance',
    'transport_allowance','shift_allowance','car_allowance',
    'daily_diligence','monthly_diligence','risk_allowance',
    'business_leave_amount','other_income','maternity_fee','bonus_amount',
    'pay75_amount','annual_diligence',
    'deduct_ss','deduct_advance','deduct_uniform','deduct_student_loan',
    'deduct_legal','deduct_withholding_tax',
    'holiday_amount','account_ins_deduct','income_ss_base'
  ]);
  const numericLike = new Set([
    'sequence_no','work_days','ot_1_5_hours','ot_2_hours','ot_3_hours',
    'sick_days','vacation_days','business_leave_days',
    'pay75_days','holiday_hours_to_days','tradition_days','tradition_amount'
  ]); // ใส่เพิ่มได้ตามต้องการ

  Object.entries(fieldMapping || {}).forEach(([colIndexStr, dbField]) => {
    const colIndex = parseInt(colIndexStr, 10);
    let v = row[colIndex];

    if (dbField === 'account_number') {
      // ใช้ display text เพื่อคงเลข 0 นำหน้า
      const rowIndex = window.excelMeta.dataStartIndex + (window.currentRowIndex || 0);
      const text = getCellDisplayText(rowIndex, colIndex);
      data[dbField] = (text || '').replace(/\s/g,'');
      return;
    }

    if (dbField === 'start_date' || dbField === 'pay_date') {
      data[dbField] = toYMD(v);
      return;
    }

    if (moneyLike.has(dbField)) {
      data[dbField] = num(v).toFixed(2);
      return;
    }

    if (numericLike.has(dbField)) {
      data[dbField] = num(v);
      return;
    }

    if (dbField === 'employee_code' || dbField === 'employee_name' || dbField === 'department' ||
        dbField === 'signature_status' || dbField === 'remark' || dbField === 'extra_info') {
      data[dbField] = (v == null ? '' : String(v).trim());
      return;
    }

    // ค่าอื่น ๆ ที่ไม่เข้ากลุ่มข้างบน -> แปลงตัวเลขถ้าเป็นไปได้
    data[dbField] = (typeof v === 'number') ? v : (v == null ? '' : String(v).trim());
  });

  // ===== 2) Fallback เติมฟิลด์สำคัญถ้ายังว่าง =====
  if (!data.sequence_no)   data.sequence_no = parseInt(pick('ที่','ลำดับ','No')) || 0;
  if (!data.employee_code) data.employee_code = (pick('รหัส','รหัสพนักงาน','Employee Code')||'').toString().trim();
  if (!data.employee_name) {
    let name = pick('ชื่อ - นามสกุล','ชื่อนามสกุล','ชื่อ','Name');
    data.employee_name = String(name || '').trim();
  }
  if (!data.start_date) {
    const startRaw = pick('วัน','วัน เริ่มงาน','เริ่มงาน','Start Date');
    data.start_date = toYMD(startRaw);
  }
  if (!data.department) {
    data.department = String(pick('แผนก','หน่วยงาน','Department') || departmentInp || '').trim();
  }

  // คำนวณสุทธิถ้าจำเป็น
  const ti = num(data.total_income);
  const td = num(data.total_deduction);
  if (isFinite(ti) && isFinite(td)) {
    const calcNet = Math.round((ti - td) * 100) / 100;
    if (!isFinite(num(data.net_pay)) || Math.abs(num(data.net_pay) - calcNet) > 0.01) {
      data.net_pay = calcNet.toFixed(2);
    }
  }

  return data;
}

/* ====== Expose ====== */
window.showFieldMapping = showFieldMapping;
window.mapRowToDatabase = mapRowToDatabase;
