# Deploy and live site

## Path to live

1. Push to a branch and open a PR to `main`.
2. CI runs `php artisan test` against MySQL 8 (`.github/workflows/tests.yml` and the test job in `deploy.yml`).
3. On merge to `main`, `.github/workflows/deploy.yml` builds production assets, hashes the files, and uploads only the changed files over SSH to cPanel.
4. The workflow then runs `migrate --force` and refreshes caches on the server.

Deploys are incremental (PR #84). The first deploy after a change of path uploads everything. A file removed from the repo stays on the server until someone deletes it by hand.

The deploy job only runs for pushes to `main`. Pushes to other branches do not deploy. Hamzah wants `main` deploys tested before merge, because each merge goes live.

## GitHub secrets (names only)

Set under the repository's Actions secrets. Values are never written in the repo or in docs.

- `CPANEL_HOST`
- `CPANEL_PORT`
- `CPANEL_USER`
- `CPANEL_SSH_KEY`
- `CPANEL_APP_PATH`
- `CPANEL_PHP_BIN`

Hamzah added all six. The app path is set by `CPANEL_APP_PATH`, so do not hard-code the folder name in the workflow.

## Server `.env`

The workflow never uploads `.env`. It lives in the app folder on the server, made from `.env.example`. Settings include the app key, `APP_URL`, database name and user, `DEMO_MODE`, the deploy secret for the migrate endpoint, and the optional service keys listed in `.env.example` and the notes below. Check `.env.example` for the current list.

Two settings came with the permissions hardening (commit 12e4ecd, branch `claude/permissions-hardening`):

- `SUPPORT_MODE_MINUTES`: how long a super admin's support mode lasts before it ends on its own. Default 60.
- `AUTH_REQUIRE_TWO_FACTOR`: off by default, so two-factor sign-in stays optional. Set it to `true` to require two-factor for the super admin and for School administrators of non-demo schools. To switch the requirement off again, set it back to `false` in the server `.env` and clear the config cache.

## cPanel cron jobs

Two jobs, every minute, set in cPanel *Cron Jobs*:

- `schedule:run`: scheduled jobs (seat reservations, forecast snapshots, reports, calendar sync, reminders).
- `queue:work --stop-when-empty --max-time=55`: the database queue. Needed for `WORKFLOWS_ASYNC=true`. Also needed for SIS year-end rollover. If the worker is down, a rollover run stays in applying; the Stop button ends it and Resume carries on.

The full lines are in `docs/deploy-cpanel.md`.

`release-expired-seats` runs school by school through `Seats::releaseExpiredForAllSchools` (same cron line, no cPanel change).

## Live sites

- **crmst.standardtouch.com:** test site. Deploys from `main`. Testing may change data. Super admin account and demo logins are in seed data and the server `.env`. Do not write them in docs.
- **Older main:** kept as branch `demo` (commit 85ec4f6).
- **Hermes install:** one shared install, separate from the CRM host. Settings are in `.env` (see integrations.md).

## Known deploy issues

- Actions can refuse the deploy job when the account's billing or minutes run out (seen on 20 December). Check the Actions tab after each merge. The repo is public now, so standard runner minutes should apply, but confirm.
- Duplicate route names once broke `route:cache` and the live deploy failed (fixed in Phase 5). Run `php artisan route:list` locally before you merge when you touch routes.
- MySQL 8 in CI enforces `only_full_group_by` for ORDER BY too. Local MariaDB does not. Test grouped queries on MySQL 8 or use `reorder()`.

## Rollback

Revert the merge commit on `main` in a new PR. Merging the revert deploys the previous code. Migrations are not reversed by a deploy. Write a down migration in the same PR when a change needs one.

## Checks after a deploy

- Open the deploy run in Actions and confirm it finished.
- Open the home page and one school page on crmst.standardtouch.com.
- If the PR changed routes, open the route that changed.
- If it changed a migration, check the affected table in the server database.
