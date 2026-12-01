# Demo PromptPay (Local Only)

This build supports a non-scannable PromptPay-style demo QR for portfolio/testing.
No real payment is made.

## Existing Neon database

Run once in Neon SQL Editor:

`database/migrations/003_demo_payments.sql`

Do not delete existing tables.

## Config

Use:

```php
'app_env' => 'local',
'payment_provider' => 'demo',
```

Stripe keys are not used while Demo mode is active.

## Demo flow

1. Add a game with at least one Available key.
2. Customer adds the game to the cart and creates an order.
3. Order page shows a fake QR marked `DEMO ONLY`.
4. Click `จำลองชำระสำเร็จและรับคีย์`.
5. In one database transaction, the system creates an Approved demo payment, allocates an Available key, changes it to Sold, and marks the order Completed.
6. The key appears in the customer's library immediately.

Demo completion is blocked unless `app_env=local`.
