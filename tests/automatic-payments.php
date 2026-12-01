<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || ($argv[1]??'')!=='--isolated-test-database') { fwrite(STDERR,"Dedicated test DB only: --isolated-test-database\n"); exit(1); }
require dirname(__DIR__).'/app/db.php';
require dirname(__DIR__).'/app/helpers.php';
require dirname(__DIR__).'/app/shop.php';
require dirname(__DIR__).'/app/stripe.php';
// These tests simulate authenticated Stripe responses. No money or API requests.
putenv('STRIPE_MODE=test'); putenv('STRIPE_SECRET_KEY=sk_test_fixture'); putenv('STRIPE_WEBHOOK_SECRET=whsec_fixture'); putenv('APP_URL=http://localhost:8000'); putenv('APP_ENV=local');
function expect(bool $ok,string $label):void {if (!$ok) throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
function rejects(callable $f,string $label):void {try{$f();}catch(DomainException|GatewayMismatch $e){expect(true,$label);return;}throw new RuntimeException('FAIL '.$label);}
function session_fixture(array $g,array $o):array {
    return ['id'=>'cs_test_fixture_'.$o['id'],'object'=>'checkout.session','mode'=>'payment','currency'=>'thb','amount_total'=>cents($o['total_price']),'payment_status'=>'unpaid','status'=>'open','livemode'=>false,'client_reference_id'=>(string)$o['id'],'metadata'=>['kv_order_id'=>(string)$o['id'],'kv_attempt'=>$g['idempotency_key']],'payment_method_types'=>['promptpay'],'url'=>'https://checkout.stripe.com/c/pay/cs_test_fixture_'.$o['id']];
}
$u=null;$other=null;$game=null;$tag=bin2hex(random_bytes(5));$eventIds=[];
try {
    $u=(int)one('INSERT INTO users(username,email,password_hash) VALUES (?,?,?) RETURNING id',['auto'.$tag,'auto'.$tag.'@example.invalid','fixture'])['id'];
    $other=(int)one('INSERT INTO users(username,email,password_hash) VALUES (?,?,?) RETURNING id',['other'.$tag,'other'.$tag.'@example.invalid','fixture'])['id'];
    $game=(int)one('INSERT INTO games(title,price) VALUES (?,?) RETURNING id',['Auto '.$tag,'49.90'])['id'];
    foreach(range(1,6) as $i)query('INSERT INTO game_keys(game_id,key_code) VALUES (?,?)',[$game,'AUTO-'.$tag.'-'.$i]);
    $id=create_order($u,[$game=>2],bin2hex(random_bytes(32)));
    rejects(fn()=>prepare_gateway_checkout($id,$other),'another user cannot start checkout');
    $g=prepare_gateway_checkout($id,$u);
    $again=prepare_gateway_checkout($id,$u);
    expect($g['idempotency_key']===$again['idempotency_key'],'same immutable attempt after duplicate start');
    $o=one('SELECT * FROM orders WHERE id=?',[$id]);
    expect($o['expires_at']===null,'gateway reservation cannot expire on local clock');
    rejects(fn()=>submit_payment($id,$u,'fake.png'),'cannot combine manual slip with gateway payment');
    rejects(fn()=>review_payment((int)$g['payment_id'],$u,true,''),'manual approval cannot bypass Stripe');
    $s=session_fixture($g,$o);
    foreach (['amount_total'=>1,'currency'=>'usd','livemode'=>true,'client_reference_id'=>'999999'] as $field=>$value) {
        $bad=$s;$bad[$field]=$value;rejects(fn()=>apply_stripe_session($bad),'reject mismatched '.$field);
    }
    $bad=$s;$bad['metadata']['kv_attempt']='bad';rejects(fn()=>apply_stripe_session($bad),'reject mismatched attempt');
    apply_stripe_session($s);
    expect(!one('SELECT id FROM order_items WHERE order_id=?',[$id]),'unpaid session never delivers');
    $bad=$s;$bad['id']='cs_test_different';rejects(fn()=>apply_stripe_session($bad),'one order cannot switch sessions');
    $s['status']='complete';
    apply_stripe_session($s);
    expect(one('SELECT status FROM orders WHERE id=?',[$id])['status']==='Pending','completed but unpaid is not fulfillment');
    $s['payment_status']='paid';$event='evt_fixture_'.$tag;$eventIds[]=$event;
    apply_stripe_session($s,$event,'checkout.session.completed');
    expect(one('SELECT status FROM orders WHERE id=?',[$id])['status']==='Completed','verified paid session auto-completes order');
    expect((int)one('SELECT count(*) AS n FROM order_items WHERE order_id=?',[$id])['n']===2,'correct number of keys delivered');
    apply_stripe_session($s,$event,'checkout.session.completed');
    $event2=$event.'_two';$eventIds[]=$event2;apply_stripe_session($s,$event2,'checkout.session.async_payment_succeeded');
    expect((int)one('SELECT count(*) AS n FROM order_items WHERE order_id=?',[$id])['n']===2,'duplicate and second success events do not duplicate keys');
    $stale=$s;$stale['status']='expired';$stale['payment_status']='unpaid';apply_stripe_session($stale);
    expect(one('SELECT status FROM gateway_checkouts WHERE order_id=?',[$id])['status']==='Paid','stale event cannot undo fulfilled order');
    $id2=create_order($u,[$game=>1],bin2hex(random_bytes(32)));$g2=prepare_gateway_checkout($id2,$u);$o2=one('SELECT * FROM orders WHERE id=?',[$id2]);
    $s2=session_fixture($g2,$o2);$s2['status']='expired';apply_stripe_session($s2);
    expect(one('SELECT status FROM orders WHERE id=?',[$id2])['status']==='Cancelled','verified expiry cancels order and releases stock');
    expect(available_stock($game)===4,'stock after expiry is correct');
    $id3=create_order($u,[$game=>4],bin2hex(random_bytes(32)));$g3=prepare_gateway_checkout($id3,$u);$o3=one('SELECT * FROM orders WHERE id=?',[$id3]);
    $s3=session_fixture($g3,$o3);$s3['status']='complete';$s3['payment_status']='paid';$ev3='evt_retry_'.$tag;$eventIds[]=$ev3;
    query("DELETE FROM game_keys WHERE id=(SELECT id FROM game_keys WHERE game_id=? AND status='Available' LIMIT 1)",[$game]);
    rejects(fn()=>apply_stripe_session($s3,$ev3,'checkout.session.completed'),'stock shortage rolls back automatic fulfillment');
    expect(!one('SELECT event_id FROM gateway_events WHERE event_id=?',[$ev3]),'failed event not marked processed');
    expect(!one('SELECT id FROM order_items WHERE order_id=?',[$id3]),'no partial automatic delivery');
    query('INSERT INTO game_keys(game_id,key_code) VALUES (?,?)',[$game,'AUTO-'.$tag.'-REPAIR']);
    apply_stripe_session($s3,$ev3,'checkout.session.completed');
    expect(one('SELECT status FROM orders WHERE id=?',[$id3])['status']==='Completed','retry after restoring stock delivers successfully');
    $raw=json_encode(['id'=>'evt_signature','type'=>'checkout.session.completed','livemode'=>false,'data'=>['object'=>['id'=>'cs_test_signature']]]);
    $clock=1700000000;$signature='t='.$clock.',v1='.hash_hmac('sha256',$clock.'.'.$raw,'whsec_fixture');
    expect(stripe_verify_event($raw,$signature,'whsec_fixture',$clock)['id']==='evt_signature','valid HMAC accepted');
    rejects(fn()=>stripe_verify_event($raw.' ',$signature,'whsec_fixture',$clock),'modified payload rejected');
    rejects(fn()=>stripe_verify_event($raw,$signature,'whsec_wrong',$clock),'wrong signing secret rejected');
    rejects(fn()=>stripe_verify_event($raw,$signature,'whsec_fixture',$clock+301),'old signed event rejected');
    rejects(fn()=>stripe_verify_event($raw,'t='.$clock.',v0=anything','whsec_fixture',$clock),'v0 downgrade rejected');
    expect(stripe_checkout_url('https://checkout.stripe.com/c/pay/test'),'Stripe checkout URL accepted');
    expect(!stripe_checkout_url('https://checkout.stripe.com.evil.invalid/pay'),'external redirect URL rejected');
    echo "ALL AUTOMATIC PAYMENT CHECKS PASSED\n";
} finally {
    if(db()->inTransaction())db()->rollBack();
    foreach($eventIds as $ev)query('DELETE FROM gateway_events WHERE event_id=?',[$ev]);
    if($u){
        query('DELETE FROM gateway_checkouts WHERE order_id IN(SELECT id FROM orders WHERE user_id=?)',[$u]);
        query('DELETE FROM order_items WHERE order_id IN(SELECT id FROM orders WHERE user_id=?)',[$u]);
        query('DELETE FROM payments WHERE order_id IN(SELECT id FROM orders WHERE user_id=?)',[$u]);
        query('DELETE FROM order_lines WHERE order_id IN(SELECT id FROM orders WHERE user_id=?)',[$u]);
        query('DELETE FROM orders WHERE user_id=?',[$u]);
    }
    if($game){query('DELETE FROM game_keys WHERE game_id=?',[$game]);query('DELETE FROM games WHERE id=?',[$game]);}
    foreach([$u,$other] as $uid)if($uid)query('DELETE FROM users WHERE id=?',[$uid]);
}
