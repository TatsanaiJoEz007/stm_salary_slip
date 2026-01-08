<?php
require_once('../config/connect.php');

$table = 'tb_payroll_minebea';

echo "Checking table: $table\n";

// Check if table exists
$result = $conn->query("SHOW TABLES LIKE '$table'");
if ($result->num_rows == 0) {
    echo "Table '$table' does NOT exist.\n";
    exit;
} else {
    echo "Table '$table' exists.\n";
}

// Get columns
$result = $conn->query("SHOW COLUMNS FROM $table");
$columns = [];
if ($result) {
    echo "Columns:\n";
    while ($row = $result->fetch_assoc()) {
        echo "- " . $row['Field'] . " (" . $row['Type'] . ")\n";
        $columns[] = $row['Field'];
    }
} else {
    echo "Error getting columns: " . $conn->error . "\n";
}

// Check for 'department'
if (!in_array('department', $columns)) {
    echo "\nWARNING: Column 'department' is MISSING!\n";
} else {
    echo "\nColumn 'department' found.\n";
}

// Check for 'pay_period' (for duplicates, though SHOW COLUMNS handles unique names)
echo "\nIndices:\n";
$result = $conn->query("SHOW INDEX FROM $table");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        echo "- " . $row['Key_name'] . ": " . $row['Column_name'] . "\n";
    }
}
