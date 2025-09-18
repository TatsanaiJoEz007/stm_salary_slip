-- สร้างฐานข้อมูล stm_salary_slip
CREATE DATABASE IF NOT EXISTS `stm_salary_slip` 
CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

USE `stm_salary_slip`;

-- ตารางผู้ใช้งาน (tb_user)
CREATE TABLE `tb_user` (
    `user_id` int(11) NOT NULL AUTO_INCREMENT,
    `user_firstname` varchar(100) NOT NULL,
    `user_lastname` varchar(100) NOT NULL,
    `user_email` varchar(150) NOT NULL UNIQUE,
    `user_pass` varchar(255) NOT NULL,
    `user_phone` varchar(20) DEFAULT NULL,
    `user_profile_image` varchar(255) DEFAULT NULL,
    `user_type` int(3) NOT NULL DEFAULT 1 COMMENT '999=admin, 1=employee',
    `user_status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1=active, 0=inactive, 2=suspended',
    `user_employee_id` varchar(20) DEFAULT NULL,
    `user_department` varchar(100) DEFAULT NULL,
    `user_position` varchar(100) DEFAULT NULL,
    `user_hire_date` date DEFAULT NULL,
    `user_salary` decimal(10,2) DEFAULT NULL,
    `last_login` datetime DEFAULT NULL,
    `last_login_ip` varchar(45) DEFAULT NULL,
    `password_changed_at` datetime DEFAULT NULL,
    `email_verified_at` datetime DEFAULT NULL,
    `remember_token` varchar(255) DEFAULT NULL,
    `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `created_by` int(11) DEFAULT NULL,
    `updated_by` int(11) DEFAULT NULL,
    PRIMARY KEY (`user_id`),
    KEY `idx_user_email` (`user_email`),
    KEY `idx_user_type` (`user_type`),
    KEY `idx_user_status` (`user_status`),
    KEY `idx_employee_id` (`user_employee_id`),
    KEY `idx_department` (`user_department`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ตารางบันทึกการใช้งาน (tb_logs)
CREATE TABLE `tb_logs` (
    `log_id` int(11) NOT NULL AUTO_INCREMENT,
    `user_id` int(11) DEFAULT NULL,
    `log_type` varchar(50) NOT NULL COMMENT 'login, logout, view, create, update, delete, download, upload, error',
    `log_action` varchar(100) NOT NULL,
    `log_description` text DEFAULT NULL,
    `log_ip_address` varchar(45) NOT NULL,
    `log_user_agent` text DEFAULT NULL,
    `log_session_id` varchar(255) DEFAULT NULL,
    `log_url` varchar(500) DEFAULT NULL,
    `log_method` varchar(10) DEFAULT NULL COMMENT 'GET, POST, PUT, DELETE',
    `log_data` json DEFAULT NULL COMMENT 'ข้อมูลเพิ่มเติมในรูปแบบ JSON',
    `log_status` varchar(20) DEFAULT 'success' COMMENT 'success, failed, error',
    `log_response_code` int(4) DEFAULT NULL,
    `log_response_time` decimal(8,3) DEFAULT NULL COMMENT 'เวลาตอบสนองเป็นวินาที',
    `log_file_affected` varchar(255) DEFAULT NULL,
    `log_old_values` json DEFAULT NULL COMMENT 'ค่าเดิมก่อนการแก้ไข',
    `log_new_values` json DEFAULT NULL COMMENT 'ค่าใหม่หลังการแก้ไข',
    `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`log_id`),
    KEY `idx_user_id` (`user_id`),
    KEY `idx_log_type` (`log_type`),
    KEY `idx_log_action` (`log_action`),
    KEY `idx_created_at` (`created_at`),
    KEY `idx_log_status` (`log_status`),
    KEY `idx_ip_address` (`log_ip_address`),
    FOREIGN KEY (`user_id`) REFERENCES `tb_user`(`user_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ตารางเซสชันที่กำลังใช้งาน (tb_active_sessions)
CREATE TABLE `tb_active_sessions` (
    `session_id` varchar(255) NOT NULL,
    `user_id` int(11) NOT NULL,
    `ip_address` varchar(45) NOT NULL,
    `user_agent` text DEFAULT NULL,
    `login_time` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_activity` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `is_mobile` tinyint(1) DEFAULT 0,
    `browser_name` varchar(50) DEFAULT NULL,
    `os_name` varchar(50) DEFAULT NULL,
    `location` varchar(100) DEFAULT NULL,
    `status` enum('active','expired','logout') DEFAULT 'active',
    PRIMARY KEY (`session_id`),
    KEY `idx_user_id` (`user_id`),
    KEY `idx_last_activity` (`last_activity`),
    KEY `idx_status` (`status`),
    FOREIGN KEY (`user_id`) REFERENCES `tb_user`(`user_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ตารางการตั้งค่าระบบ (tb_system_settings)
CREATE TABLE `tb_system_settings` (
    `setting_id` int(11) NOT NULL AUTO_INCREMENT,
    `setting_key` varchar(100) NOT NULL UNIQUE,
    `setting_value` text DEFAULT NULL,
    `setting_type` varchar(20) DEFAULT 'string' COMMENT 'string, int, float, boolean, json',
    `setting_group` varchar(50) DEFAULT 'general',
    `setting_description` text DEFAULT NULL,
    `is_public` tinyint(1) DEFAULT 0 COMMENT '1=สามารถเรียกดูได้โดยไม่ต้อง login',
    `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `updated_by` int(11) DEFAULT NULL,
    PRIMARY KEY (`setting_id`),
    KEY `idx_setting_key` (`setting_key`),
    KEY `idx_setting_group` (`setting_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ตารางแผนก (tb_departments)
CREATE TABLE `tb_departments` (
    `dept_id` int(11) NOT NULL AUTO_INCREMENT,
    `dept_code` varchar(20) NOT NULL UNIQUE,
    `dept_name` varchar(100) NOT NULL,
    `dept_description` text DEFAULT NULL,
    `dept_manager_id` int(11) DEFAULT NULL,
    `dept_parent_id` int(11) DEFAULT NULL,
    `dept_status` tinyint(1) DEFAULT 1,
    `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`dept_id`),
    KEY `idx_dept_code` (`dept_code`),
    KEY `idx_dept_status` (`dept_status`),
    FOREIGN KEY (`dept_manager_id`) REFERENCES `tb_user`(`user_id`) ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (`dept_parent_id`) REFERENCES `tb_departments`(`dept_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ตารางตำแหน่งงาน (tb_positions)
CREATE TABLE `tb_positions` (
    `position_id` int(11) NOT NULL AUTO_INCREMENT,
    `position_code` varchar(20) NOT NULL UNIQUE,
    `position_name` varchar(100) NOT NULL,
    `position_level` int(3) DEFAULT 1,
    `min_salary` decimal(10,2) DEFAULT NULL,
    `max_salary` decimal(10,2) DEFAULT NULL,
    `position_description` text DEFAULT NULL,
    `dept_id` int(11) DEFAULT NULL,
    `position_status` tinyint(1) DEFAULT 1,
    `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`position_id`),
    KEY `idx_position_code` (`position_code`),
    KEY `idx_dept_id` (`dept_id`),
    FOREIGN KEY (`dept_id`) REFERENCES `tb_departments`(`dept_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- เพิ่มข้อมูลเริ่มต้น

-- สร้างผู้ใช้ Admin เริ่มต้น
INSERT INTO `tb_user` (
    `user_firstname`, 
    `user_lastname`, 
    `user_email`, 
    `user_pass`, 
    `user_type`, 
    `user_status`,
    `user_employee_id`,
    `user_department`,
    `user_position`,
    `password_changed_at`
) VALUES (
    'Administrator',
    'System',
    'admin@stm.com',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', -- password: password
    999,
    1,
    'ADM001',
    'IT Department',
    'System Administrator',
    NOW()
);

-- เพิ่มแผนกเริ่มต้น
INSERT INTO `tb_departments` (`dept_code`, `dept_name`, `dept_description`) VALUES
('IT', 'Information Technology', 'แผนกเทคโนโลยีสารสนเทศ'),
('HR', 'Human Resources', 'แผนกทรัพยากรบุคคล'),
('FN', 'Finance', 'แผนกการเงิน'),
('MK', 'Marketing', 'แผนกการตลาด'),
('OP', 'Operations', 'แผนกปฏิบัติการ');

-- เพิ่มตำแหน่งงานเริ่มต้น
INSERT INTO `tb_positions` (`position_code`, `position_name`, `position_level`, `min_salary`, `max_salary`, `dept_id`) VALUES
('MGR', 'Manager', 5, 50000.00, 80000.00, 1),
('TL', 'Team Leader', 4, 35000.00, 55000.00, 1),
('SR', 'Senior', 3, 25000.00, 40000.00, 1),
('JR', 'Junior', 2, 18000.00, 30000.00, 1),
('IN', 'Intern', 1, 12000.00, 18000.00, 1);

-- การตั้งค่าระบบเริ่มต้น
INSERT INTO `tb_system_settings` (`setting_key`, `setting_value`, `setting_type`, `setting_group`, `setting_description`) VALUES
('site_name', 'STM Salary Slip System', 'string', 'general', 'ชื่อระบบ'),
('site_description', 'ระบบจัดการใบเงินเดือน', 'string', 'general', 'คำอธิบายระบบ'),
('max_login_attempts', '5', 'int', 'security', 'จำนวนครั้งสูงสุดในการ login ที่ผิดพลาด'),
('login_lockout_time', '15', 'int', 'security', 'เวลาล็อค account (นาที)'),
('session_timeout', '1440', 'int', 'security', 'เวลา session หมดอายุ (นาที)'),
('password_min_length', '6', 'int', 'security', 'ความยาวรหัสผ่านขั้นต่ำ'),
('enable_email_verification', '0', 'boolean', 'security', 'เปิดใช้การยืนยันอีเมล'),
('default_timezone', 'Asia/Bangkok', 'string', 'general', 'เขตเวลาเริ่มต้น'),
('date_format', 'd/m/Y', 'string', 'general', 'รูปแบบวันที่'),
('currency_symbol', '฿', 'string', 'general', 'สัญลักษณ์เงินตรา');

-- สร้าง Views สำหรับการใช้งาน

-- View สำหรับดูข้อมูลผู้ใช้พร้อมแผนก
CREATE VIEW `v_users` AS
SELECT 
    u.user_id,
    u.user_firstname,
    u.user_lastname,
    CONCAT(u.user_firstname, ' ', u.user_lastname) AS full_name,
    u.user_email,
    u.user_phone,
    u.user_employee_id,
    d.dept_name,
    p.position_name,
    u.user_type,
    CASE 
        WHEN u.user_type = 999 THEN 'Administrator'
        WHEN u.user_type = 1 THEN 'Employee'
        ELSE 'Unknown'
    END AS user_type_name,
    u.user_status,
    CASE 
        WHEN u.user_status = 1 THEN 'Active'
        WHEN u.user_status = 0 THEN 'Inactive'
        WHEN u.user_status = 2 THEN 'Suspended'
        ELSE 'Unknown'
    END AS user_status_name,
    u.last_login,
    u.created_at
FROM tb_user u
LEFT JOIN tb_departments d ON u.user_department = d.dept_code
LEFT JOIN tb_positions p ON u.user_position = p.position_code;

-- View สำหรับดู Login Logs
CREATE VIEW `v_login_logs` AS
SELECT 
    l.log_id,
    l.user_id,
    u.user_firstname,
    u.user_lastname,
    u.user_email,
    l.log_type,
    l.log_action,
    l.log_ip_address,
    l.log_status,
    l.created_at
FROM tb_logs l
LEFT JOIN tb_user u ON l.user_id = u.user_id
WHERE l.log_type IN ('login', 'logout')
ORDER BY l.created_at DESC;

-- View สำหรับดู Active Sessions
CREATE VIEW `v_active_sessions` AS
SELECT 
    s.session_id,
    s.user_id,
    u.user_firstname,
    u.user_lastname,
    u.user_email,
    s.ip_address,
    s.browser_name,
    s.os_name,
    s.login_time,
    s.last_activity,
    TIMESTAMPDIFF(MINUTE, s.last_activity, NOW()) AS minutes_inactive,
    s.status
FROM tb_active_sessions s
LEFT JOIN tb_user u ON s.user_id = u.user_id
WHERE s.status = 'active';

-- สร้าง Stored Procedures

-- Procedure สำหรับบันทึก Log
DELIMITER //
CREATE PROCEDURE sp_log_activity(
    IN p_user_id INT,
    IN p_log_type VARCHAR(50),
    IN p_log_action VARCHAR(100),
    IN p_log_description TEXT,
    IN p_ip_address VARCHAR(45),
    IN p_user_agent TEXT,
    IN p_session_id VARCHAR(255),
    IN p_url VARCHAR(500),
    IN p_method VARCHAR(10),
    IN p_status VARCHAR(20)
)
BEGIN
    INSERT INTO tb_logs (
        user_id, log_type, log_action, log_description,
        log_ip_address, log_user_agent, log_session_id,
        log_url, log_method, log_status
    ) VALUES (
        p_user_id, p_log_type, p_log_action, p_log_description,
        p_ip_address, p_user_agent, p_session_id,
        p_url, p_method, p_status
    );
END //
DELIMITER ;

-- Procedure สำหรับจัดการ Active Session
DELIMITER //
CREATE PROCEDURE sp_manage_session(
    IN p_action VARCHAR(20),
    IN p_session_id VARCHAR(255),
    IN p_user_id INT,
    IN p_ip_address VARCHAR(45),
    IN p_user_agent TEXT
)
BEGIN
    IF p_action = 'CREATE' THEN
        -- ลบ session เก่าของ user เดียวกัน (ถ้าต้องการให้ login ได้แค่ที่เดียว)
        -- DELETE FROM tb_active_sessions WHERE user_id = p_user_id;
        
        INSERT INTO tb_active_sessions (
            session_id, user_id, ip_address, user_agent
        ) VALUES (
            p_session_id, p_user_id, p_ip_address, p_user_agent
        );
        
    ELSEIF p_action = 'UPDATE' THEN
        UPDATE tb_active_sessions 
        SET last_activity = NOW()
        WHERE session_id = p_session_id;
        
    ELSEIF p_action = 'DELETE' THEN
        UPDATE tb_active_sessions 
        SET status = 'logout'
        WHERE session_id = p_session_id;
        
    ELSEIF p_action = 'CLEANUP' THEN
        -- ลบ session ที่ไม่ได้ใช้งานเกิน 24 ชั่วโมง
        UPDATE tb_active_sessions 
        SET status = 'expired'
        WHERE last_activity < DATE_SUB(NOW(), INTERVAL 24 HOUR)
        AND status = 'active';
    END IF;
END //
DELIMITER ;

-- สร้าง Triggers

-- Trigger สำหรับอัปเดต last_login เมื่อมีการ login สำเร็จ
DELIMITER //
CREATE TRIGGER tr_update_last_login
AFTER INSERT ON tb_logs
FOR EACH ROW
BEGIN
    IF NEW.log_type = 'login' AND NEW.log_status = 'success' THEN
        UPDATE tb_user 
        SET last_login = NOW(),
            last_login_ip = NEW.log_ip_address
        WHERE user_id = NEW.user_id;
    END IF;
END //
DELIMITER ;

-- สร้าง Events สำหรับงานที่ทำเป็นประจำ

-- Event สำหรับลบ logs เก่า (เก็บแค่ 6 เดือน)
CREATE EVENT ev_cleanup_old_logs
ON SCHEDULE EVERY 1 DAY
STARTS CURRENT_TIMESTAMP
DO
BEGIN
    DELETE FROM tb_logs 
    WHERE created_at < DATE_SUB(NOW(), INTERVAL 6 MONTH);
END;

-- Event สำหรับล้าง session หมดอายุ
CREATE EVENT ev_cleanup_expired_sessions
ON SCHEDULE EVERY 1 HOUR
STARTS CURRENT_TIMESTAMP
DO
BEGIN
    CALL sp_manage_session('CLEANUP', '', 0, '', '');
END;

-- เปิดใช้งาน Event Scheduler
SET GLOBAL event_scheduler = ON;่มแผนกเริ่มต้น
INSERT INTO `tb_departments` (`dept_code`, `dept_name`, `dept_description`) VALUES
('IT', 'Information Technology', 'แผนกเทคโนโลยีสารสนเทศ'),
('HR', 'Human Resources', 'แผนกทรัพยากรบุคคล'),
('FN', 'Finance', 'แผนกการเงิน'),
('MK', 'Marketing', 'แผนกการตลาด'),
('OP', 'Operations', 'แผนกปฏิบัติการ');

-- เพิ่มตำแหน่งงานเริ่มต้น
INSERT INTO `tb_positions` (`position_code`, `position_name`, `position_level`, `min_salary`, `max_salary`, `dept_id`) VALUES
('MGR', 'Manager', 5, 50000.00, 80000.00, 1),
('TL', 'Team Leader', 4, 35000.00, 55000.00, 1),
('SR', 'Senior', 3, 25000.00, 40000.00, 1),
('JR', 'Junior', 2, 18000.00, 30000.00, 1),
('IN', 'Intern', 1, 12000.00, 18000.00, 1);

-- การตั้งค่าระบบเริ่มต้น
INSERT INTO `tb_system_settings` (`setting_key`, `setting_value`, `setting_type`, `setting_group`, `setting_description`) VALUES
('site_name', 'STM Salary Slip System', 'string', 'general', 'ชื่อระบบ'),
('site_description', 'ระบบจัดการใบเงินเดือน', 'string', 'general', 'คำอธิบายระบบ'),
('max_login_attempts', '5', 'int', 'security', 'จำนวนครั้งสูงสุดในการ login ที่ผิดพลาด'),
('login_lockout_time', '15', 'int', 'security', 'เวลาล็อค account (นาที)'),
('session_timeout', '1440', 'int', 'security', 'เวลา session หมดอายุ (นาที)'),
('password_min_length', '6', 'int', 'security', 'ความยาวรหัสผ่านขั้นต่ำ'),
('enable_email_verification', '0', 'boolean', 'security', 'เปิดใช้การยืนยันอีเมล'),
('default_timezone', 'Asia/Bangkok', 'string', 'general', 'เขตเวลาเริ่มต้น'),
('date_format', 'd/m/Y', 'string', 'general', 'รูปแบบวันที่'),
('currency_symbol', '฿', 'string', 'general', 'สัญลักษณ์เงินตรา');

-- สร้าง Views สำหรับการใช้งาน

-- View สำหรับดูข้อมูลผู้ใช้พร้อมแผนก
CREATE VIEW `v_users` AS
SELECT 
    u.user_id,
    u.user_firstname,
    u.user_lastname,
    CONCAT(u.user_firstname, ' ', u.user_lastname) AS full_name,
    u.user_email,
    u.user_phone,
    u.user_employee_id,
    d.dept_name,
    p.position_name,
    u.user_type,
    CASE 
        WHEN u.user_type = 999 THEN 'Administrator'
        WHEN u.user_type = 1 THEN 'Employee'
        ELSE 'Unknown'
    END AS user_type_name,
    u.user_status,
    CASE 
        WHEN u.user_status = 1 THEN 'Active'
        WHEN u.user_status = 0 THEN 'Inactive'
        WHEN u.user_status = 2 THEN 'Suspended'
        ELSE 'Unknown'
    END AS user_status_name,
    u.last_login,
    u.created_at
FROM tb_user u
LEFT JOIN tb_departments d ON u.user_department = d.dept_code
LEFT JOIN tb_positions p ON u.user_position = p.position_code;

-- View สำหรับดู Login Logs
CREATE VIEW `v_login_logs` AS
SELECT 
    l.log_id,
    l.user_id,
    u.user_firstname,
    u.user_lastname,
    u.user_email,
    l.log_type,
    l.log_action,
    l.log_ip_address,
    l.log_status,
    l.created_at
FROM tb_logs l
LEFT JOIN tb_user u ON l.user_id = u.user_id
WHERE l.log_type IN ('login', 'logout')
ORDER BY l.created_at DESC;

-- View สำหรับดู Active Sessions
CREATE VIEW `v_active_sessions` AS
SELECT 
    s.session_id,
    s.user_id,
    u.user_firstname,
    u.user_lastname,
    u.user_email,
    s.ip_address,
    s.browser_name,
    s.os_name,
    s.login_time,
    s.last_activity,
    TIMESTAMPDIFF(MINUTE, s.last_activity, NOW()) AS minutes_inactive,
    s.status
FROM tb_active_sessions s
LEFT JOIN tb_user u ON s.user_id = u.user_id
WHERE s.status = 'active';

-- สร้าง Stored Procedures

-- Procedure สำหรับบันทึก Log
DELIMITER //
CREATE PROCEDURE sp_log_activity(
    IN p_user_id INT,
    IN p_log_type VARCHAR(50),
    IN p_log_action VARCHAR(100),
    IN p_log_description TEXT,
    IN p_ip_address VARCHAR(45),
    IN p_user_agent TEXT,
    IN p_session_id VARCHAR(255),
    IN p_url VARCHAR(500),
    IN p_method VARCHAR(10),
    IN p_status VARCHAR(20)
)
BEGIN
    INSERT INTO tb_logs (
        user_id, log_type, log_action, log_description,
        log_ip_address, log_user_agent, log_session_id,
        log_url, log_method, log_status
    ) VALUES (
        p_user_id, p_log_type, p_log_action, p_log_description,
        p_ip_address, p_user_agent, p_session_id,
        p_url, p_method, p_status
    );
END //
DELIMITER ;

-- Procedure สำหรับจัดการ Active Session
DELIMITER //
CREATE PROCEDURE sp_manage_session(
    IN p_action VARCHAR(20),
    IN p_session_id VARCHAR(255),
    IN p_user_id INT,
    IN p_ip_address VARCHAR(45),
    IN p_user_agent TEXT
)
BEGIN
    IF p_action = 'CREATE' THEN
        -- ลบ session เก่าของ user เดียวกัน (ถ้าต้องการให้ login ได้แค่ที่เดียว)
        -- DELETE FROM tb_active_sessions WHERE user_id = p_user_id;
        
        INSERT INTO tb_active_sessions (
            session_id, user_id, ip_address, user_agent
        ) VALUES (
            p_session_id, p_user_id, p_ip_address, p_user_agent
        );
        
    ELSEIF p_action = 'UPDATE' THEN
        UPDATE tb_active_sessions 
        SET last_activity = NOW()
        WHERE session_id = p_session_id;
        
    ELSEIF p_action = 'DELETE' THEN
        UPDATE tb_active_sessions 
        SET status = 'logout'
        WHERE session_id = p_session_id;
        
    ELSEIF p_action = 'CLEANUP' THEN
        -- ลบ session ที่ไม่ได้ใช้งานเกิน 24 ชั่วโมง
        UPDATE tb_active_sessions 
        SET status = 'expired'
        WHERE last_activity < DATE_SUB(NOW(), INTERVAL 24 HOUR)
        AND status = 'active';
    END IF;
END //
DELIMITER ;

-- สร้าง Triggers

-- Trigger สำหรับอัปเดต last_login เมื่อมีการ login สำเร็จ
DELIMITER //
CREATE TRIGGER tr_update_last_login
AFTER INSERT ON tb_logs
FOR EACH ROW
BEGIN
    IF NEW.log_type = 'login' AND NEW.log_status = 'success' THEN
        UPDATE tb_user 
        SET last_login = NOW(),
            last_login_ip = NEW.log_ip_address
        WHERE user_id = NEW.user_id;
    END IF;
END //
DELIMITER ;

-- สร้าง Events สำหรับงานที่ทำเป็นประจำ

-- Event สำหรับลบ logs เก่า (เก็บแค่ 6 เดือน)
CREATE EVENT ev_cleanup_old_logs
ON SCHEDULE EVERY 1 DAY
STARTS CURRENT_TIMESTAMP
DO
BEGIN
    DELETE FROM tb_logs 
    WHERE created_at < DATE_SUB(NOW(), INTERVAL 6 MONTH);
END;

-- Event สำหรับล้าง session หมดอายุ
CREATE EVENT ev_cleanup_expired_sessions
ON SCHEDULE EVERY 1 HOUR
STARTS CURRENT_TIMESTAMP
DO
BEGIN
    CALL sp_manage_session('CLEANUP', '', 0, '', '');
END;

-- เปิดใช้งาน Event Scheduler
SET GLOBAL event_scheduler = ON;