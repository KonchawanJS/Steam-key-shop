# ผลตรวจเวอร์ชันจ่ายคีย์อัตโนมัติ

26 กันยายน 2026

## ตรวจแล้ว

- PHP parser (PHP 8.3) และ PHP WebAssembly CLI lint: ไฟล์ PHP 21 ไฟล์ผ่าน
- PostgreSQL schema ใหม่ผ่าน PGlite: 11 ตาราง พร้อม FK/unique/check
- Migration จาก schema เวอร์ชันเดิม: เก็บออเดอร์และสลิปเดิมครบ เพิ่ม provider=manual ให้รายการเก่า
- Constraint checks เดิม 8 กรณีผ่าน
- ชุดทดสอบระบบสั่งซื้อเดิม 20 กรณีผ่าน
- ชุดทดสอบ automatic-payments 30 กรณีผ่าน
- Render PHP หน้า home/cart/order/admin payments ผ่าน ตรวจว่าออเดอร์ Stripe ไม่มีฟอร์มสลิปและไม่มีปุ่มอนุมัติด้วยมือ

ชุด service tests รัน PHP 8.3 WebAssembly ด้วยโค้ด service จริง เชื่อม SQL ไปยัง PostgreSQL/PGlite ด้วย test adapter แทน native PDO โดยทดสอบฝั่งรับผลชำระจากข้อมูล Stripe จำลอง ไม่ได้เชื่อม Stripe API จริง

## กรณีสำคัญของระบบอัตโนมัติ

- ห้ามผู้ใช้คนอื่นเริ่ม checkout ให้ออเดอร์นี้
- เริ่มซ้ำยังใช้ idempotency key เดิม และไม่จองออเดอร์ซ้ำ
- การจองไม่หมดอายุจากนาฬิกาท้องถิ่นระหว่างรอ Stripe
- ห้ามใช้สลิป/อนุมัติด้วยมือข้ามการยืนยัน Stripe
- ปฏิเสธยอดเงิน สกุลเงิน test/live mode order ID metadata และ session ID ที่ไม่ตรง
- session complete แต่ unpaid ไม่ส่งคีย์
- paid + complete ส่งคีย์ครบจำนวน เปลี่ยนออเดอร์ Completed
- event เดิมซ้ำหรือ event success อีกชนิดไม่ส่งคีย์เพิ่ม
- event เก่าห้ามย้อนสถานะออเดอร์ที่ส่งคีย์แล้ว
- session expired ที่ยืนยันแล้วคืนการจอง
- คีย์ไม่พอ rollback ทั้งชุด ไม่ mark event สำเร็จ; เติมสต็อกแล้ว retry สำเร็จ
- ตรวจ HMAC จริง: ผ่านเมื่อถูกต้อง ปฏิเสธ payload ถูกแก้ secret ผิด timestamp เก่า และ v0 signature
- ไม่อนุญาต redirect ไปโดเมนปลอม

## ขอบเขตที่ยังไม่ได้ทดสอบจริง

- ยังไม่มี credentials ของร้าน จึงยังไม่ได้เชื่อม Neon ของผู้ใช้ / Stripe test account / live account
- ยังไม่ได้ทำ native PDO + TLS + Neon pooler end-to-end
- ยังไม่ได้ทดลองสแกน QR โอนเงินจริง หรือรับ Webhook จริงผ่าน public HTTPS
- PGlite ใช้ connection เดียว จึงไม่ใช่การทำ concurrency/load test หลาย connection
- ยังไม่ได้ build Docker image และตรวจภาพใน browser runtime จริง

ก่อนเปิดขายให้รัน `bin/check.php`, ทดสอบ Stripe test checkout + webhook/cron ตาม `UPGRADE-AUTO-PAYMENTS.md` และทดสอบพร้อมกันหลายบัญชีบน Neon branch ทดสอบ

```bash
php tests/integration.php --isolated-test-database
php tests/automatic-payments.php --isolated-test-database
```

ใช้ฐานข้อมูลทดสอบแยกเท่านั้น ชุดทดสอบสร้างและล้าง fixtures และอาจเรียก maintenance ออเดอร์หมดอายุ
