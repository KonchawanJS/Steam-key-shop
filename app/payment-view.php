<?php
declare(strict_types=1);
function render_gateway_payment(array $o,?array $pay): void {
    $id=(int)$o['id']; $g=one('SELECT * FROM gateway_checkouts WHERE order_id=?',[$id]);
    ?><h2>PromptPay อัตโนมัติ</h2><?php if (!stripe_live()): ?><div class="notice">โหมดทดสอบ — ไม่รับเงินจริง</div><?php endif; ?>
    <?php if ($o['display_status']==='Completed'): ?><p>ยืนยันการชำระเงินแล้ว คีย์เกมพร้อมใช้งานในออเดอร์นี้</p><?=badge('Approved')?>
    <?php elseif ($o['display_status']==='Cancelled'): ?><p>หมดเวลาหรือออเดอร์ถูกยกเลิก กรุณาสร้างออเดอร์ใหม่ หากโอนเงินไปแล้วให้ติดต่อร้านก่อนจ่ายซ้ำ</p>
    <?php else: ?><p>ยอดชำระ <strong><?=baht($o['total_price'])?></strong></p><p>สแกน QR ในหน้าชำระเงิน ระบบจะส่งคีย์เข้าคลังเมื่อยืนยันยอดสำเร็จ ไม่ต้องส่งสลิป</p>
        <?php if (!$g || in_array($g['status'],['Creating','Open'],true)): ?><form method="post" action="/" class="stack"><?=csrf()?><input type="hidden" name="action" value="gateway_start"><input type="hidden" name="order_id" value="<?=$id?>"><button <?=stripe_ready()?'':'disabled'?>>เปิดหน้าชำระเงิน / QR Code</button></form><?php endif; ?>
        <?php if ($g): ?><p class="muted">จ่ายแล้วสามารถปิดหน้าชำระเงินได้ คีย์จะส่งเข้าคลังโดยอัตโนมัติ</p><form method="post" action="/" class="stack"><?=csrf()?><input type="hidden" name="action" value="gateway_refresh"><input type="hidden" name="order_id" value="<?=$id?>"><button class="secondary">ตรวจสถานะล่าสุด</button></form><div id="payment-watch" data-order-id="<?=$id?>" data-status-url="/payment-status.php" class="muted" role="status">กำลังรอการยืนยันการชำระเงิน…</div><script src="/assets/payment.js" defer></script><?php endif; ?>
        <?php if ($g && $g['last_error']): ?><p class="notice">กำลังตรวจสอบข้อมูลการชำระเงิน กรุณาอย่าจ่ายซ้ำ หากรอนานให้ติดต่อร้านพร้อมหมายเลขออเดอร์</p><?php endif; ?>
        <?php if (!$g): ?><form class="cancel-form" method="post" action="/"><?=csrf()?><input type="hidden" name="action" value="cancel"><input type="hidden" name="order_id" value="<?=$id?>"><button class="danger">ยกเลิกออเดอร์</button></form><?php endif; ?>
    <?php endif;
}
function render_gateway_admin(array $p): void {
    $g=one('SELECT * FROM gateway_checkouts WHERE order_id=?',[$p['order_id']]);
    ?><article class="panel"><div class="section-head"><h2>ออเดอร์ #<?=$p['order_id']?> · Stripe PromptPay</h2><?=badge($p['status'])?></div><p><?=e($p['username'])?> · <strong><?=baht($p['total_price'])?></strong></p><p class="muted">สถานะผู้ให้บริการ: <?=e($g['status']??'—')?> · <?=($g['livemode']??false)?'LIVE':'TEST'?></p><p>เลขอ้างอิง: <code><?=e($p['provider_reference']??'กำลังสร้างรายการ')?></code></p><?php if ($g && $g['last_error']): ?><div class="notice">ต้องตรวจสอบกับ Stripe: <?=e($g['last_error'])?></div><?php endif; if ($p['status']==='Pending'): ?><form method="post" action="/"><?=csrf()?><input type="hidden" name="action" value="gateway_admin_refresh"><input type="hidden" name="order_id" value="<?=$p['order_id']?>"><button class="secondary">ตรวจสถานะจาก Stripe อีกครั้ง</button></form><?php endif; ?><p class="muted">ระบบจ่ายคีย์จากยอดที่ยืนยันโดย Stripe เท่านั้น ไม่มีปุ่มอนุมัติรายการนี้ด้วยตนเอง</p></article><?php
}
