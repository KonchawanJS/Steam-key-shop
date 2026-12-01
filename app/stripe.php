<?php
declare(strict_types=1);
class GatewayUnavailable extends RuntimeException {}
class GatewayMismatch extends RuntimeException {}
function stripe_live(): bool { return config('stripe_mode','test')==='live'; }
function stripe_ready(): bool {
    $key=config('stripe_secret_key'); $secret=config('stripe_webhook_secret');
    $base=config('app_url'); $parts=parse_url($base);
    $validUrl=is_array($parts) && isset($parts['host']) && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['query']) && !isset($parts['fragment']) && empty($parts['path']);
    if (!$validUrl) return false;
    $https=($parts['scheme']??'')==='https';
    $local=config('app_env','production')==='local' && ($parts['scheme']??'')==='http' && in_array($parts['host'],['localhost','127.0.0.1'],true);
    return ($https || $local) && preg_match(stripe_live()?'/^sk_live_[A-Za-z0-9]+$/':'/^sk_test_[A-Za-z0-9]+$/',$key)===1 && preg_match('/^whsec_[A-Za-z0-9]+$/',$secret)===1;
}
/** Fixed Stripe HTTPS origin. No request-provided URL or credentials. */
function stripe_request(string $method,string $path,array $body=[],?string $idempotency=null): array {
    if (!preg_match('~^/v1/checkout/sessions(?:/cs_[A-Za-z0-9_]+)?$~',$path)) throw new LogicException('Invalid Stripe path');
    if (!stripe_ready() || !extension_loaded('curl')) throw new GatewayUnavailable('Stripe is not configured');
    $headers=['Authorization: Bearer '.config('stripe_secret_key'),'Stripe-Version: 2025-06-30.basil','Content-Type: application/x-www-form-urlencoded'];
    if ($idempotency) $headers[]='Idempotency-Key: '.$idempotency;
    $ch=curl_init('https://api.stripe.com'.$path);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS]);
    if ($method==='POST') curl_setopt($ch,CURLOPT_POSTFIELDS,http_build_query($body,'','&',PHP_QUERY_RFC3986));
    $raw=curl_exec($ch); $http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    // A timeout/5xx can have created a real charge session. Never assume it failed.
    if ($raw===false || $http<200 || $http>=300) throw new GatewayUnavailable('Stripe request could not be confirmed (HTTP '.$http.')');
    try { $result=json_decode($raw,true,64,JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { throw new GatewayUnavailable('Invalid Stripe response'); }
    if (!is_array($result) || isset($result['error'])) throw new GatewayUnavailable('Invalid Stripe response');
    return $result;
}
/** Signature is verified over original request bytes; no login or browser CSRF. */
function stripe_verify_event(string $raw,string $signature,string $secret,?int $clock=null): array {
    if ($secret==='' || strlen($raw)>262144 || strlen($signature)>4096) throw new DomainException('Invalid webhook');
    $timestamps=[]; $signatures=[];
    foreach (explode(',',$signature) as $part) {
        [$k,$v]=array_pad(explode('=',trim($part),2),2,'');
        if ($k==='t') $timestamps[]=$v;
        if ($k==='v1') $signatures[]=$v;
    }
    if (count($timestamps)!==1 || !ctype_digit($timestamps[0]) || abs(($clock??time())-(int)$timestamps[0])>300) throw new DomainException('Invalid webhook timestamp');
    $expected=hash_hmac('sha256',$timestamps[0].'.'.$raw,$secret); $ok=false;
    foreach ($signatures as $s) if (hash_equals($expected,$s)) $ok=true;
    if (!$ok) throw new DomainException('Invalid webhook signature');
    try { $event=json_decode($raw,true,64,JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { throw new DomainException('Invalid webhook JSON'); }
    if (!is_array($event) || !preg_match('/^evt_[A-Za-z0-9_]+$/',(string)($event['id']??'')) || !is_string($event['type']??null)) throw new DomainException('Invalid webhook event');
    return $event;
}
function stripe_checkout_url(string $url): bool {
    $p=parse_url($url);
    return is_array($p) && ($p['scheme']??'')==='https' && ($p['host']??'')==='checkout.stripe.com' && !isset($p['user']) && !isset($p['pass']);
}
/** Commit reservation and immutable request BEFORE making any external request. */
function prepare_gateway_checkout(int $orderId,int $userId): array {
    if (!stripe_ready()) throw new DomainException('ร้านยังไม่ได้ตั้งค่ารับชำระเงินอัตโนมัติ');
    return inventory_transaction(function () use ($orderId,$userId): array {
        $o=one('SELECT * FROM orders WHERE id=? AND user_id=? FOR UPDATE',[$orderId,$userId]);
        if (!$o) throw new DomainException('ไม่พบออเดอร์');
        $g=one('SELECT * FROM gateway_checkouts WHERE order_id=?',[$orderId]);
        if ($g) return $g;
        if ($o['status']!=='Pending') throw new DomainException('ออเดอร์หมดอายุหรือดำเนินการแล้ว');
        if (one('SELECT id FROM payments WHERE order_id=?',[$orderId])) throw new DomainException('ออเดอร์นี้ใช้ช่องทางชำระเงินอื่นแล้ว');
        $attempt=bin2hex(random_bytes(32)); $base=config('app_url');
        $payload=[
            'mode'=>'payment','payment_method_types'=>['promptpay'],
            'client_reference_id'=>(string)$orderId,
            'metadata'=>['kv_order_id'=>(string)$orderId,'kv_attempt'=>$attempt],
            'line_items'=>[['price_data'=>['currency'=>'thb','unit_amount'=>cents($o['total_price']),'product_data'=>['name'=>'KEYVAULT Order #'.$orderId]],'quantity'=>1]],
            'customer_email'=>one('SELECT email FROM users WHERE id=?',[$userId])['email'],
            'success_url'=>$base.'/?page=order&id='.$orderId,
            'cancel_url'=>$base.'/?page=order&id='.$orderId,
            'expires_at'=>time()+2100,
        ];
        $p=one("INSERT INTO payments(order_id,provider,slip_image) VALUES (?,'stripe',NULL) RETURNING id",[$orderId]);
        query('INSERT INTO gateway_checkouts(order_id,payment_id,idempotency_key,request_payload,livemode) VALUES (?,?,?,?,?)',[$orderId,$p['id'],$attempt,json_encode($payload,JSON_THROW_ON_ERROR),stripe_live()?'true':'false']);
        // Only a VERIFIED gateway terminal state can release this reservation.
        query('UPDATE orders SET expires_at=NULL WHERE id=?',[$orderId]);
        return one('SELECT * FROM gateway_checkouts WHERE order_id=?',[$orderId]);
    });
}
function reconcile_gateway(int $orderId,?string $eventId=null,?string $eventType=null): array {
    $g=one('SELECT * FROM gateway_checkouts WHERE order_id=?',[$orderId]);
    if (!$g) throw new DomainException('ไม่พบรายการชำระเงิน');
    try {
        if ($g['stripe_session_id']) {
            $s=stripe_request('GET','/v1/checkout/sessions/'.$g['stripe_session_id']);
        } else {
            // Stripe may prune idempotency keys after 24h. Never recreate after 23h.
            if (time()-strtotime($g['created_at'])>=23*3600) throw new GatewayUnavailable('Unknown checkout requires operator reconciliation; do not create another session');
            $payload=is_array($g['request_payload'])?$g['request_payload']:json_decode($g['request_payload'],true,64,JSON_THROW_ON_ERROR);
            $s=stripe_request('POST','/v1/checkout/sessions',$payload,$g['idempotency_key']);
        }
        apply_stripe_session($s,$eventId,$eventType);
    } catch (Throwable $e) {
        query('UPDATE gateway_checkouts SET last_checked_at=now(),last_error=? WHERE order_id=?',[get_class($e).': verification pending',$orderId]);
        throw $e;
    }
    return one('SELECT * FROM gateway_checkouts WHERE order_id=?',[$orderId]);
}
/** Accept ONLY a session retrieved through the authenticated server API. */
function apply_stripe_session(array $s,?string $eventId=null,?string $eventType=null): void {
    $orderId=filter_var($s['metadata']['kv_order_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$orderId) throw new GatewayMismatch('Missing order mapping');
    inventory_transaction(function () use ($s,$orderId,$eventId,$eventType): void {
        $g=one('SELECT * FROM gateway_checkouts WHERE order_id=? FOR UPDATE',[$orderId]);
        $o=one('SELECT * FROM orders WHERE id=? FOR UPDATE',[$orderId]);
        if (!$g || !$o) throw new GatewayMismatch('Unknown order');
        $sid=(string)($s['id']??'');
        $live=($g['livemode']===true || $g['livemode']==='t' || $g['livemode']==='1' || $g['livemode']===1);
        if (($s['object']??'')!=='checkout.session' || !preg_match('/^cs_[A-Za-z0-9_]+$/',$sid) ||
            ($s['mode']??'')!=='payment' || ($s['currency']??'')!=='thb' || !is_int($s['amount_total']??null) ||
            $s['amount_total']!==cents($o['total_price']) || ($s['client_reference_id']??'')!==(string)$orderId ||
            ($s['livemode']??null)!==$live || $live!==stripe_live() ||
            !hash_equals($g['idempotency_key'],(string)($s['metadata']['kv_attempt']??'')) ||
            ($g['stripe_session_id']!==null && $g['stripe_session_id']!==$sid) ||
            !in_array('promptpay',$s['payment_method_types']??[],true)) throw new GatewayMismatch('Payment identity, mode or amount mismatch');
        if ($eventId && one('SELECT event_id FROM gateway_events WHERE event_id=?',[$eventId])) return;
        $url=is_string($s['url']??null) && stripe_checkout_url($s['url'])?$s['url']:null;
        query('UPDATE gateway_checkouts SET stripe_session_id=?,checkout_url=COALESCE(?,checkout_url),last_checked_at=now(),last_error=NULL WHERE order_id=?',[$sid,$url,$orderId]);
        query('UPDATE payments SET provider_reference=? WHERE id=? AND provider=?',[$sid,$g['payment_id'],'stripe']);
        $paid=($s['payment_status']??'')==='paid' && ($s['status']??'')==='complete';
        if ($g['status']==='Paid' || $o['status']==='Completed') {
            // A later/stale event can never undo fulfillment.
        } elseif ($paid) {
            if ($o['status']!=='Pending') throw new GatewayMismatch('Paid order is not reserved; operator review required');
            fulfill_order_locked($o);
            query("UPDATE payments SET status='Approved',reviewed_at=now(),reviewed_by=NULL,review_note='ยืนยันการชำระเงินอัตโนมัติผ่าน Stripe' WHERE id=?",[$g['payment_id']]);
            query("UPDATE gateway_checkouts SET status='Paid' WHERE order_id=?",[$orderId]);
        } elseif (($s['status']??'')==='expired' && ($s['payment_status']??'')==='unpaid') {
            query("UPDATE orders SET status='Cancelled' WHERE id=? AND status='Pending'",[$orderId]);
            query("UPDATE payments SET status='Rejected',reviewed_at=now(),review_note='หมดเวลาชำระเงิน' WHERE id=? AND status='Pending'",[$g['payment_id']]);
            query("UPDATE gateway_checkouts SET status='Expired' WHERE order_id=?",[$orderId]);
        } else {
            // Completed+unpaid is not proof of payment or permanent failure.
            query('UPDATE gateway_checkouts SET status=? WHERE order_id=?',[(($s['status']??'')==='open'?'Open':'Processing'),$orderId]);
        }
        if ($eventId) query('INSERT INTO gateway_events(event_id,event_type,stripe_session_id) VALUES (?,?,?) ON CONFLICT(event_id) DO NOTHING',[$eventId,$eventType??'unknown',$sid]);
    });
}
function handle_stripe_event(array $event): void {
    if (!in_array($event['type']??'', ['checkout.session.completed','checkout.session.async_payment_succeeded','checkout.session.async_payment_failed','checkout.session.expired'],true)) return;
    if (($event['livemode']??null)!==stripe_live()) throw new DomainException('Wrong event mode');
    if (one('SELECT event_id FROM gateway_events WHERE event_id=?',[$event['id']])) return;
    $sid=(string)($event['data']['object']['id']??'');
    if (!preg_match('/^cs_[A-Za-z0-9_]+$/',$sid)) throw new DomainException('Invalid session');
    // Never trust payment_status, amount or metadata from request JSON alone.
    $s=stripe_request('GET','/v1/checkout/sessions/'.$sid);
    if (($s['id']??'')!==$sid) throw new GatewayMismatch('Wrong session response');
    // Other apps may share the merchant account. Ignore their sessions.
    if (!isset($s['metadata']['kv_order_id'],$s['metadata']['kv_attempt'])) return;
    apply_stripe_session($s,$event['id'],$event['type']);
}
