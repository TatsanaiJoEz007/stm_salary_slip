/* mapping_mid.js — โปรไฟล์ MID (ล็อกคอลัมน์ตามตัวอักษร B..CI)
 * - ไม่พึ่งชื่อหัวตาราง ไม่เดาเอง
 * - แสดงสรุป mapping ตามคอลัมน์ตัวอักษรที่ล็อกไว้เท่านั้น
 * - bank_account_no (CI) คงรูปแบบ “ตามที่แสดงในไฟล์” (ศูนย์นำหน้า/ขีด) โดยอ่าน cell.w ผ่าน getCellDisplayText()
 */

/* ========= Utils ========= */
function _colLetterToIndex(col) {
  let n = 0;
  const s = String(col).trim().toUpperCase();
  for (let i = 0; i < s.length; i++) n = n * 26 + (s.charCodeAt(i) - 64);
  return n - 1;
}
function _cleanKeepFormat(str) {
  if (str == null) return '';
  let s = String(str);
  s = s.replace(/\u2013|\u2014/g, '-');       // en/em dash -> hyphen
  s = s.replace(/[\u200B-\u200D\uFEFF]/g, ''); // zero-width
  return s.trim();
}
function _getDisplayOrRaw(row, colLetter, meta) {
  const idx = _colLetterToIndex(colLetter);
  let v = (Array.isArray(row) && idx < row.length) ? row[idx] : '';

  // ถ้าเป็นเลข/ว่าง → อ่านค่าที่ “แสดง” ในเซลล์ก่อน (cell.w) เพื่อคง format
  if (typeof v === 'number' || v === '' || v == null) {
    try {
      if (typeof window.getCellDisplayText === 'function' && meta) {
        const baseRow = (meta.dataStartIndex || 0);
        const r = (window.currentRowIndex || 0) + baseRow;
        const display = window.getCellDisplayText(r, idx);
        if (display != null && String(display).trim() !== '') v = display;
      }
    } catch (_) {}
  }
  return _cleanKeepFormat(v);
}

/* ========= FIXED MAP (ตามที่ผู้ใช้ระบุ) =========
   หมายเหตุ:
   - BS และ BU ทั้งคู่ = mixed_small_additions → รวมสองช่องเป็นฟิลด์เดียว
*/
const FIXED_MAP = [
  ['B','employee_code','รหัสพนักงาน'],
  ['C','employee_name','ชื่อ - นามสกุล'],
  ['D','department','แผนก'],
  ['E','start_work_date','เริ่มงาน'],
  ['F','daily_wage','ค่าแรง'],
  ['G','work_days','วันทำงาน'],
  ['H','work_amount','จำนวนเงินค่าแรง'],

  ['I','special_holiday_days','วันพิเศษ'],
  ['J','special_holiday_amount','จำนวนเงินวันพิเศษ'],
  ['K','trad_holiday_days','วันประเพณี'],
  ['L','trad_holiday_amount','จำนวนเงินวันประเพณี'],

  ['M','pay75_days','pay75_days'],
  ['N','pay75_amount','pay75_amount'],
  ['O','pay50_days','pay50_days'],
  ['P','pay50_amount','pay50_amount'],

  ['Q','ot1_hours','OT 1 ชม.'],
  ['R','ot1_amount','OT 1 จำนวนเงิน'],
  ['S','ot15_hours','OT 1.5 ชม.'],
  ['T','ot15_amount','OT 1.5 จำนวนเงิน'],
  ['U','ot15_35_hours','OT 1.5/3.5 ชม.'],
  ['V','ot15_35_amount','OT 1.5/3.5 จำนวนเงิน'],
  ['W','ot2_hours','OT 2 ชม.'],
  ['X','ot2_amount','OT 2 จำนวนเงิน'],
  ['Y','ot3_hours','OT 3 ชม.'],
  ['Z','ot3_amount','OT 3 จำนวนเงิน'],
  ['AA','ot3_35_hours','OT 3/3.5 ชม.'],
  ['AB','ot3_35_amount','OT 3/3.5 จำนวนเงิน'],

  ['AC','shift_morning_days','เช้ากะ วัน'],
  ['AD','shift_morning_amount','เช้ากะ เงิน'],
  ['AE','shift_afternoon_days','บ่ายกะ วัน'],
  ['AF','shift_afternoon_amount','บ่ายกะ เงิน'],
  ['AG','shift_night_days','กลางคืนกะ วัน'],
  ['AH','shift_night_amount','กลางคืนกะ เงิน'],

  ['AI','shift_a_days','กะ A วัน'],
  ['AJ','shift_a_amount','กะ A เงิน'],
  ['AK','shift_b_days','กะ B วัน'],
  ['AL','shift_b_amount','กะ B เงิน'],
  ['AM','shift_c_days','กะ C วัน'],
  ['AN','shift_c_amount','กะ C เงิน'],

  ['AO','meal_allowance','ค่าอาหาร'],
  ['AP','meal_ot_allowance','ค่าอาหาร OT'],
  ['AQ','diligence_week','เบี้ยขยันรายสัปดาห์'],
  ['AR','diligence_month','เบี้ยขยันรายเดือน'],
  ['AS','continuous_work_allowance','ค่าทำงานต่อเนื่อง'],
  ['AT','evaluation_income_monthly','ค่าประเมินรายเดือน'],
  ['AU','special_income','รายรับพิเศษ'],
  ['AV','remote_allowance','ค่า Remote'],
  ['AW','vacation_refund','คืนวันหยุดพักร้อน'],

  ['AX','leave_vacation','ลาพักร้อน'],
  ['AY','leave_sick','ลาป่วย'],
  ['AZ','leave_business','ลากิจ'],
  ['BA','leave_merit','ลาอุปสมบท/ทำบุญ'],
  ['BB','leave_maternity','ลาคลอด'],

  ['BC','bonus','โบนัส'],
  ['BD','extrapay','จ่ายพิเศษ'],
  ['BE','incentive','incentive'],
  ['BF','special2','special2'],
  ['BG','experience_allowance','ค่าประสบการณ์'],
  ['BH','skill_allowance','ค่าความสามารถ'],
  ['BI','per_diem','ค่าเบี้ยเลี้ยง'],
  ['BJ','night_meal_allowance','ค่าอาหารกลางคืน'],
  ['BK','camera_allowance','ค่าเครื่องกล้อง'],
  ['BL','paper_allowance','ค่าเอกสาร'],
  ['BM','transport_self_allowance','ค่าเดินทางเอง'],
  ['BN','stain_allowance','ค่าเลอะเปื้อน'],
  ['BO','heat_allowance','ค่าเสี่ยงความร้อน'],

  ['BT','skill2_allowance','skill2_allowance'],
  ['BV','position_driver_allowance','ค่า ตำแหน่ง/ขับรถ'],
  ['BW','risk_machine_dust_allowance','ค่าเสี่ยงเครื่อง/ฝุ่น'],

  ['BX','retroactive','ย้อนหลัง (retroactive)'],
  ['BY','total_earnings','รวมรายรับ'],

  ['BZ','deduct_ssf','ปกส.'],
  ['CA','deduct_uniform','ค่าชุด'],
  ['CB','deduct_advance_repay','ชำระคืนเงินเบิกล่วงหน้า'],
  ['CC','deduct_garnishment','ชำระหนี้ บังคับคดี'],
  ['CD','deduct_student_loan','ชำระหนี้ กยศ.'],
  ['CE','deduct_wirecut','หักลาย'],
  ['CF','deduct_other','อื่นๆ'],
  ['CG','total_deductions','รวมหัก'],
  ['CH','net_pay','สุทธิรับเงิน'],

  ['CI','bank_account_no','เลขที่บัญชี']
];

/* ========= Mapper: Excel Row → Payload ========= */
function mapRowToDatabase(_headersIgnored, row, meta) {
  const obj = {};

  // 1) เติมตาม FIXED_MAP
  for (const [col, key] of FIXED_MAP) {
    // พิเศษ: bank_account_no ต้องคงรูปแบบจากไฟล์
    if (key === 'bank_account_no') {
      obj[key] = _getDisplayOrRaw(row, col, meta);
    } else {
      obj[key] = _getDisplayOrRaw(row, col, meta);
    }
  }

  // 2) รวม BS + BU → mixed_small_additions
  const bs = _getDisplayOrRaw(row, 'BS', meta);
  const bu = _getDisplayOrRaw(row, 'BU', meta);
  obj.mixed_small_additions = (bs && bu) ? (bs + ' ' + bu) : (bs || bu || '');

  return obj;
}

/* ========= UI: สรุปการจับคู่ (แสดงเฉพาะ FIXED_MAP) ========= */
function showFieldMapping() {
  const el = document.getElementById('mappingContainer');
  if (!el) return;

  let rows = '';
  for (const [col, key, label] of FIXED_MAP) {
    rows += `
      <tr>
        <td class="text-center"><span class="badge bg-light text-dark">${col}</span></td>
        <td>${label || ''}</td>
        <td><code>${key}</code></td>
      </tr>`;
  }

  el.innerHTML = `
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <strong>สรุปการจับคู่คอลัมน์ (MID)</strong>
        <span class="text-muted small">ล็อกตามตัวอักษรคอลัมน์ B..CI</span>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive" style="max-height:340px; overflow:auto;">
          <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th style="width:80px;" class="text-center">Column</th>
                <th>หัวข้อ</th>
                <th style="width:280px;">DB Field</th>
              </tr>
            </thead>
            <tbody>${rows}</tbody>
          </table>
        </div>
        <div class="p-3 text-muted" style="border-top:1px solid #eee;">
          * <code>bank_account_no</code> (CI) จะคงค่าตามที่ “แสดง” ในไฟล์ (เช่น 025-8-18071-2) โดยไม่ตัดศูนย์/ขีด<br/>
          * BS และ BU จะถูกรวมเป็น <code>mixed_small_additions</code>
        </div>
      </div>
    </div>
  `;

  // เพื่อความเข้ากันได้—บางส่วนของหน้าอาจอ่าน window.fieldMapping
  const fm = {};
  for (const [col, key] of FIXED_MAP) {
    fm[_colLetterToIndex(col)] = key;
  }
  window.fieldMapping = fm;
}

/* ========= Export ========= */
window.mapRowToDatabase = mapRowToDatabase;
window.showFieldMapping = showFieldMapping;