<?php
declare(strict_types=1);

// Demo provider is intentionally limited to local/development use.
function demo_payment_ready(): bool {
    return config('payment_provider','stripe') === 'demo'
        && config('app_env','production') === 'local';
}

function complete_demo_payment(int $orderId, int $userId): void {
    if (!demo_payment_ready()) {
        throw new DomainException('โหมดชำระเงินจำลองเปิดใช้ได้เฉพาะ local เท่านั้น');
    }

    inventory_transaction(function () use ($orderId, $userId): void {
        $o = one('SELECT * FROM orders WHERE id=? AND user_id=? FOR UPDATE', [$orderId, $userId]);
        if (!$o) throw new DomainException('ไม่พบออเดอร์');

        // Idempotent success: refreshing/re-submitting after completion does not spend another key.
        if ($o['status'] === 'Completed') return;
        if ($o['status'] !== 'Pending') throw new DomainException('ออเดอร์นี้ไม่สามารถชำระได้แล้ว');

        $existing = one('SELECT * FROM payments WHERE order_id=? FOR UPDATE', [$orderId]);
        if ($existing) {
            if (($existing['provider'] ?? '') === 'demo' && $existing['status'] === 'Approved') {
                return;
            }
            throw new DomainException('ออเดอร์นี้มีรายการชำระเงินอยู่แล้ว');
        }

        $reference = 'demo-order-' . $orderId;
        query(
            "INSERT INTO payments(order_id,payment_method,slip_image,status,provider,provider_reference,review_note,reviewed_at)
             VALUES (?, 'PromptPay', NULL, 'Approved', 'demo', ?, 'Demo payment - no real money charged', now())",
            [$orderId, $reference]
        );

        // Immediately allocate one or more available keys and mark them Sold.
        fulfill_order_locked($o);
    });
}

function render_demo_payment(array $o, ?array $pay): void {
    $id = (int)$o['id'];
    ?>
    <h2>PromptPay — Demo Mode</h2>
    <div class="notice"><strong>โหมดจำลองเท่านั้น — ไม่มีเงินจริงถูกเรียกเก็บ</strong></div>
    <?php if ($o['display_status'] === 'Completed'): ?>
        <p>จำลองการชำระเงินสำเร็จแล้ว ระบบหักคีย์จากสต็อกและส่งเข้าคลังของคุณเรียบร้อย</p>
        <?=badge('Approved')?>
    <?php elseif ($o['display_status'] === 'Cancelled'): ?>
        <p>ออเดอร์นี้ถูกยกเลิกหรือหมดเวลา กรุณาสร้างออเดอร์ใหม่</p>
    <?php else: ?>
        <p>ยอดจำลอง <strong><?=baht($o['total_price'])?></strong></p>
        <img class="qr demo-qr" src="/assets/demo-qr.svg" alt="QR Code จำลองสำหรับทดสอบ">
        <p class="muted">QR นี้สแกนจ่ายเงินจริงไม่ได้ ใช้สำหรับสาธิต flow การซื้อสินค้าเท่านั้น</p>
        <form method="post" action="/" class="stack">
            <?=csrf()?>
            <input type="hidden" name="action" value="demo_pay">
            <input type="hidden" name="order_id" value="<?=$id?>">
            <button>จำลองชำระสำเร็จและรับคีย์</button>
        </form>
        <p class="muted">เมื่อกดปุ่ม ระบบจะเปลี่ยนออเดอร์เป็น Completed, หัก Game Key จาก Available → Sold และแสดงคีย์ในคลังทันที</p>
        <form class="cancel-form" method="post" action="/">
            <?=csrf()?>
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="order_id" value="<?=$id?>">
            <button class="danger">ยกเลิกออเดอร์</button>
        </form>
    <?php endif;
}

function render_demo_admin(array $p): void {
    ?><article class="panel"><div class="section-head"><h2>ออเดอร์ #<?=$p['order_id']?> · Demo PromptPay</h2><?=badge($p['status'])?></div><p><?=e($p['username'])?> · <strong><?=baht($p['total_price'])?></strong></p><p class="muted">รายการจำลอง — ไม่มีเงินจริงถูกเรียกเก็บ</p><p>เลขอ้างอิง: <code><?=e($p['provider_reference']??'—')?></code></p></article><?php
}
