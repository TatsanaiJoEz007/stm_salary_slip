<?php
// admin/ajax/report_problem.php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

session_start();
require_once __DIR__ . '/../../config/connect.php';

function json_ok($data = []) {
  echo json_encode(['success' => true] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}
function json_fail($msg, $code = 400) {
  http_response_code($code);
  echo json_encode(['success' => false, 'message' => $msg], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  json_fail('Method not allowed', 405);
}

$title = trim($_POST['title'] ?? '');
$description = trim($_POST['description'] ?? '');
$employee_code = trim($_POST['employee_code'] ?? '');
$contact = trim($_POST['contact'] ?? '');
$src = trim($_POST['src'] ?? '');
$page_url = trim($_POST['page_url'] ?? '');
$user_agent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 490);
$ip = $_SERVER['REMOTE_ADDR'] ?? '';

if ($title === '' || $description === '') {
  json_fail('กรุณากรอกหัวข้อปัญหาและคำอธิบายให้ครบ');
}

$sql = "INSERT INTO tb_problems
        (title, description, employee_code, contact, src, page_url, user_agent, ip_address)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
$stmt = $conn->prepare($sql);
if (!$stmt) json_fail('Prepare failed: ' . $conn->error, 500);

$stmt->bind_param('ssssssss', $title, $description, $employee_code, $contact, $src, $page_url, $user_agent, $ip);
$ok = $stmt->execute();
if (!$ok) json_fail('Execute failed: ' . $stmt->error, 500);

json_ok(['problem_id' => $stmt->insert_id]);
