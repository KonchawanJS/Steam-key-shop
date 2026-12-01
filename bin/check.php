<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
$failed=false;
$checks=['PHP >= 8.2'=>PHP_VERSION_ID>=80200,'64-bit PHP'=>PHP_INT_SIZE===8];
foreach (['pdo','pdo_pgsql','mbstring','fileinfo','gd','curl'] as $ext) $checks['Extension '.$ext]=extension_loaded($ext);
foreach (['slips','covers','payment'] as $dir) $checks['Writable storage/'.$dir]=is_writable(dirname(__DIR__).'/storage/'.$dir);
foreach ($checks as $label=>$ok) { echo ($ok?'OK   ':'FAIL ').$label.PHP_EOL; if (!$ok) $failed=true; }
if ($failed) exit(1);
require dirname(__DIR__).'/app/db.php';
try { db()->query('SELECT 1'); echo "OK   Neon connection (sslmode=require)\n"; }
catch (Throwable $e) { fwrite(STDERR,"FAIL Database connection: check host, user, password and network access.\n"); exit(1); }
try { db()->query('SELECT id FROM reviews LIMIT 1'); echo "OK   Schema exists\n"; }
catch (Throwable $e) { fwrite(STDERR,"FAIL Run database/schema.sql first.\n"); exit(1); }

require dirname(__DIR__).'/app/stripe.php';
if (config('payment_provider','stripe')==='stripe') {
    echo (stripe_ready()?'OK   ':'FAIL ')."Stripe settings (API credentials NOT tested)\n";
    try { db()->query('SELECT order_id FROM gateway_checkouts LIMIT 1'); echo "OK   Automatic payment schema\n"; }
    catch (Throwable $e) { fwrite(STDERR,"FAIL Apply database/migrations/002_automatic_payments.sql on v1 databases\n"); exit(1); }
    if (!stripe_ready()) exit(1);
}

elseif (config('payment_provider','stripe')==='demo') {
    $demoLocal = config('app_env','production') === 'local';
    echo ($demoLocal?'OK   ':'FAIL ')."Demo payment mode (local only)\n";
    if (!$demoLocal) exit(1);
    try {
        $def = (string)db()->query("SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conname='payments_provider_check' LIMIT 1")->fetchColumn();
        $ok = stripos($def, 'demo') !== false;
        echo ($ok?'OK   ':'FAIL ')."Demo payment schema\n";
        if (!$ok) { fwrite(STDERR,"FAIL Apply database/migrations/003_demo_payments.sql\n"); exit(1); }
    } catch (Throwable $e) {
        fwrite(STDERR,"FAIL Apply database/migrations/003_demo_payments.sql\n"); exit(1);
    }
}
