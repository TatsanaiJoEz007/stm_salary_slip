-- ตารางข้อมูลเงินเดือนแบบตารางเดียว (Single Table)
-- สำหรับจัดเก็บข้อมูลจากไฟล์ Excel: เงินเดือนโลตัสขอนแก่น 130.11.67 จ่าย10.12.67.xlsx

USE `stm_salary_slip`;

-- ตารางข้อมูลเงินเดือนครบถ้วน (tb_payroll_data)
CREATE TABLE `tb_payroll_data` (
    `payroll_id` int(11) NOT NULL AUTO_INCREMENT,
    
    -- ข้อมูลพื้นฐาน
    `company_name` varchar(200) NOT NULL DEFAULT 'บริษัท เอส.ที.เอ็ม. โปร เซอร์วิส จำกัด',
    `branch_name` varchar(200) NOT NULL DEFAULT 'คลังสินค้าโลตัส ขอนแก่น',
    `period_name` varchar(100) NOT NULL COMMENT 'เช่น 1-30 พฤศจิกายน 2567',
    `pay_date` date NOT NULL COMMENT 'วันที่จ่ายเงิน',
    `period_year` int(4) NOT NULL COMMENT 'ปี พ.ศ.',
    `period_month` int(2) NOT NULL COMMENT 'เดือน 1-12',
    
    -- ข้อมูลพนักงาน
    `employee_no` int(11) NOT NULL COMMENT 'ลำดับที่',
    `employee_code` varchar(20) NOT NULL COMMENT 'รหัสพนักงาน เช่น STM0623',
    `employee_name` varchar(200) NOT NULL COMMENT 'ชื่อ - นามสกุล',
    `start_work_date` date DEFAULT NULL COMMENT 'วันเริ่มงาน',
    `daily_wage` decimal(8,2) DEFAULT NULL COMMENT 'ค่าแรงต่อวัน',
    `department` varchar(100) DEFAULT NULL COMMENT 'แผนก',
    
    -- ข้อมูลวันทำงาน
    `work_days` int(3) DEFAULT 0 COMMENT 'วันทำงาน',
    `work_days_amount` decimal(10,2) DEFAULT 0 COMMENT 'จำนวนเงินวันทำงาน',
    `covid_quarantine_days` int(3) DEFAULT 0 COMMENT 'วันกักตัว Covid 19',
    `covid_quarantine_amount` decimal(10,2) DEFAULT 0 COMMENT 'จำนวนเงินกักตัว Covid',
    `holiday_absent_days` int(3) DEFAULT 0 COMMENT 'วันหยุด/ไม่มา',
    `holiday_absent_amount` decimal(10,2) DEFAULT 0 COMMENT 'จำนวนเงินวันหยุด',
    
    -- ข้อมูล OT (Overtime)
    `ot_1_0_hours` decimal(5,2) DEFAULT 0 COMMENT 'ชั่วโมง OT 1.0 เท่า',
    `ot_1_0_amount` decimal(10,2) DEFAULT 0 COMMENT 'จำนวนเงิน OT 1.0',
    `ot_1_5_hours` decimal(5,2) DEFAULT 0 COMMENT 'ชั่วโมง OT 1.5 เท่า',
    `ot_1_5_amount` decimal(10,2) DEFAULT 0 COMMENT 'จำนวนเงิน OT 1.5',
    `ot_2_0_hours` decimal(5,2) DEFAULT 0 COMMENT 'ชั่วโมง OT 2.0 เท่า',
    `ot_2_0_amount` decimal(10,2) DEFAULT 0 COMMENT 'จำนวนเงิน OT 2.0',
    `ot_3_0_hours` decimal(5,2) DEFAULT 0 COMMENT 'ชั่วโมง OT 3.0 เท่า',
    `ot_3_0_amount` decimal(10,2) DEFAULT 0 COMMENT 'จำนวนเงิน OT 3.0',
    
    -- ข้อมูลกะการทำงาน
    `shift_a_morning` int(3) DEFAULT 0 COMMENT 'กะเช้า A',
    `shift_b_afternoon` int(3) DEFAULT 0 COMMENT 'กะบ่าย B', 
    `shift_c_afternoon` int(3) DEFAULT 0 COMMENT 'กะบ่าย C',
    `shift_d_afternoon` int(3) DEFAULT 0 COMMENT 'กะบ่าย D',
    `shift_n_night` int(3) DEFAULT 0 COMMENT 'กะกลางคืน N',
    
    -- ข้อมูลวันลา
    `sick_personal_days` int(3) DEFAULT 0 COMMENT 'วันป่วย/กิจ',
    `sick_personal_amount` decimal(10,2) DEFAULT 0 COMMENT 'จำนวนเงินวันป่วย/กิจ',
    `vacation_days` int(3) DEFAULT 0 COMMENT 'วันพักร้อน',
    `vacation_amount` decimal(10,2) DEFAULT 0 COMMENT 'จำนวนเงินวันพักร้อน',
    
    -- ข้อมูลค่าตอบแทนพิเศษ
    `living_allowance_per_day` decimal(6,2) DEFAULT 0 COMMENT 'ค่าครองชีพต่อวัน',
    `living_allowance_total` decimal(10,2) DEFAULT 0 COMMENT 'ค่าครองชีพรวม',
    `driving_allowance` decimal(10,2) DEFAULT 0 COMMENT 'ค่าขับรถ RT',
    `diligence_allowance_per_day` decimal(6,2) DEFAULT 0 COMMENT 'เบี้ยขยันต่อวัน',
    `diligence_allowance_total` decimal(10,2) DEFAULT 0 COMMENT 'เบี้ยขยันรวม',
    `special_diligence_allowance` decimal(10,2) DEFAULT 0 COMMENT 'เบี้ยขยันพิเศษ',
    `meal_allowance` decimal(10,2) DEFAULT 0 COMMENT 'เบี้ยเลี้ยง',
    `april_diligence_allowance` decimal(10,2) DEFAULT 0 COMMENT 'เบี้ยขยันเมษา พาสุข',
    `frozen_heat_allowance` decimal(10,2) DEFAULT 0 COMMENT 'เบี้ยความเย็น/ความร้อน',
    
    -- รวมรายได้
    `total_income` decimal(12,2) DEFAULT 0 COMMENT 'รวมรายรับ',
    
    -- รายการหัก
    `social_security` decimal(10,2) DEFAULT 0 COMMENT 'ประกันสังคม',
    `student_loan` decimal(10,2) DEFAULT 0 COMMENT 'กยศ.',
    `health_check_fee` decimal(10,2) DEFAULT 0 COMMENT 'ค่าตรวจสุขภาพ',
    `advance_payment` decimal(10,2) DEFAULT 0 COMMENT 'เบิกล่วงหน้า/อื่นๆ',
    `other_deductions` decimal(10,2) DEFAULT 0 COMMENT 'รายการหักอื่นๆ',
    
    -- รวมรายการหัก
    `total_deductions` decimal(12,2) DEFAULT 0 COMMENT 'รวมรายการหัก',
    
    -- เงินรับสุทธิ
    `net_pay` decimal(12,2) DEFAULT 0 COMMENT 'เงินรับสุทธิ',
    
    -- ข้อมูลการจ่ายเงิน
    `bank_account_number` varchar(50) DEFAULT NULL COMMENT 'เลขที่บัญชี',
    `bank_name` varchar(100) DEFAULT NULL COMMENT 'ชื่อธนาคาร',
    `payment_method` enum('cash','transfer') DEFAULT 'transfer' COMMENT 'วิธีจ่ายเงิน',
    `signature_status` enum('signed','unsigned') DEFAULT 'unsigned' COMMENT 'สถานะลงชื่อรับเงิน',
    
    -- ข้อมูลการแยกธนบัตร/เหรียญ (สำหรับเงินสด)
    `cash_1000_notes` int(5) DEFAULT 0 COMMENT 'ธนบัตร 1000 บาท',
    `cash_500_notes` int(5) DEFAULT 0 COMMENT 'ธนบัตร 500 บาท',
    `cash_100_notes` int(5) DEFAULT 0 COMMENT 'ธนบัตร 100 บาท',
    `cash_50_notes` int(5) DEFAULT 0 COMMENT 'ธนบัตร 50 บาท',
    `cash_20_notes` int(5) DEFAULT 0 COMMENT 'ธนบัตร 20 บาท',
    `cash_10_coins` int(5) DEFAULT 0 COMMENT 'เหรียญ 10 บาท',
    `cash_5_coins` int(5) DEFAULT 0 COMMENT 'เหรียญ 5 บาท',
    `cash_1_coins` int(5) DEFAULT 0 COMMENT 'เหรียญ 1 บาท',
    `cash_total_breakdown` decimal(12,2) DEFAULT 0 COMMENT 'รวมเงินแยกธนบัตร',
    
    -- ข้อมูลระบบ
    `import_file_name` varchar(255) DEFAULT NULL COMMENT 'ชื่อไฟล์ที่ import',
    `import_date` datetime DEFAULT NULL COMMENT 'วันที่ import ข้อมูล',
    `import_by` int(11) DEFAULT NULL COMMENT 'ผู้ import ข้อมูล',
    `remarks` text DEFAULT NULL COMMENT 'หมายเหตุ',
    `status` enum('draft','approved','paid','cancelled') DEFAULT 'draft' COMMENT 'สถานะ',
    
    -- ข้อมูลการสร้างและแก้ไข
    `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `created_by` int(11) DEFAULT NULL,
    `updated_by` int(11) DEFAULT NULL,
    
    PRIMARY KEY (`payroll_id`),
    
    -- สร้าง Index สำหรับการค้นหา
    KEY `idx_employee_code` (`employee_code`),
    KEY `idx_employee_name` (`employee_name`),
    KEY `idx_period` (`period_year`, `period_month`),
    KEY `idx_pay_date` (`pay_date`),
    KEY `idx_company_branch` (`company_name`, `branch_name`),
    KEY `idx_department` (`department`),
    KEY `idx_status` (`status`),
    KEY `idx_payment_method` (`payment_method`),
    KEY `idx_net_pay` (`net_pay`),
    KEY `idx_total_income` (`total_income`),
    KEY `idx_import_date` (`import_date`),
    
    -- Composite Index สำหรับการค้นหาแบบผสม
    KEY `idx_employee_period` (`employee_code`, `period_year`, `period_month`),
    KEY `idx_branch_period` (`branch_name`, `period_year`, `period_month`),
    KEY `idx_department_period` (`department`, `period_year`, `period_month`)
    
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci 
COMMENT='ตารางข้อมูลเงินเดือนครบถ้วนแบบตารางเดียว';

-- สร้าง Views สำหรับการค้นหาและรายงาน

-- View สำหรับข้อมูลเงินเดือนรายเดือน
CREATE VIEW `v_monthly_payroll` AS
SELECT 
    company_name,
    branch_name,
    period_name,
    period_year,
    period_month,
    pay_date,
    COUNT(*) as total_employees,
    SUM(total_income) as total_gross_income,
    SUM(total_deductions) as total_deductions,
    SUM(net_pay) as total_net_pay,
    AVG(net_pay) as average_net_pay,
    status
FROM tb_payroll_data
GROUP BY company_name, branch_name, period_year, period_month, status
ORDER BY period_year DESC, period_month DESC;

-- View สำหรับข้อมูลเงินเดือนรายคน
CREATE VIEW `v_employee_payroll` AS
SELECT 
    employee_code,
    employee_name,
    department,
    period_name,
    period_year,
    period_month,
    daily_wage,
    work_days,
    total_income,
    total_deductions,
    net_pay,
    payment_method,
    bank_account_number,
    status,
    created_at
FROM tb_payroll_data
ORDER BY employee_code, period_year DESC, period_month DESC;

-- View สำหรับสถิติ OT
CREATE VIEW `v_overtime_summary` AS
SELECT 
    employee_code,
    employee_name,
    department,
    period_year,
    period_month,
    (ot_1_0_hours + ot_1_5_hours + ot_2_0_hours + ot_3_0_hours) as total_ot_hours,
    (ot_1_0_amount + ot_1_5_amount + ot_2_0_amount + ot_3_0_amount) as total_ot_amount,
    ot_1_0_hours,
    ot_1_5_hours,
    ot_2_0_hours,
    ot_3_0_hours
FROM tb_payroll_data
WHERE (ot_1_0_hours + ot_1_5_hours + ot_2_0_hours + ot_3_0_hours) > 0
ORDER BY total_ot_hours DESC;

-- View สำหรับการจ่ายเงินสด
CREATE VIEW `v_cash_payment_breakdown` AS
SELECT 
    period_year,
    period_month,
    branch_name,
    employee_code,
    employee_name,
    net_pay,
    cash_1000_notes,
    cash_500_notes,
    cash_100_notes,
    cash_50_notes,
    cash_20_notes,
    cash_10_coins,
    cash_5_coins,
    cash_1_coins,
    cash_total_breakdown
FROM tb_payroll_data
WHERE payment_method = 'cash'
ORDER BY period_year DESC, period_month DESC, employee_code;

-- สร้าง Stored Procedures สำหรับการคำนวณ

-- Procedure คำนวณเงินรับสุทธิ
DELIMITER //
CREATE PROCEDURE sp_calculate_net_pay(IN p_payroll_id INT)
BEGIN
    UPDATE tb_payroll_data 
    SET 
        total_income = COALESCE(work_days_amount, 0) + 
                      COALESCE(ot_1_0_amount, 0) + 
                      COALESCE(ot_1_5_amount, 0) + 
                      COALESCE(ot_2_0_amount, 0) + 
                      COALESCE(ot_3_0_amount, 0) + 
                      COALESCE(living_allowance_total, 0) + 
                      COALESCE(driving_allowance, 0) + 
                      COALESCE(diligence_allowance_total, 0) + 
                      COALESCE(special_diligence_allowance, 0) + 
                      COALESCE(meal_allowance, 0) + 
                      COALESCE(april_diligence_allowance, 0) + 
                      COALESCE(frozen_heat_allowance, 0),
        
        total_deductions = COALESCE(social_security, 0) + 
                          COALESCE(student_loan, 0) + 
                          COALESCE(health_check_fee, 0) + 
                          COALESCE(advance_payment, 0) + 
                          COALESCE(other_deductions, 0)
    WHERE payroll_id = p_payroll_id;
    
    UPDATE tb_payroll_data 
    SET net_pay = total_income - total_deductions
    WHERE payroll_id = p_payroll_id;
END //
DELIMITER ;

-- Procedure คำนวณการแยกธนบัตร/เหรียญ
DELIMITER //
CREATE PROCEDURE sp_calculate_cash_breakdown(IN p_payroll_id INT)
BEGIN
    DECLARE v_net_pay DECIMAL(12,2);
    DECLARE v_remaining DECIMAL(12,2);
    
    SELECT net_pay INTO v_net_pay 
    FROM tb_payroll_data 
    WHERE payroll_id = p_payroll_id AND payment_method = 'cash';
    
    IF v_net_pay IS NOT NULL THEN
        SET v_remaining = v_net_pay;
        
        UPDATE tb_payroll_data SET
            cash_1000_notes = FLOOR(v_remaining / 1000),
            cash_500_notes = FLOOR((v_remaining % 1000) / 500),
            cash_100_notes = FLOOR(((v_remaining % 1000) % 500) / 100),
            cash_50_notes = FLOOR((((v_remaining % 1000) % 500) % 100) / 50),
            cash_20_notes = FLOOR(((((v_remaining % 1000) % 500) % 100) % 50) / 20),
            cash_10_coins = FLOOR((((((v_remaining % 1000) % 500) % 100) % 50) % 20) / 10),
            cash_5_coins = FLOOR(((((((v_remaining % 1000) % 500) % 100) % 50) % 20) % 10) / 5),
            cash_1_coins = ((((((v_remaining % 1000) % 500) % 100) % 50) % 20) % 10) % 5,
            cash_total_breakdown = v_net_pay
        WHERE payroll_id = p_payroll_id;
    END IF;
END //
DELIMITER ;

-- เพิ่มข้อมูลตัวอย่าง
INSERT INTO `tb_payroll_data` (
    `company_name`,
    `branch_name`, 
    `period_name`,
    `pay_date`,
    `period_year`,
    `period_month`,
    `employee_no`,
    `employee_code`,
    `employee_name`,
    `daily_wage`,
    `work_days`,
    `total_income`,
    `social_security`,
    `total_deductions`,
    `net_pay`,
    `payment_method`,
    `status`
) VALUES 
(
    'บริษัท เอส.ที.เอ็ม. โปร เซอร์วิส จำกัด',
    'คลังสินค้าโลตัส ขอนแก่น',
    '1-30 พฤศจิกายน 2567',
    '2024-12-10',
    2567,
    11,
    1,
    'STM0623',
    'นายไมตรี สีท้าว',
    350.00,
    30,
    12143.50,
    438.00,
    438.00,
    11705.50,
    'transfer',
    'approved'
),
(
    'บริษัท เอส.ที.เอ็ม. โปร เซอร์วิส จำกัด',
    'คลังสินค้าโลตัส ขอนแก่น',
    '1-30 พฤศจิกายน 2567',
    '2024-12-10',
    2567,
    11,
    2,
    'STM0628',
    'นางสาวสุกัญญา สีลับขวา',
    350.00,
    28,
    11078.00,
    3438.00,
    3438.00,
    7640.00,
    'cash',
    'approved'
);