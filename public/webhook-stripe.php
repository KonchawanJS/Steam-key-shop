<?php
declare(strict_types=1);
// Server-to-server endpoint: intentionally independent of browser sessions/CSRF.
ini_set('display_errors','0');
require dirname(__DIR__).'/app/db.php';
require dirname(__DIR__).'/app/helpers.php';
require dirname(__DIR__).'/app/shop.php';
require dirname(__DIR__).'/app/stripe.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') { http_response_code(405); header('Allow: POST'); echo '{"error":"method"}'; exit; }
try {
    if (!stripe_ready()) throw new GatewayUnavailable('Gateway configuration incomplete');
    $raw=file_get_contents('php://input',false,null,0,262145);
    try {
        $event=stripe_verify_event($raw===false?'':$raw,(string)($_SERVER['HTTP_STRIPE_SIGNATURE']??''),config('stripe_webhook_secret'));
    } catch (DomainException $e) {
        http_response_code(400); echo '{"error":"invalid_event"}'; exit;
    }
    handle_stripe_event($event);
    echo '{"received":true}';
} catch (Throwable $e) {
    // No success ACK before fulfillment commits; provider retries failed work.
    error_log('Stripe webhook failed: '.get_class($e));
    http_response_code(503); header('Retry-After: 30'); echo '{"error":"retry_later"}';
}
