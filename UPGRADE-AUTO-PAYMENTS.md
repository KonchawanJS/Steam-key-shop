# อัปเกรด: จ่ายเงินแล้วได้รับคีย์อัตโนมัติ

เวอร์ชันนี้เพิ่ม Stripe Checkout + PromptPay จ่ายคีย์เข้าคลังในเว็บไซต์โดยอัตโนมัติหลังยืนยันเงินสำเร็จ **ไม่ได้ส่งทางอีเมล** ลูกค้าไม่ต้องอัปโหลดสลิป ไม่ต้องรอแอดมินอนุมัติ

## ถ้ามีฐานข้อมูลจากเวอร์ชันเดิมอยู่แล้ว

1. สำรองฐานข้อมูลและโฟลเดอร์ `storage/` ก่อน
2. อัปเดตไฟล์โค้ดจาก ZIP นี้ โดยเก็บ `config/config.php` และไฟล์รูป/สลิปเดิมไว้
3. เปิด Neon SQL Editor แล้วรัน **`database/migrations/002_automatic_payments.sql` ครั้งเดียว**
4. อย่ารัน `schema.sql` ซ้ำบนฐานข้อมูลเดิม และอย่าลบตารางเก่า
5. เพิ่มค่าด้านล่างลงใน `config/config.php` แล้วทดสอบบน Neon branch แยกก่อนเปิดใช้งานจริง

สำหรับฐานข้อมูลใหม่ให้รัน `database/schema.sql` ครั้งเดียว ซึ่งรวมตารางระบบอัตโนมัติแล้ว ไม่ต้องรัน migration ซ้ำ

## ตั้งค่ารับชำระเงิน

ใช้บัญชีร้านค้า Stripe ประเทศไทย และเปิด PromptPay ใน Payment methods ของบัญชี ให้ทำตามขั้นตอนยืนยันบัญชี/เปิดใช้บริการของ Stripe ให้ครบก่อนรับเงินจริง

```php
'app_url' => 'https://your-domain.com', // ห้ามมี / ท้าย URL หรือ path ย่อย
'payment_provider' => 'stripe',
'stripe_mode' => 'test',
'stripe_secret_key' => 'sk_test_ค่าของคุณ',
'stripe_webhook_secret' => 'whsec_ค่าของคุณ',
```

ค่าทดสอบด้านบนเป็นเพียง placeholder ต้องแทนด้วย key จริงจาก Dashboard อย่าส่ง secret key ผ่านแชตหรือคอมมิตขึ้น GitHub

- ไม่ต้องใส่ publishable key เพราะใช้หน้าชำระเงินที่ Stripe เป็นผู้ให้บริการ
- โหมดนี้ไม่ต้องใส่ไฟล์ QR ของร้าน Stripe สร้าง QR และกำหนดยอดจากออเดอร์
- ตั้ง environment variables `APP_URL`, `PAYMENT_PROVIDER`, `STRIPE_MODE`, `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET` แทนได้
- เปิด PHP extension `curl` เพิ่มจาก extension เดิม
- ระบบใช้ Stripe REST API รุ่น `2025-06-30.basil` แบบ pin version ไม่ต้องติดตั้ง Composer
- API keys และ webhook secrets ของ test/live ต้องเป็นชุดที่ตรงกัน
- ใช้ฐานข้อมูล test/live แยกกัน เพราะออเดอร์ในโหมดทดสอบจะส่งคีย์ตัวอย่างได้จริงจากฐานข้อมูลทดสอบ

## ตั้ง Webhook ใน Stripe

เปิด Stripe Dashboard → Workbench / Webhooks → เพิ่ม endpoint แบบ **snapshot events** สำหรับ **Your account**:

```text
https://your-domain.com/webhook-stripe.php
```

เลือก 4 events:

```text
checkout.session.completed
checkout.session.async_payment_succeeded
checkout.session.async_payment_failed
checkout.session.expired
```

คัดลอก signing secret `whsec_...` ของ endpoint นี้ใส่ config จากนั้นตรวจว่าเว็บเข้าถึงได้ผ่าน HTTPS และ endpoint ไม่ถูกหน้า login, CSRF middleware หรือโหมด maintenance บล็อก

## ทดลองบน localhost

1. ใช้ Neon branch สำหรับทดสอบ ใส่เฉพาะคีย์เกมสมมติ
2. ตั้ง `app_env=local`, `app_url=http://localhost:8000`, `stripe_mode=test` และ API key แบบ `sk_test_...`
3. ติดตั้ง Stripe CLI แล้วรัน:

```bash
stripe login
stripe listen --events checkout.session.completed,checkout.session.async_payment_succeeded,checkout.session.async_payment_failed,checkout.session.expired --forward-to localhost:8000/webhook-stripe.php
```

4. นำ `whsec_...` ที่คำสั่ง `stripe listen` แสดงมาใส่ config — เป็นคนละ secret กับ endpoint ใน Dashboard
5. เปิดอีก Terminal ที่โฟลเดอร์โปรเจกต์:

```bash
php bin/check.php
php -S localhost:8000 -t public
```

6. สมัครลูกค้า ซื้อเกม และใช้การจำลองชำระเงินใน Stripe test checkout ตามหน้าจอทดสอบ ห้ามโอนเงินจริงเข้า QR ทดสอบ
7. คีย์ต้องเข้าคลังโดยอัตโนมัติ ตรวจออเดอร์ Completed, payment Approved, game_keys Sold และ order_items จำนวนตรงตามที่ซื้อ
8. ลอง resend event เดิมจาก Stripe: ต้องไม่สร้างคีย์หรือออเดอร์ซ้ำ

`stripe trigger` สร้าง fixture ทั่วไปที่ไม่มี metadata ของออเดอร์เว็บนี้ ระบบจะไม่จ่ายคีย์ให้ fixture เหล่านั้น ต้องเริ่มออเดอร์จากเว็บไซต์เพื่อทดสอบครบเส้นทาง

## เปิดใช้งานจริง

เปลี่ยนเป็น `stripe_mode=live`, `stripe_secret_key=sk_live_...`, webhook secret ของ live endpoint, `app_env=production` และ `app_url` เป็น HTTPS ของเว็บจริง หลังผ่านการทดสอบแล้ว

มีค่าบริการตามเงื่อนไข Stripe และเงินที่ลูกค้าจ่ายเข้าสู่ระบบรับชำระของ Stripe ก่อนจ่ายเข้าบัญชีร้านตามรอบของผู้ให้บริการ ไม่ใช่การอ่านยอดโอนเข้า QR พร้อมเพย์ส่วนบุคคลเดิม

## ถ้า Webhook มาช้า/ขาดหาย

ตั้ง scheduled task/cron ทุกนาที:

```cron
* * * * * cd /absolute/path/steam-key-shop && /usr/bin/php bin/reconcile-payments.php
* * * * * cd /absolute/path/steam-key-shop && /usr/bin/php bin/expire-orders.php
```

- Webhook เป็นเส้นทางส่งคีย์ทันทีเมื่อรับการยืนยัน
- `reconcile-payments.php` ตรวจ Stripe ซ้ำเป็นรอบละไม่เกิน 50 รายการ เรียงตามเวลาที่ตรวจล่าสุด เพื่อกู้รายการที่ตกหล่น
- ลูกค้ากด **ตรวจสถานะล่าสุด** หรือแอดมินกด **ตรวจสถานะจาก Stripe อีกครั้ง** ได้ ทั้งสองทางต้องอ่านสถานะจาก Stripe จริงก่อนจ่ายคีย์
- หน้ารายละเอียดออเดอร์ตรวจสถานะภายในเว็บทุก 5 วินาทีและแสดงคีย์เมื่อสำเร็จ การ polling นี้ไม่ทำหน้าที่อนุมัติ และหยุดหลังประมาณ 10 นาที
- หลังเริ่ม Stripe Checkout การจองจะไม่ถูกยกเลิกตามนาฬิกาในเว็บ ต้องยืนยันว่า session หมดอายุจริงก่อนคืนสต็อก ป้องกันขายคีย์ที่ลูกค้าจ่ายแล้วให้คนอื่นเมื่อ Webhook มาช้า

## กรณีต้องให้ร้านตรวจสอบ

- ถ้า Stripe ตอบช้าหรือ connection ขาด ระบบเก็บ request และ idempotency key เดิมไว้เพื่อ retry โดยไม่สร้างรายการเก็บเงินซ้ำ
- ปกติ session ให้เวลาชำระประมาณ 35 นาที แต่ถ้าสถานะยังไม่ชัดเจนจะเก็บการจองไว้จนกว่าจะตรวจสอบได้
- ถ้าไม่เคยได้รับ session ID และเวลาผ่านไป 23 ชั่วโมง ระบบจะหยุดสร้างซ้ำ เพื่อไม่ให้พ้นช่วงอายุ idempotency key จนเกิดรายการซ้ำ
- หากพบ session ของออเดอร์ใน Stripe Dashboard แต่เว็บยังไม่มี ID ใช้:

```bash
php bin/recover-checkout.php cs_test_หรือ_cs_live_ของรายการนั้น
```

คำสั่งนี้อ่านข้อมูลจาก Stripe และตรวจ metadata/ยอด/โหมดให้ตรงก่อนผูก session หรือจ่ายคีย์ ไม่สามารถใช้ session ของออเดอร์อื่นแทนได้

- กรณี session เป็น complete แต่ unpaid หรือ payment มีปัญหาที่ยังไม่ยืนยันผล ระบบจะไม่ส่งคีย์และไม่คืนสต็อกเอง ร้านต้องตรวจ Dashboard และติดต่อ Stripe หากสถานะค้าง
- หาก Stripe ปฏิเสธการสร้าง checkout เนื่องจากบัญชี/วงเงิน/การตั้งค่า ให้แก้ค่าที่ Dashboard ก่อนตรวจสอบซ้ำ ออเดอร์ที่ไม่สามารถยืนยันได้ยังคงจองสต็อกอย่างระมัดระวัง
- Refund ยังทำผ่าน Stripe Dashboard/ขั้นตอนของร้าน ไม่ได้มีปุ่มคืนเงินในเว็บ และไม่เรียกคืนคีย์ที่เปิดเผยแล้ว

## ข้อมูลเดิมและช่องทางสลิป

ประวัติซื้อ คีย์ และสลิปเดิมยังอยู่ครบ รายการ `provider=manual` ยังตรวจและอนุมัติผ่านแอดมินได้ตามเดิม หากต้องการเปิดรับสลิปสำหรับออเดอร์ใหม่ให้ตั้ง `payment_provider=manual` และใช้การตั้งค่า QR เดิม **โหมด manual ไม่ยืนยันยอดอัตโนมัติ**

## สิ่งที่ป้องกันไว้

- ตรวจ HMAC-SHA256, timestamp และ raw webhook body
- ไม่ใช้ URL หน้ากลับจากชำระเงินเป็นหลักฐานว่าจ่ายสำเร็จ
- อ่าน session จาก Stripe ผ่าน secret key ก่อนจ่าย ตรวจยอด/THB/order ID/metadata/โหมด live-test/session ID
- ส่งคีย์เฉพาะ session ที่ `status=complete` และ `payment_status=paid`
- บันทึก event ID และใช้ transaction + unique key mapping ป้องกัน webhook ซ้ำจ่ายคีย์เพิ่ม
- หากคีย์ไม่พอ rollback ทั้งชุด ไม่ mark event ว่าสำเร็จ ให้ Stripe/cron retry หลังแก้สต็อก
- แอดมินไม่สามารถกดอนุมัติแบบสลิปข้ามการยืนยันของ Stripe

อ้างอิง: [PromptPay](https://docs.stripe.com/payments/promptpay), [Checkout Sessions](https://docs.stripe.com/api/checkout/sessions), [Webhook verification](https://docs.stripe.com/webhooks), [Idempotency](https://docs.stripe.com/api/idempotent_requests)
