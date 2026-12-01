<?php
declare(strict_types=1);
$kind=$_GET['kind']??''; $file=null;
if ($kind==='cover') {
    $g=one('SELECT cover_image FROM games WHERE id=?',[id_param($_GET['id']??null)]);
    if ($g && $g['cover_image']) $file=dirname(__DIR__).'/storage/covers/'.basename($g['cover_image']);
} elseif ($kind==='slip') {
    $u=require_user();
    $p=one('SELECT p.slip_image,o.user_id FROM payments p JOIN orders o ON o.id=p.order_id WHERE p.id=?',[id_param($_GET['id']??null)]);
    if (!$p || ($u['role']!=='admin' && (int)$p['user_id']!==(int)$u['id'])) { http_response_code(404); exit; }
    $file=dirname(__DIR__).'/storage/slips/'.basename($p['slip_image']);
} elseif ($kind==='qr' && manual_payment_ready()) {
    $file=dirname(__DIR__).'/storage/payment/'.basename(config('payment_qr'));
}
if (!$file || !is_file($file)) { http_response_code(404); exit; }
$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file);
if (!in_array($mime,['image/png','image/jpeg','image/webp'],true)) { http_response_code(404); exit; }
header('Content-Type: '.$mime);
header('Content-Disposition: inline');
header('Content-Length: '.filesize($file));
readfile($file); exit;
