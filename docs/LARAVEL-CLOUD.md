# Deploy FIFA Bot on Laravel Cloud

Connect this repository’s `main` branch to a new application. Use PHP 8.4 (at least 8.4.1), Node 22.12+ or 24, a dedicated PostgreSQL database, and a dedicated Redis-compatible Valkey instance. Configure an S3-compatible object storage bucket for bot images, especially when web and worker processes run on separate instances.

Set `APP_NAME="FIFA Bot"`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` to the HTTPS application URL, and `SESSION_SECURE_COOKIE=true`. Keep the environment’s generated `APP_KEY` stable. Set `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `REDIS_CLIENT=predis`, `REDIS_QUEUE_RETRY_AFTER=660`, and `FILESYSTEM_DISK=s3`. Use the database, cache, and bucket connection variables supplied by your environment.

Use the locked Composer dependencies and build frontend assets with `npm ci && npm run build`. Set the deploy command to:

```sh
php artisan migrate --force
```

On first install, provide `SEED_ADMIN_EMAIL` and `SEED_ADMIN_PASSWORD` (at least 16 characters) and run `php artisan db:seed --force` once from the Cloud command interface. Sign in at `/admin` and enroll in MFA.

Configure these background workers against the same environment resources:

| Queue | Command |
|---|---|
| Interactive | `php artisan queue:work redis --queue=telegram-interactive --timeout=120 --tries=3` |
| Broadcast (run 4) | `php artisan queue:work redis --queue=telegram-broadcast --timeout=600 --tries=3` |
| Automation | `php artisan queue:work redis --queue=automation --timeout=120 --tries=5` |
| Default | `php artisan queue:work redis --queue=default --timeout=120 --tries=3` |

Enable the Laravel scheduler for this environment. It runs webhook recovery, scheduled broadcasts, automation, and cleanup.

Create the Telegram bot in BotFather and set its own `TELEGRAM_BOT_TOKEN`, `TELEGRAM_BOT_USERNAME` (without @), and independently generated `TELEGRAM_WEBHOOK_SECRET`. Add the bot as administrator of its channel, then set that channel’s ID and URL in **Admin → Settings → Infrastructure**. Register the webhook with `php artisan telegram:set-webhook` and configure the Telegram command menu with `php artisan telegram:setup-menu`.

Verify `/start`, the join check, the referral link’s username, and a test image delivery. If enabling rewards, import a small batch of valid promo codes under **Rewards → Promo Codes**, redeem one with a test wallet, and verify delivery and history.

## Start reply retry update

Run `php artisan migrate --force` before starting workers on the updated code. The
additive migration adds `telegram_updates.available_at` so delayed replies cannot
be sent early by a duplicate queue job or the recovery scheduler. Existing pending
updates remain eligible immediately. Restart workers after the deployment with
`php artisan queue:restart` (or the environment's supervised worker restart).

Failed primary welcome and channel-join replies now stay pending after a network
error, Telegram 5xx response, or flood-control response. They retry after 5 and 30
seconds, or Telegram's longer `retry_after`, with three actual inbox attempts in
total. Permanent errors and exhausted retries become failed. The optional referral
promotion cannot trigger a replay of a successfully delivered primary welcome.

Telegram send timeouts can still have an ambiguous outcome. Also, a welcome image
can repeat when a long welcome is split into photo then text and only the text
fails. This update does not add per-message delivery checkpoints or claim
exactly-once Telegram delivery.

## Diagnosing a Start button with no reply

Run this in the production environment's Commands console:

```sh
php artisan fifabot:diagnose
```

The report redacts configured secrets and checks webhook health, worker probes,
queue sizes, and the last Telegram API error. Use the current report to establish
the live cause; a working admin login page does not prove the bot worker is active.

- Confirm `APP_URL` is the production HTTPS origin and the registered webhook ends
  in `/telegram/webhook`. If registration is missing or outdated, run
  `php artisan telegram:set-webhook` using that environment's configured token and
  secret.
- Confirm a running worker consumes `telegram-interactive` on the same Redis
  connection configured by `QUEUE_CONNECTION=redis`. The required worker command
  is in the table above. A worker listening only to `default` will not process
  Start updates.
- Review the latest Telegram API error and the Delivery center. Keep the scheduler
  enabled so pending inbox work is recovered after a dispatch interruption.
- Keep the configured channel ID and URL correct and the bot a channel
  administrator. The join requirement remains enforced by this update.
- After repairing the identified issue, press Start in the designated test chat
  and verify an actual welcome or channel-join reply.
