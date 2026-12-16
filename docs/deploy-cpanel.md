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
