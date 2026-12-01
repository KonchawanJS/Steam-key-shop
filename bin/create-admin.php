<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/app/db.php';
$email=strtolower(trim($argv[1]??''));
if (!filter_var($email,FILTER_VALIDATE_EMAIL)) { fwrite(STDERR,"Usage: php bin/create-admin.php email@example.com\nRegister this user first, then run this command.\n"); exit(1); }
$r=query("UPDATE users SET role='admin' WHERE lower(email)=? RETURNING id",[$email])->fetch();
if (!$r) { fwrite(STDERR,"User not found. Register via the website first.\n"); exit(1); }
echo "Administrator role granted.\n";
