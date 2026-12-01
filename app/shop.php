<?php
declare(strict_types=1);
// All stock-changing workflows acquire this lock FIRST. Works with pooled Neon
// connections because the lock lives only within the transaction.
function inventory_transaction(callable $work): mixed {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->exec("SET LOCAL lock_timeout = '10s'");
        $pdo->query('SELECT pg_advisory_xact_lock(78421361)')->fetchColumn();
        $pdo->exec("UPDATE orders SET status='Cancelled' WHERE status='Pending' AND expires_at IS NOT NULL AND expires_at <= now()");
        $result = $work();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
function available_stock(int $gameId): int {
    $r = one("SELECT (SELECT count(*) FROM game_keys WHERE game_id=? AND status='Available') - COALESCE((SELECT sum(l.quantity) FROM order_lines l JOIN orders o ON o.id=l.order_id WHERE l.game_id=? AND o.status='Pending' AND (o.expires_at IS NULL OR o.expires_at > now())),0) AS stock", [$gameId,$gameId]);
    return max(0,(int)$r['stock']);
}
function cart_lines(): array {
    $lines = [];
    foreach (($_SESSION['cart'] ?? []) as $id => $qty) {
        $game = one('SELECT * FROM games WHERE id=? AND is_active=TRUE', [$id]);
        if ($game) { $game['quantity'] = (int)$qty; $lines[] = $game; }
    }
    return $lines;
}
function create_order(int $userId, array $cart, string $token): int {
    if (!preg_match('/^[a-f0-9]{64}$/',$token)) throw new DomainException('คำขอสั่งซื้อไม่ถูกต้อง');
    return inventory_transaction(function () use ($userId, $cart, $token): int {
        $existing = one('SELECT id,user_id FROM orders WHERE checkout_token=?',[$token]);
        if ($existing) {
            if ((int)$existing['user_id'] !== $userId) throw new DomainException('คำขอสั่งซื้อไม่ถูกต้อง');
            return (int)$existing['id'];
        }
        if (!$cart || count($cart)>30) throw new DomainException('ตะกร้าต้องมีสินค้า 1–30 รายการ');
        $pending = one("SELECT count(*) AS n FROM orders WHERE user_id=? AND status='Pending'",[$userId]);
        if ((int)$pending['n'] >= 5) throw new DomainException('มีออเดอร์รอดำเนินการครบ 5 รายการแล้ว');
        $lines=[]; $total=0;
        foreach ($cart as $id=>$qty) {
            $id = id_param($id); $qty = id_param($qty);
            if ($qty>10) throw new DomainException('จำกัด 10 คีย์ต่อเกม');
            $g=one('SELECT * FROM games WHERE id=? AND is_active=TRUE FOR UPDATE',[$id]);
            if (!$g || available_stock($id)<$qty) throw new DomainException('สินค้าไม่เพียงพอ กรุณาตรวจสอบตะกร้าอีกครั้ง');
            $total += cents($g['price'])*$qty;
            $lines[]=[$g,$qty];
        }
        $order=one('INSERT INTO orders(user_id,total_price,checkout_token) VALUES (?,?,?) RETURNING id',[$userId,decimal($total),$token]);
        foreach ($lines as [$g,$qty]) query('INSERT INTO order_lines(order_id,game_id,title,quantity,price) VALUES (?,?,?,?,?)',[$order['id'],$g['id'],$g['title'],$qty,$g['price']]);
        return (int)$order['id'];
    });
}
function submit_payment(int $orderId,int $userId,string $slip): void {
    inventory_transaction(function () use ($orderId,$userId,$slip): void {
        $o=one('SELECT * FROM orders WHERE id=? AND user_id=? FOR UPDATE',[$orderId,$userId]);
        if (!$o || $o['status']!=='Pending') throw new DomainException('ออเดอร์หมดอายุหรือไม่สามารถแจ้งชำระได้');
        if (one('SELECT id FROM payments WHERE order_id=?',[$orderId])) throw new DomainException('ส่งสลิปแล้ว กรุณารอแอดมินตรวจสอบ');
        query('INSERT INTO payments(order_id,slip_image) VALUES (?,?)',[$orderId,$slip]);
        // Keep reservation while staff verify an uploaded slip.
        query('UPDATE orders SET expires_at=NULL WHERE id=?',[$orderId]);
    });
}
function review_payment(int $paymentId,int $adminId,bool $approve,string $note): void {
    inventory_transaction(function () use ($paymentId,$adminId,$approve,$note): void {
        $p=one('SELECT * FROM payments WHERE id=? FOR UPDATE',[$paymentId]);
        if (!$p) throw new DomainException('ไม่พบการชำระเงิน');
        if (($p['provider']??'manual')!=='manual') throw new DomainException('การชำระผ่าน Stripe ต้องยืนยันจากผู้ให้บริการเท่านั้น');
        if ($p['status']!=='Pending') throw new DomainException('รายการนี้ตรวจสอบแล้ว ไม่ได้ดำเนินการซ้ำ');
        $o=one('SELECT * FROM orders WHERE id=? FOR UPDATE',[$p['order_id']]);
        if ($o['status']!=='Pending') throw new DomainException('ออเดอร์ไม่อยู่ในสถานะรอตรวจสอบ');
        if (!$approve && $note==='') throw new DomainException('กรุณาระบุเหตุผลที่ไม่อนุมัติ');
        if (mb_strlen($note)>500) throw new DomainException('หมายเหตุต้องไม่เกิน 500 ตัวอักษร');
        if ($approve) {
            fulfill_order_locked($o);
        } else {
            query("UPDATE orders SET status='Cancelled',expires_at=NULL WHERE id=?",[$o['id']]);
        }
        query('UPDATE payments SET status=?,reviewed_by=?,reviewed_at=now(),review_note=? WHERE id=?',[$approve?'Approved':'Rejected',$adminId,$note,$paymentId]);
    });
}
function cancel_order(int $orderId,int $userId): void {
    inventory_transaction(function () use ($orderId,$userId): void {
        $o=one('SELECT * FROM orders WHERE id=? AND user_id=? FOR UPDATE',[$orderId,$userId]);
        if (!$o || $o['status']!=='Pending') throw new DomainException('ไม่สามารถยกเลิกออเดอร์นี้ได้');
        if (one('SELECT id FROM payments WHERE order_id=?',[$orderId])) throw new DomainException('ส่งสลิปแล้ว กรุณาติดต่อแอดมิน');
        query("UPDATE orders SET status='Cancelled' WHERE id=?",[$orderId]);
    });
}
function can_review(int $userId,int $gameId): bool {
    return one("SELECT 1 FROM orders o JOIN order_items i ON i.order_id=o.id JOIN game_keys k ON k.id=i.game_key_id WHERE o.user_id=? AND k.game_id=? AND o.status='Completed' LIMIT 1",[$userId,$gameId]) !== null;
}
function save_review(int $userId,int $gameId,int $rating,string $comment): void {
    if (!can_review($userId,$gameId)) throw new DomainException('เฉพาะผู้ซื้อที่ได้รับคีย์แล้วเท่านั้นที่รีวิวได้');
    if ($rating<1 || $rating>5 || mb_strlen($comment)<1 || mb_strlen($comment)>2000) throw new DomainException('กรุณาเลือก 1–5 ดาว และเขียนรีวิวไม่เกิน 2,000 ตัวอักษร');
    query('INSERT INTO reviews(user_id,game_id,rating,comment) VALUES (?,?,?,?) ON CONFLICT(user_id,game_id) DO UPDATE SET rating=EXCLUDED.rating, comment=EXCLUDED.comment',[$userId,$gameId,$rating,$comment]);
}

// Caller must already hold the inventory transaction lock.
function fulfill_order_locked(array $o): void {
    if (!db()->inTransaction()) throw new LogicException('Fulfillment requires a transaction');
    $lines=query('SELECT * FROM order_lines WHERE order_id=? ORDER BY game_id',[$o['id']])->fetchAll();
    foreach ($lines as $l) {
        $qty=(int)$l['quantity'];
        $keys=query("SELECT id FROM game_keys WHERE game_id=? AND status='Available' ORDER BY random() LIMIT $qty FOR UPDATE",[$l['game_id']])->fetchAll();
        if (count($keys)!==$qty) throw new DomainException('คีย์ไม่เพียงพอ กรุณาเติมสต็อกก่อนอนุมัติ');
        foreach ($keys as $k) {
            query('INSERT INTO order_items(order_id,game_key_id,price) VALUES (?,?,?)',[$o['id'],$k['id'],$l['price']]);
            query("UPDATE game_keys SET status='Sold' WHERE id=?",[$k['id']]);
        }
    }
    query("UPDATE orders SET status='Completed',completed_at=now(),expires_at=NULL WHERE id=?",[$o['id']]);
}
