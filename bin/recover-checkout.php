<?php
declare(strict_types=1);
// Recovery when Stripe created a session but the API response was lost.
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/app/db.php';
require dirname(__DIR__).'/app/helpers.php';
require dirname(__DIR__).'/app/shop.php';
require dirname(__DIR__).'/app/stripe.php';
$sid=$argv[1]??'';
if (!preg_match('/^cs_[A-Za-z0-9_]+$/',$sid)) { fwrite(STDERR,"Usage: php bin/recover-checkout.php cs_test_...\nGet the session ID from your Stripe Dashboard.\n"); exit(1); }
try {
    $s=stripe_request('GET','/v1/checkout/sessions/'.$sid);
    if (($s['id']??'')!==$sid) throw new GatewayMismatch('Unexpected session');
    apply_stripe_session($s);
    echo "Verified session reconciled with its original order.\n";
} catch (Throwable $e) { fwrite(STDERR,'Recovery failed: '.get_class($e).PHP_EOL); exit(1); }
