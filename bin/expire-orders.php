<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/app/db.php';
require dirname(__DIR__).'/app/helpers.php';
require dirname(__DIR__).'/app/shop.php';
inventory_transaction(static fn()=>null);
query("DELETE FROM login_attempts WHERE window_start<now()-interval '1 day'");
echo "Expired orders released; old login buckets cleaned.\n";
