<?php
// admin/ajax/log_event.php
header('Content-Type: application/json; charset=utf-8');
session_start();
require_once('../../config/connect.php');
require_once('../../function/fx_logs.php');

$input = json_decode(file_get_contents('php://input'), true) ?: [];

$action      = isset($input['action'])      ? trim($input['action'])      : '';
$entity_type = isset($input['entity_type']) ? trim($input['entity_type']) : null;
$entity_id   = isset($input['entity_id'])   ? (int)$input['entity_id']    : null;
$details     = isset($input['details'])     ? $input['details']           : null;

if ($action === '') {
    echo json_encode(['success'=>false,'message'=>'action required'], JSON_UNESCAPED_UNICODE);
    exit;
}

$ok = add_activity_log($conn, [
    'action'      => $action,
    'entity_type' => $entity_type,
    'entity_id'   => $entity_id,
    'details'     => $details
]);

echo json_encode(['success'=>$ok], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
