# FIFABot — Operations Runbook (spec §18)

Audience: whoever operates the production deployment. Marketers never need this file.

## Broadcast stuck / recovery

Symptoms: broadcast sits in `preparing`/`sending`, counters not moving.

1. Check workers: `php artisan queue:monitor redis:telegram-broadcast` (or Laravel Cloud
   worker dashboard), then Settings → Delivery in the panel.
2. If a worker died mid-run, the remaining audience is still in PostgreSQL
   (`broadcast_recipients`). Restart the workers. `broadcasts:recover-stalled` runs every
   minute and continues the campaign; Settings → Delivery → Check and recover does it now.
   A campaign whose remaining people wait for quiet hours or tomorrow's limit is not stuck.
3. Documented residual edge (spec §7): if a worker died between Telegram accepting a
   message and the chunk counter persisting, up to one chunk may be counted as unsent or
   re-sent once on resume. `sent + blocked + failed ≤ queued` still holds.
4. A broadcast stuck in `preparing` with a dead prepare job can be cancelled from the
   panel and duplicated.

## Retrying failed queue jobs

```bash
php artisan queue:failed          # inspect
php artisan queue:retry all       # or a specific id
php artisan queue:flush           # only after triage
```

Automation step jobs and DM jobs retry themselves (tries=3, backoff). A step job that
ultimately fails skips that step for that user — enrollment state has already advanced
(at-most-once per step, documented).

## Cancelling a broadcast

Campaigns → ⋮ → Stop (allowed from scheduled/preparing/sending/paused).
Queueing stops at the next chunk boundary; messages already accepted by Telegram cannot
be recalled.

## Pausing automations

Campaigns → Automations → Pause. Enrollments freeze in place (`next_step_at` preserved,
nothing sends); Resume continues each user exactly where they stopped. Pause/resume are
audited. Overdue steps send on the first scheduler tick after resume.

## Rotating the bot token

1. Get the new token from BotFather (`/revoke` then `/token`).
2. Update `TELEGRAM_BOT_TOKEN` in the environment (Laravel Cloud env editor), redeploy /
   restart workers.
3. Re-register the webhook: `php artisan telegram:set-webhook`.
4. Consider rotating `TELEGRAM_WEBHOOK_SECRET` at the same time (same two steps).
   Nothing in the DB or panel stores either value.

## Changing the force-join channel

1. Add the bot as an **admin** of the new channel.
2. Settings → General → Telegram channel (Owner only; audited). With no channel set, people
   use the bot without joining one, and referrals are not paid.
3. Membership caches on user rows re-check within the TTL
   (`TELEGRAM_MEMBERSHIP_TTL_MINUTES`, default 60) or on the next "I've joined ✅" tap.

## Redis restart behavior

- **Queues**: pending jobs are in Redis — a restart with persistence (default compose
  volume / Laravel Cloud managed Redis) keeps them; without persistence they are lost
  and the scheduler re-materializes recurring/scheduled work on the next tick.
- **Campaign audiences and automation state**: in PostgreSQL, so nothing is lost. The
  minute-by-minute recovery commands queue the work again.
- **Rate limiter / dedupe keys**: self-healing (short TTLs).
- **Poll counts**: in PostgreSQL.

## Deploy during a broadcast

Chunk jobs are small (~25 users, seconds each). A rolling worker restart between chunks
is safe: the campaign resumes from PostgreSQL. The residual edge above applies to a worker
killed mid-chunk. For zero-doubt sends, deploy outside broadcast windows or pause the
broadcast first (panel → Pause, deploy, Resume).

## Laravel Cloud checklist

- **Postgres**: Serverless Postgres; run `php artisan migrate --force` on deploy.
- **Redis**: managed Valkey; set `REDIS_*` env; `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`.
- **Env secrets**: `TELEGRAM_BOT_TOKEN`, `TELEGRAM_WEBHOOK_SECRET`, `APP_KEY`, DB creds —
  environment manager only.
- **Workers**: four worker pools per the README table; sizes: interactive ≥1,
  broadcast 4, automation ≥1. One campaign sends in `TELEGRAM_BROADCAST_LANES` (default 4)
  parallel lanes and each lane needs a worker; with a single worker Telegram's response
  time caps the speed below the configured rate. All workers share one global rate limiter.
- **Scheduler**: enable the every-minute scheduler.
- **After first deploy**: seed (`php artisan db:seed --force`), change the owner
  password, set channel settings, run `php artisan telegram:set-webhook`.

## Health surface

Home lists what needs a person; Settings → Delivery shows waiting, delivered and failed
messages and unprocessed incoming updates. Logs are structured and secret-free; the bot
token is scrubbed from every error path.

## Daily message limit

One person receives at most 20 promotions per Addis day (campaigns and automations
together). Owners can lower it in Settings; members can lower their own with
`/frequency 1` to `/frequency 20`. Messages over the limit wait until 08:00 the next day.
Support replies and answers to what a member taps are never counted.

## Admin sign-in

Email and password, then the browser stays signed in. To require an authenticator app,
set `ADMIN_MFA=true`; admins are asked to set it up at their next sign-in. Because a
password alone opens the panel by default, use long unique passwords and remove people
who leave under Settings → Team. Signing out ends every remembered browser of that admin.

## Storage growth

`broadcast_recipients` keeps one row per person per campaign and is not pruned
automatically. Watch its size and archive old campaigns' rows when it matters.
