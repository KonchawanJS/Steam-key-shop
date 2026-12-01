<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
header('Content-Type: application/json');
if (($_SERVER['REQUEST_METHOD']??'')!=='GET') { http_response_code(405); exit; }
$u=current_user();
if (!$u) { http_response_code(401); echo '{"error":"login_required"}'; exit; }
$id=filter_var($_GET['order_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if (!$id) { http_response_code(400); echo '{"error":"invalid_order"}'; exit; }
$o=one('SELECT status FROM orders WHERE id=? AND user_id=?',[$id,$u['id']]);
if (!$o) { http_response_code(404); echo '{"error":"not_found"}'; exit; }
// Poll local state only. This GET can never approve or disclose a key.
echo json_encode(['status'=>$o['status']]);
