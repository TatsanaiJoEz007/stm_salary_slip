-- ============================================================
-- logs.sql — ตารางเก็บประวัติกิจกรรมของผู้ใช้ในระบบ
-- ใช้กับฐานข้อมูล stm_salary_slip
-- ============================================================

-- ตารางหลัก: tb_activity_logs
-- เก็บทุกเหตุการณ์สำคัญ เช่น ล็อกอิน/ล็อกเอาต์, เปิดดูสลิป,
-- อัปโหลด/ลบไฟล์, นำเข้า/สำรองข้อมูล, แก้ไขโปรไฟล์ ฯลฯ
CREATE TABLE IF NOT EXISTS tb_activity_logs (
  activity_id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id           INT UNSIGNED NULL,            -- ผู้ใช้ที่ก่อให้เกิดกิจกรรม (อาจเป็น NULL เช่น ระบบรันเอง)
  session_id        VARCHAR(128) NULL,            -- อ้างอิง session id (ถ้ามี)
  action            VARCHAR(64)  NOT NULL,        -- ชื่อเหตุการณ์สั้น ๆ เช่น 'login', 'view_slip', 'import_excel', 'backup_delete'
  entity_type       VARCHAR(64)  NULL,            -- ชนิดของสิ่งที่เกี่ยวข้อง เช่น 'payroll', 'backup', 'user', 'file'
  entity_id         BIGINT       NULL,            -- ไอดีของสิ่งที่เกี่ยวข้อง (ถ้ามี)
  details_json      JSON         NULL,            -- รายละเอียดเชิงโครงสร้าง (เก็บ JSON: ฟิลด์เพิ่มเติม/พารามิเตอร์)
  ip_address        VARCHAR(45)  NULL,            -- รองรับทั้ง IPv4/IPv6
  user_agent        VARCHAR(255) NULL,            -- UA ของเบราว์เซอร์/ไคลเอนต์
  referrer          VARCHAR(255) NULL,            -- หน้าต้นทาง (ถ้ามี)
  created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (activity_id),
  KEY idx_created_at (created_at),
  KEY idx_user_id (user_id),
  KEY idx_action (action),
  KEY idx_entity (entity_type, entity_id),
  CONSTRAINT fk_logs_user
    FOREIGN KEY (user_id) REFERENCES tb_user(user_id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ตัวอย่างชนิด action ที่ควรใช้
-- 'login', 'logout', 'view_slip', 'download_slip',
-- 'import_excel', 'backup_create', 'backup_delete', 'backup_download',
-- 'profile_update', 'password_change', 'user_add', 'user_delete', 'user_toggle',
-- 'payroll_upload', 'payroll_delete', 'payroll_update'
