<?php
// Copy to config/config.php (ignored by Git); prefer environment variables in production.
return [
    'db_host' => 'ep-your-project-pooler.ap-southeast-1.aws.neon.tech',
    'db_port' => '5432',
    'db_name' => 'neondb',
    'db_user' => 'neondb_owner',
    'db_password' => 'REPLACE_ME',
    'app_env' => 'local', // production requires HTTPS and secure session cookies
    'app_url' => 'http://localhost:8000', // origin only; no trailing slash/path
    'payment_provider' => 'demo', // demo = local QR simulation; stripe = automatic; manual = legacy slips
    'stripe_mode' => 'test', // test or live; use a separate test DB
    'stripe_secret_key' => '', // sk_test_... / sk_live_... (server only)
    'stripe_webhook_secret' => '', // whsec_... for this endpoint/mode
    // The following fields are ONLY for payment_provider=manual.
    'promptpay_id' => '', // Your phone number or tax ID; displayed to the payer
    'payee_name' => '',
    // Save your real bank-issued PromptPay QR as storage/payment/promptpay.png.
    // Never use a sample QR for live sales. Customers enter the exact order amount.
    'payment_qr' => 'promptpay.png',
];
