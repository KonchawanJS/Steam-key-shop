<?php
/** Run ONLY on a separate empty Neon test branch after applying schema.sql.
 * php tests/integration.php --isolated-test-database
 * Fixtures are removed in finally; don't run concurrently with real traffic.
 */
declare(strict_types=1);
if (PHP_SAPI!=='cli' || ($argv[1]??'')!=='--isolated-test-database') { fwrite(STDERR,"Use --isolated-test-database with a dedicated test database.\n"); exit(1); }
require dirname(__DIR__).'/app/db.php';
require dirname(__DIR__).'/app/helpers.php';
require dirname(__DIR__).'/app/shop.php';
function check(bool $ok,string $message): void { if (!$ok) throw new RuntimeException('FAIL: '.$message); echo 'PASS: '.$message.PHP_EOL; }
function refuses(callable $fn,string $message): void { try { $fn(); } catch (DomainException $e) { check(true,$message); return; } throw new RuntimeException('FAIL: '.$message); }
$tag=bin2hex(random_bytes(6)); $userIds=[]; $gameIds=[];
try {
    foreach (['buyer','other','admin'] as $name) {
        $r=one('INSERT INTO users(username,email,password_hash,role) VALUES (?,?,?,?) RETURNING id',[$name.$tag,$name.$tag.'@example.invalid',password_hash('test-only-password',PASSWORD_DEFAULT),$name==='admin'?'admin':'user']);
        $userIds[]=(int)$r['id'];
    }
    [$buyer,$other,$admin]=$userIds;
    foreach (['A','B'] as $name) { $r=one('INSERT INTO games(title,price) VALUES (?,?) RETURNING id',['Fixture '.$tag.$name,'49.90']); $gameIds[]=(int)$r['id']; }
    [$g,$g2]=$gameIds;
    foreach ([1,2] as $n) query('INSERT INTO game_keys(game_id,key_code) VALUES (?,?)',[$g,'TEST-'.$tag.'-'.$n]);
    query('INSERT INTO game_keys(game_id,key_code) VALUES (?,?)',[$g2,'TEST-'.$tag.'-B']);
    check(cents('49.90')===4990 && decimal(9980)==='99.80','money uses integer cents');
    check(password_verify('test-only-password',one('SELECT password_hash FROM users WHERE id=?',[$buyer])['password_hash']),'password hashing');
    $token=bin2hex(random_bytes(32)); $o=create_order($buyer,[$g=>1],$token);
    check(create_order($buyer,[$g=>1],$token)===$o,'duplicate checkout is idempotent');
    check(available_stock($g)===1,'pending order reserves quantity');
    refuses(fn()=>create_order($other,[$g=>2],bin2hex(random_bytes(32))),'overselling refused');
    refuses(fn()=>save_review($buyer,$g,5,'not yet'),'review before delivery refused');
    check(!one('SELECT id FROM order_items WHERE order_id=?',[$o]),'no key allocated before approval');
    refuses(fn()=>submit_payment($o,$other,'fake.png'),'other user cannot upload payment');
    submit_payment($o,$buyer,'fixture.png');
    $pid=(int)one('SELECT id FROM payments WHERE order_id=?',[$o])['id'];
    refuses(fn()=>cancel_order($o,$buyer),'customer cannot cancel after submitting payment');
    review_payment($pid,$admin,true,'verified test');
    check(one('SELECT status FROM orders WHERE id=?',[$o])['status']==='Completed','approved order completes');
    check((int)one('SELECT count(*) AS n FROM order_items WHERE order_id=?',[$o])['n']===1,'exactly one key delivered');
    refuses(fn()=>review_payment($pid,$admin,true,''),'double approval refused');
    save_review($buyer,$g,5,'Purchased'); save_review($buyer,$g,4,'Updated');
    check((int)one('SELECT count(*) AS n FROM reviews WHERE user_id=? AND game_id=?',[$buyer,$g])['n']===1,'one review per buyer per game');
    refuses(fn()=>save_review($other,$g,5,'No purchase'),'non-buyer review refused');
    $o2=create_order($other,[$g=>1],bin2hex(random_bytes(32)));
    submit_payment($o2,$other,'fixture2.png');
    $p2=(int)one('SELECT id FROM payments WHERE order_id=?',[$o2])['id'];
    review_payment($p2,$admin,false,'test rejection');
    check(available_stock($g)===1,'rejection releases reservation');
    $o3=create_order($other,[$g=>1],bin2hex(random_bytes(32)));
    query("UPDATE orders SET expires_at=now()-interval '1 second' WHERE id=?",[$o3]);
    refuses(fn()=>submit_payment($o3,$other,'late.png'),'expired order cannot submit payment');
    inventory_transaction(static fn()=>null);
    check(one('SELECT status FROM orders WHERE id=?',[$o3])['status']==='Cancelled','expiry cancels order');
    // Force inventory corruption in a fixture to verify all-or-nothing approval.
    $o4=create_order($other,[$g=>1,$g2=>1],bin2hex(random_bytes(32)));
    submit_payment($o4,$other,'fixture4.png');
    query("DELETE FROM game_keys WHERE game_id=? AND status='Available'",[$g2]);
    $p4=(int)one('SELECT id FROM payments WHERE order_id=?',[$o4])['id'];
    refuses(fn()=>review_payment($p4,$admin,true,''),'short-stock multi-game approval rolls back');
    check(!one('SELECT id FROM order_items WHERE order_id=?',[$o4]),'no partial key delivery after rollback');
    check(one('SELECT status FROM payments WHERE id=?',[$p4])['status']==='Pending','failed approval keeps payment pending');
    echo "ALL INTEGRATION CHECKS PASSED\n";
} finally {
    if (db()->inTransaction()) db()->rollBack();
    foreach ($userIds as $u) {
        query('DELETE FROM reviews WHERE user_id=?',[$u]);
        query('DELETE FROM order_items WHERE order_id IN (SELECT id FROM orders WHERE user_id=?)',[$u]);
        query('DELETE FROM payments WHERE order_id IN (SELECT id FROM orders WHERE user_id=?)',[$u]);
        query('DELETE FROM order_lines WHERE order_id IN (SELECT id FROM orders WHERE user_id=?)',[$u]);
        query('DELETE FROM orders WHERE user_id=?',[$u]);
    }
    foreach ($gameIds as $g) { query('DELETE FROM game_keys WHERE game_id=?',[$g]); query('DELETE FROM games WHERE id=?',[$g]); }
    foreach ($userIds as $u) query('DELETE FROM users WHERE id=?',[$u]);
}
