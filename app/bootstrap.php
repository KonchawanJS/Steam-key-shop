<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('keyvault_session');
session_set_cookie_params(['httponly' => true, 'secure' => config('app_env','production') === 'production', 'samesite' => 'Lax', 'path' => '/']);
session_start();
if (isset($_SESSION['last_activity']) && time() - (int)$_SESSION['last_activity'] > 7200) {
    $_SESSION = [];
    session_regenerate_id(true);
}
$_SESSION['last_activity'] = time();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self'; style-src 'self'; script-src 'self'; form-action 'self' https://checkout.stripe.com; frame-ancestors 'none'; base-uri 'self'");
header('Cache-Control: no-store');
if (config('app_env','production') === 'production') header('Strict-Transport-Security: max-age=31536000');
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/shop.php';
require_once __DIR__ . '/stripe.php';
require_once __DIR__ . '/demo-payment.php';
require_once __DIR__ . '/payment-view.php';
require_once __DIR__ . '/views.php';
set_exception_handler(function (Throwable $e): void {
    $ref = bin2hex(random_bytes(5));
    // Log class and SQLSTATE only: exception text can contain a secret key or DSN.
    error_log('KeyVault error ' . $ref . ' ' . get_class($e) . ' code=' . $e->getCode());
    http_response_code(500);
    echo '<!doctype html><html lang="th"><meta charset="utf-8"><title>เกิดข้อผิดพลาด</title><h1>ไม่สามารถดำเนินการได้</h1><p>โปรดลองใหม่ หรือติดต่อผู้ดูแล รหัสอ้างอิง ' . $ref . '</p></html>';
});
