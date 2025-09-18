<?php
// function/fx_logout.php
session_start();

// เคลียร์และปิดเซสชัน
$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time()-42000, $params["path"], $params["domain"], $params["secure"], $params["httponly"]);
}
session_unset();
session_destroy();

// กลับไปหน้า login พร้อม flag
header("Location: ../view/login.php?logout=1");
exit;
