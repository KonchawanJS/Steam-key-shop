<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/app/db.php';
require dirname(__DIR__).'/app/helpers.php';
require dirname(__DIR__).'/app/shop.php';
require dirname(__DIR__).'/app/stripe.php';
if (!stripe_ready()) { fwrite(STDERR,"Configure Stripe first.\n"); exit(1); }
// Stable batch rotates via last_checked_at. Never log secrets/session URLs.
$rows=query("SELECT order_id FROM gateway_checkouts WHERE status NOT IN ('Paid','Expired','Failed') ORDER BY last_checked_at ASC NULLS FIRST,created_at LIMIT 50")->fetchAll();
$errors=0;
foreach ($rows as $r) {
    try { $g=reconcile_gateway((int)$r['order_id']); echo 'Order #'.$r['order_id'].' '.$g['status'].PHP_EOL; }
    catch (Throwable $e) { ++$errors; fwrite(STDERR,'Order #'.$r['order_id'].' requires retry/review: '.get_class($e).PHP_EOL); }
}
exit($errors?1:0);
