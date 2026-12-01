# KEYVAULT — Steam Game Key E-Commerce

**เวอร์ชันอัปเดต: PromptPay จ่ายคีย์อัตโนมัติผ่าน Stripe Checkout**

หากอัปเกรดจากเวอร์ชันเดิม อ่าน **[UPGRADE-AUTO-PAYMENTS.md](UPGRADE-AUTO-PAYMENTS.md)** ก่อน โดยรันเฉพาะ `database/migrations/002_automatic_payments.sql` กับฐานข้อมูลเดิม และตั้งค่า Stripe/Webhook ตามคู่มือ ไม่ต้องลบตารางเดิม

เว็บไซต์ร้านขายคีย์เกมภาษา PHP 8.2+ (64-bit), PDO และ Neon PostgreSQL พร้อมหน้าร้านภาษาไทยและหลังบ้าน ไม่ต้องใช้ Composer หรือ Node.js ในการรันแอป

## ฟีเจอร์

- สมัครสมาชิก / เข้าสู่ระบบ / ออกจากระบบ ใช้ `password_hash()` และ `password_verify()`
- แยก user/admin; อ่านสิทธิ์จากฐานข้อมูลทุกคำขอ
- หน้าร้าน ค้นหาเกม หน้ารายละเอียด คะแนนเฉลี่ย รีวิวจากผู้ซื้อจริง พร้อมแบ่งหน้า
- ตะกร้า แก้จำนวน ลบสินค้า และสร้างออเดอร์แบบป้องกันการกดซ้ำ
- จองสต็อกระหว่างชำระเงิน; ออเดอร์ที่เริ่ม Stripe แล้วคืนการจองเมื่อยืนยันการหมดอายุจาก Stripe เท่านั้น
- PromptPay ผ่าน Stripe Checkout กำหนดยอดจากออเดอร์ ยืนยันเงินและจ่ายคีย์อัตโนมัติผ่าน Webhook
- การตรวจสลิปแบบเดิมยังใช้ได้เมื่อเลือก `payment_provider=manual`
- สุ่มคีย์ไม่ซ้ำหลังยืนยันการชำระเงิน อัปเดตออเดอร์ การชำระ และสต็อกใน transaction เดียว
- คลังคีย์และประวัติส่วนตัว ดูคีย์ย้อนหลังได้ตราบใดที่ยังเก็บฐานข้อมูลไว้
- แอดมินเพิ่ม/แก้ไขเกมและปก นำเกมออกจากร้าน เติมคีย์เป็นชุด อนุมัติ/ปฏิเสธสลิป ดูยอดขาย และจัดการสิทธิ์
## Link 
- https://steam-key-shop.onrender.com/
## 1. เตรียมเครื่อง

ต้องมี PHP 8.2+ 64-bit และ extension `pdo_pgsql`, `mbstring`, `fileinfo`, `gd`, `curl` และ `session` ใช้ PHP ที่เชื่อม libpq รุ่นใหม่สำหรับ Neon

Windows / XAMPP: เปิด `php.ini` ของ PHP ที่ใช้รัน แล้วเปิด extension ที่ต้องการ เช่น:

```ini
extension=pdo_pgsql
extension=mbstring
extension=fileinfo
extension=gd
extension=curl
upload_max_filesize=5M
post_max_size=8M
memory_limit=256M
```

หากมีหลาย PHP ให้ตรวจ `php --ini`, `php -v` และ `php -m` แล้วรีสตาร์ต Apache หลังแก้ค่า

## 2. สร้างฐานข้อมูลบน Neon

1. สร้าง Neon project/database แล้วเปิด SQL Editor
2. รัน `database/schema.sql` ทั้งไฟล์ **ครั้งเดียวบนฐานข้อมูลว่าง**
3. คัดลอก host, database, user, password จาก Connect ของ Neon โดยใช้ PostgreSQL credentials
4. `database/demo.sql` เป็นทางเลือกสำหรับหน้าร้านตัวอย่าง 3 เกมสมมติ ไม่มีคีย์จริงและไม่มีบัญชีสำเร็จรูป อย่าเปิดขายเกมตัวอย่าง

ใช้ชื่อตาราง snake_case ใน PostgreSQL: `users`, `games`, `game_keys`, `orders`, `order_items`, `payments`, `reviews` ตรงกับ Users/Games/GameKeys/Orders/OrderItems/Payments/Reviews ในโจทย์

เพิ่ม `order_lines` เพื่อเก็บรายการเกม/จำนวน/ราคาในออเดอร์ก่อนสุ่มคีย์ และ `login_attempts` สำหรับจำกัดการลองล็อกอิน เวอร์ชันอัตโนมัติเพิ่ม `gateway_checkouts` และ `gateway_events` รวม 11 ตาราง เพิ่ม `is_active` เพื่อซ่อนเกมโดยไม่ลบประวัติการซื้อ

## 3. ตั้งค่าเชื่อมต่อ

คัดลอก `config/config.example.php` เป็น `config/config.php` แล้วกรอกค่าของคุณ:

```php
return [
    'db_host' => 'YOUR_NEON_HOST',
    'db_port' => '5432',
    'db_name' => 'neondb',
    'db_user' => 'YOUR_NEON_USER',
    'db_password' => 'YOUR_NEON_PASSWORD',
    'app_env' => 'local',
    'app_url' => 'http://localhost:8000',
    'payment_provider' => 'stripe',
    'stripe_mode' => 'test',
    'stripe_secret_key' => 'YOUR_STRIPE_TEST_SECRET_KEY',
    'stripe_webhook_secret' => 'YOUR_WEBHOOK_SIGNING_SECRET',
    'promptpay_id' => 'YOUR_PROMPTPAY_NUMBER',
    'payee_name' => 'ชื่อผู้รับเงินที่ตรงกับบัญชีจริง',
    'payment_qr' => 'promptpay.png',
];
```

ไฟล์เชื่อมต่อคือ **`app/db.php`** สร้าง DSN `pgsql:host=...;port=5432;dbname=...;sslmode=require;connect_timeout=10` เปิด PDO exception และปิด emulated prepares

ตั้ง environment variables `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `APP_ENV`, `PROMPTPAY_ID`, `PAYEE_NAME`, `PAYMENT_QR` แทนได้ โดย environment มีลำดับความสำคัญเหนือ config ไม่ได้โหลด `.env` อัตโนมัติ

อย่าคอมมิต `config/config.php`, สลิป หรือคีย์จริงขึ้น GitHub; มี `.gitignore` ให้แล้ว

## 4. ตั้งการรับชำระอัตโนมัติ (ค่าเริ่มต้น)

ทำตาม **UPGRADE-AUTO-PAYMENTS.md** เพื่อเปิด PromptPay ใน Stripe และตั้ง endpoint `/webhook-stripe.php` ส่วนโค้ดร้านยังใช้ PHP/PDO กับ Neon ตามเดิม ไม่ต้องใส่ QR ส่วนบุคคลในโหมด Stripe

### ทางเลือก: QR และสลิปแบบเดิม (`payment_provider=manual`)


1. สร้าง/บันทึก QR รับเงินของร้านจากแอปธนาคารของคุณ เป็น PNG หรือ JPEG
2. วางที่ `storage/payment/promptpay.png` แล้วตั้ง `payment_qr` ให้ตรงชื่อ
3. กรอกเลขพร้อมเพย์และชื่อผู้รับใน config
4. ทดลองสแกนตรวจว่าชื่อผู้รับถูกต้องก่อนเปิดขาย

เป็น QR แบบไม่กำหนดยอดเงิน ลูกค้าต้องกรอกยอดที่หน้าออเดอร์ ระบบไม่สร้าง QR ปลอมและไม่ส่งเลขพร้อมเพย์ไปยังบริการ QR ภายนอก หากข้อมูลขาด ระบบปิดปุ่มสร้างออเดอร์

## 5. รันในเครื่อง

เปิด Terminal ที่โฟลเดอร์โปรเจกต์:

```bash
php bin/check.php
php -S localhost:8000 -t public
```

เปิด **http://localhost:8000**

- Entry point: **`public/index.php`**
- Document root: **`public/` เท่านั้น** อย่าเปิดให้เข้าถึงทั้งโฟลเดอร์โปรเจกต์
- หน้าแอดมิน: **http://localhost:8000/?page=admin**
- PHP development server ใช้ทดสอบในเครื่อง ไม่ใช้รับเงินจริงใน production

### ทางเลือก Docker

หลังสร้าง `config/config.php` แล้ว:

```bash
docker compose up --build -d
docker compose exec web php bin/check.php
```

เปิด http://localhost:8080 ข้อมูลรูป/สลิปอยู่ใน volume `shop-storage` ให้สำรอง volume นี้พร้อมฐานข้อมูล ไม่ใช้ `docker compose down -v` ถ้ายังต้องการเก็บไฟล์

## 6. สร้างแอดมินคนแรก

1. สมัครสมาชิกผ่านเว็บไซต์ตามปกติ
2. เปิด Terminal ที่เครื่องซึ่งรันโปรเจกต์ แล้วใช้:

```bash
php bin/create-admin.php your-email@example.com
```

Docker ใช้ `docker compose exec web php bin/create-admin.php your-email@example.com`

ไม่มีรหัสผ่านแอดมินเริ่มต้น คำสั่งนี้เปลี่ยนสิทธิ์ให้บัญชีที่มีอยู่แล้วเท่านั้น หลังจากนั้นเมนูแอดมินจะแสดง โดยไม่ต้องเปลี่ยน session เอง

## 7. เตรียมร้านและทดลองซื้อ

1. แอดมิน → จัดการเกม → เพิ่มชื่อ รายละเอียด ราคา และปก (JPG/PNG/WebP สูงสุด 5 MB)
2. ใส่ข้อมูลภูมิภาค รุ่นเกม วิธีเปิดใช้ และเงื่อนไขของสินค้าจริงในรายละเอียด
3. แอดมิน → เติมคีย์ → เลือกเกมและวางหนึ่งคีย์ต่อบรรทัด สูงสุด 500 คีย์ต่อครั้ง
4. ลูกค้าเลือกเกม → ตะกร้า → สร้างออเดอร์ → Stripe Checkout → สแกน QR ชำระเงิน
5. Webhook ตรวจลายเซ็นและอ่านสถานะจาก Stripe → จ่ายคีย์อัตโนมัติ
6. ลูกค้า → คลังคีย์ของฉัน → เปิดออเดอร์ → เปิดดูคีย์ และไปเขียนรีวิวที่หน้าสินค้า

สำหรับโหมด manual เท่านั้น: หากปฏิเสธสลิปต้องใส่เหตุผล ออเดอร์จะถูกยกเลิกและคืนการจอง ผู้ซื้อที่โอนเงินจริงต้องติดต่อร้านก่อนจ่ายใหม่ ระบบนี้ยังไม่มีระบบคืนเงินอัตโนมัติหรือเทียบหมายเลขธุรกรรมธนาคาร

## โครงสร้างไฟล์

```text
steam-key-shop/
├── app/
│   ├── db.php                # PDO + config + prepared query helpers
│   ├── bootstrap.php         # session, security headers, safe error handler
│   ├── helpers.php           # CSRF, auth guards, money, image validation
│   ├── shop.php              # checkout, reservation, approval, reviews
│   ├── actions.php           # POST handlers: auth, customer, admin
│   ├── views.php             # customer pages and shared layout
│   ├── admin.php             # dashboard, games, keys, payments, users
│   ├── media.php             # protected slip / cover / QR serving
│   ├── stripe.php            # Stripe API, HMAC, idempotency, fulfillment
│   └── payment-view.php      # automatic payment UI
├── public/
│   ├── index.php             # main entry point/router
│   ├── webhook-stripe.php    # signed server-to-server webhook
│   ├── payment-status.php    # owner-only status polling
│   ├── .htaccess
│   └── assets/style.css      # responsive dark gaming theme
├── config/
│   ├── config.example.php
│   └── php.ini
├── database/
│   ├── schema.sql            # tables, constraints, indexes
│   └── demo.sql              # optional fictional catalog
├── bin/
│   ├── check.php
│   ├── create-admin.php
│   └── expire-orders.php
├── storage/{covers,slips,payment}/
├── tests/integration.php
├── tests/automatic-payments.php
├── bin/reconcile-payments.php
├── bin/recover-checkout.php
├── database/migrations/002_automatic_payments.sql
├── UPGRADE-AUTO-PAYMENTS.md
├── Dockerfile
├── compose.yaml
└── README.md
```

## หลักการสต็อกและการยืนยันชำระเงิน

- `GameKeys.status` ยังใช้เพียง `Available`/`Sold` ตามโจทย์
- ตอน checkout ไม่ผูกหรือเปิดเผยคีย์จริง แต่สร้าง `order_lines` เป็นการจองจำนวน
- พร้อมขาย = คีย์ Available − จำนวนในออเดอร์ Pending ที่ยังไม่หมดอายุหรือรอตรวจสลิป
- ใช้ `pg_advisory_xact_lock` ตัวเดียวสำหรับงานเปลี่ยนสต็อกทั้งหมด ป้องกัน checkout/approval แข่งขันกัน; เลือกคีย์ด้วย `ORDER BY random() ... FOR UPDATE`
- lock อยู่ใน transaction รองรับการเชื่อมต่อแบบ pooled ของ Neon ไม่ใช้ session advisory lock
- ยืนยันยอดชำระแล้วสร้าง `order_items`, ตั้งคีย์ Sold, ออเดอร์ Completed และ payment Approved ใน transaction เดียว ถ้าคีย์ไม่พอจะ rollback ทั้งชุด
- `UNIQUE(game_key_id)` ใน `order_items` ป้องกันคีย์เดียวผูกหลายออเดอร์ และ checkout token แบบ unique ป้องกันสร้างออเดอร์ซ้ำจาก POST เดิม
- ยังไม่เริ่ม gateway: ออเดอร์หมดอายุใน 30 นาที; เริ่ม Stripe แล้ว: รอผลจาก Stripe ก่อนคืนการจอง ไม่ปล่อยคีย์เพียงเพราะเวลาท้องถิ่นผ่านไป
- โหมด manual: หลังส่งสลิปเก็บการจองไว้รอแอดมินเหมือนเดิม
- game deletion เป็น soft delete (`is_active=false`) เพื่อให้ผู้ซื้อเก่ายังเปิดคีย์ได้
- ราคาในออเดอร์เป็น snapshot ใช้จำนวนเต็มสตางค์ใน PHP และ NUMERIC ใน PostgreSQL

เหมาะกับร้านขนาดเล็ก/โปรเจกต์เริ่มต้น การใช้ lock กลางทำให้คำขอแก้สต็อกทำงานทีละ transaction; ร้านที่มีปริมาณสูงควรแยก lock รายเกมตามลำดับเดียวกัน และทำ load test ก่อนเปลี่ยน

ตั้ง cron ทุกนาทีเพื่อปรับสถานะออเดอร์หมดอายุและล้าง login buckets:

```cron
* * * * * cd /absolute/path/steam-key-shop && /usr/bin/php bin/expire-orders.php
```

ถึงยังไม่ตั้ง cron การคำนวณ stock จะหักเฉพาะการจองที่ไม่หมดอายุ และ checkout/approval จะเคลียร์ออเดอร์หมดอายุภายใน transaction

## การทดสอบ

ตรวจ syntax ด้วย PHP จริง:

```bash
# Linux / macOS / Git Bash
find app public bin tests config -name '*.php' -print0 | xargs -0 -n1 php -l
```

Integration test: สร้าง **Neon branch/database สำหรับทดสอบแยกต่างหาก**, รัน schema แล้วตั้ง config ไปยังฐานข้อมูลทดสอบก่อน:

```bash
php tests/integration.php --isolated-test-database
php tests/automatic-payments.php --isolated-test-database
```

ทดสอบการจอง, oversell, duplicate checkout, ขอบเขตเจ้าของออเดอร์, expiry, rejection, duplicate approval, verified purchase reviews, rollback เมื่อคีย์ขาดกลางออเดอร์ และการใช้ integer cents ตัวทดสอบล้าง fixture หลังรัน และเรียก expiration maintenance จึงห้ามชี้ฐานข้อมูลขายจริง

ทดสอบด้วยเบราว์เซอร์เพิ่ม:

- ใช้ 2 บัญชีซื้อคีย์ชิ้นสุดท้ายพร้อมกัน: ต้องจองได้เพียงออเดอร์เดียว
- สองแอดมินอนุมัติสลิปเดียวกัน: ต้องจ่ายคีย์เพียงครั้งเดียว
- เปลี่ยน order/payment ID เป็นของบัญชีอื่น: ห้ามเห็นคีย์หรือสลิป
- ไม่มี/ผิด CSRF token: POST ต้องได้ 403
- ส่งรีวิวก่อนซื้อ: ไม่ผ่าน; ซื้อสำเร็จแล้ว: เพิ่ม/แก้ได้เพียงหนึ่งรีวิว
- อัปโหลด PHP/SVG หรือไฟล์เกินกำหนด: ไม่ผ่าน
- ซ่อนเกม: ไม่แสดงหน้าร้าน แต่คีย์เก่ายังอยู่ในคลัง

## ก่อนเปิดใช้งานจริง

- ใช้ PHP hosting/VPS/container พร้อม HTTPS; Neon เป็นฐานข้อมูล ไม่ใช่ PHP web host และ Streamlit Cloud ไม่รองรับโปรเจกต์ PHP นี้
- ตั้ง `APP_ENV=production`, document root เป็น `public/`, ใช้ค่า PHP จาก `config/php.ini` และจัดการ secret ผ่าน environment/secret manager
- ให้ PHP user เขียน `storage/` ได้ ใช้ persistent disk พร้อมสำรองสลิปและฐานข้อมูล; หากหลาย instance ให้ใช้ shared storage และ shared session store
- มี CSRF, prepared statements, escaped HTML, strict session, Secure cookies ใน production, login throttling และตรวจ ownership; สลิปไม่อยู่ใน public และถูก re-encode เป็น PNG
- คีย์เก็บเป็นข้อความใน DB ตามโครงสร้างโจทย์ จำกัดสิทธิ์เข้าถึงฐานข้อมูลและสำรองข้อมูล; เพิ่ม field encryption/secret management หากต้องการลดผลกระทบจากฐานข้อมูลรั่ว
- SQL schema ให้ฐานข้อมูล enforce FK/unique/check ส่วนสิทธิ์ผู้ซื้อรีวิวและ state transition enforce ที่ service layer ห้ามแก้ตารางสต็อก/คำสั่งซื้อด้วย SQL ข้าม workflow ในการใช้งานปกติ
- ยังไม่มี email verification, password reset, 2FA, refund workflow หรือ immutable audit log ส่วนเวอร์ชันนี้มี Stripe webhook และ reconciliation job แล้ว
- การตรวจสลิปด้วยคนต้องเทียบรายการธนาคารจริง ไม่ใช้ภาพสลิปเพียงอย่างเดียว และต้องไม่อนุมัติธุรกรรมเดียวกันให้หลายออเดอร์
- กำหนดช่องทางติดต่อ เงื่อนไขการขาย การคืนเงิน และข้อมูลผู้ขายให้เรียบร้อยก่อนเปิดร้านจริง

## เอกสารอ้างอิง

- PHP PDO: https://www.php.net/manual/en/book.pdo.php
- PHP transactions: https://www.php.net/manual/en/pdo.transactions.php
- PHP password hashing: https://www.php.net/manual/en/function.password-hash.php
- Neon connection: https://neon.com/docs/connect/connect-from-any-app
- PostgreSQL explicit locking: https://www.postgresql.org/docs/current/explicit-locking.html


## Demo PromptPay mode

This build defaults to `payment_provider=demo` for local development. The QR is intentionally non-scannable. Clicking **จำลองชำระสำเร็จและรับคีย์** immediately completes the order, marks allocated game keys as `Sold`, and places them in the customer's library. No real money is charged.

For an existing database, run `database/migrations/003_demo_payments.sql` once. Demo mode is blocked unless `app_env=local`.
