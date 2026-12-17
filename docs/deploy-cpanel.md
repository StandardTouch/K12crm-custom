# Deploying to cPanel with GitHub Actions

Every push to `main` runs the tests and, if they pass, uploads the app to cPanel and runs migrations.
The workflow is `.github/workflows/deploy.yml`.

## One-time setup on cPanel

1. **Enable SSH.** In cPanel, open *SSH Access* and create a key pair (or import one). Authorise the public key. Your host must allow SSH; if the SSH Access page is missing, ask the host to enable it.
2. **Create the app folder** outside `public_html`, for example `/home/<cpanel-user>/k12crm`.
3. **Point the domain at `public/`.** In *Domains* (or *Subdomains*), set the document root to `/home/<cpanel-user>/k12crm/public`.
4. **Create the server `.env`** in the app folder. Copy `.env.example` and set `APP_KEY`, `APP_URL`, the database name, user and password from *MySQL Databases*, and `DEMO_MODE`. Run `php artisan key:generate` once on the server. This file is never uploaded by the workflow.
5. **Make the storage folders writable:** `chmod -R 775 storage bootstrap/cache`.

## GitHub secrets

Add these under the repo's *Settings > Secrets and variables > Actions*:

| Secret | Example |
|---|---|
| `CPANEL_HOST` | `server123.yourhost.com` |
| `CPANEL_PORT` | `21098` (check your host; cPanel's SSH port is often not 22) |
| `CPANEL_USER` | your cPanel username |
| `CPANEL_SSH_KEY` | the full private key, including the BEGIN and END lines |
| `CPANEL_APP_PATH` | `/home/<cpanel-user>/k12crm` |
| `CPANEL_PHP_BIN` | the PHP 8.3 binary, e.g. `/opt/cpanel/ea-php83/root/usr/bin/php` (check *MultiPHP Manager* or ask the host) |

## How it runs

- **test job:** installs dependencies, builds assets, runs `php artisan test` against a MySQL 8 service. Nothing deploys if a test fails.
- **deploy job:** builds production assets, archives the app (without `.env`, `storage`, tests and git files), extracts it into `CPANEL_APP_PATH` over SSH, then runs `migrate --force` and refreshes the caches.

The upload extracts over the old files. It does not delete files removed from the repo, so a removed file stays on the server until you delete it by hand.

## Notes

- Demo data is not reseeded on deploy. To seed a demo school on the server, run `php artisan db:seed --class=DemoSeeder --force` by hand, once.
- You can also run the deploy from the *Actions* tab with *Run workflow*.

## Background work on cPanel (queues and schedule)

cPanel has no long-running worker, so two cron jobs (*Cron Jobs* in cPanel, every minute) keep the app moving:

```
* * * * * cd /home/<cpanel-user>/k12crm && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
* * * * * cd /home/<cpanel-user>/k12crm && /opt/cpanel/ea-php83/root/usr/bin/php artisan queue:work --stop-when-empty --max-time=55 >> /dev/null 2>&1
```

- `schedule:run` releases expired seat reservations daily.
- `queue:work` runs queued jobs (automation workflows when `WORKFLOWS_ASYNC=true`). The database queue needs no Redis.

## Environment to set on the server

| Variable | Default | Meaning |
|---|---|---|
| `SESSION_IDLE_MINUTES` | `30` | Staff and parents are signed out after this many idle minutes. `0` turns it off. |
| `QUEUE_CONNECTION` | `database` | Keep `database` on cPanel. |
| `WORKFLOWS_ASYNC` | `false` | Set `true` once the queue cron job is running. |
| `ANTHROPIC_API_KEY` | empty | Without it, the assistant uses the knowledge base only. |
| `ANTHROPIC_TIMEOUT` | `20` | Seconds before a Claude call gives up and the canned answer is used. |
| `OPENROUTER_API_KEY` | empty | Needed only if a school uses OpenRouter. |
| `OPENROUTER_BASE_URL` | `https://openrouter.ai/api/v1` | Leave as it is. |

AI is off for every school until its admin turns it on in *Settings > AI*. That screen also chooses the provider (Claude or OpenRouter) and the model, and has a *Test connection* button. Record text (summaries and reply drafts) goes to the provider only when the school ticks that option too.

## Deploy

The deploy job runs on pushes to `main`, `full` and `ai-enabled`. The `ai-enabled` branch deploys to crmst.standardtouch.com (folder `/home/standardtouhcrm/k12crm-ai`).

## Staff sign-in and MFA

Staff sign in at `/login`. Two-factor sign-in is switched on per user from *Security* (any signed-in user). Password reset emails use the mail settings in `.env`; with `MAIL_MAILER=log` they are written to the log only.

## Demo data

- `php artisan demo:remove` removes demo records in every school (or `--school=slug`). School setup, real staff and real records stay.
- `php artisan demo:reset` wipes the demo schools and seeds them again.
- Administrators can also remove a school's demo records from *Settings > Demo data*.
- *Settings > Demo data* loads chosen sections into a school (structure, staff, workflows, forms, finance, admissions, capacity, calendar). Sections already loaded are skipped.
- *New school* asks for the country (Saudi Arabia, UAE, Oman, or another Gulf country). The currency, VAT and time zone follow from it. Demo data can be loaded at the same time.

## Hermes (AI sales engine)
| Variable | Purpose |
| --- | --- |
| `HERMES_BASE_URL` | HTTPS address of the Hermes installation on the server. |
| `HERMES_ADMIN_KEY` | Admin key used only to create school profiles. Can also be entered per school in Settings > AI. |
| `HERMES_ROUTE_PATTERN` | Default `/p/school-{id}/v1`. |

Leave these empty and schools stay on the direct engine, with Hermes shown as "Not connected".
