<?php
require_once('../config/connect.php');

$tables = [
    'tb_payroll_minebea' => 'MID Profile',
    'tb_payroll_data' => 'LOTUS Profile',
    'tb_payroll_hitachi' => 'HITACHI Profile'
];

echo "=== ตรวจสอบตารางฐานข้อมูลสำหรับ Import ===\n\n";

foreach ($tables as $table => $profile) {
    echo "【$profile】ตาราง: $table\n";

    // Check if table exists
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    if ($result->num_rows == 0) {
        echo "  ❌ ไม่พบตาราง '$table'\n\n";
        continue;
    } else {
        echo "  ✅ พบตาราง\n";
    }

    // Check unique key
    $result = $conn->query("SHOW INDEX FROM $table WHERE Non_unique = 0 AND Key_name != 'PRIMARY'");
    if ($result && $result->num_rows > 0) {
        $keys = [];
        while ($row = $result->fetch_assoc()) {
            $keys[$row['Key_name']][] = $row['Column_name'];
        }
        foreach ($keys as $keyName => $cols) {
            echo "  ✅ UNIQUE KEY '$keyName': " . implode(', ', $cols) . "\n";
        }
    } else {
        echo "  ⚠️ ไม่พบ UNIQUE KEY (ON DUPLICATE KEY UPDATE จะไม่ทำงาน!)\n";
    }

    // Get column count
    $result = $conn->query("SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table'");
    $colCount = $result ? $result->fetch_assoc()['cnt'] : 0;
    echo "  📊 จำนวนคอลัมน์: $colCount\n";

    // Get row count
    $result = $conn->query("SELECT COUNT(*) as cnt FROM $table");
    $rowCount = $result ? $result->fetch_assoc()['cnt'] : 0;
    echo "  📈 จำนวนแถวข้อมูล: $rowCount\n\n";
}

echo "=== สรุป ===\n";
echo "หากตารางใดไม่พบ หรือไม่มี UNIQUE KEY จะทำให้ Import ไม่สำเร็จ\n";
