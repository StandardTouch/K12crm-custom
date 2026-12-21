# Standard Touch School CRM: rules for Claude Code

Read this file first. Then read `docs/context/README.md`, which points to the status, decisions, deploy, desktop and integration notes.

This repository is public. Never commit passwords, API keys, tokens, SSH keys, `.env` files, or anything from the project's WHM token file. Secrets live in `.env` on the server, in GitHub Actions secrets, or in the desktop's own notes. Write only the names of secrets in docs.

## What this is

A multi-tenant school management system for school groups in the Gulf (Saudi Arabia, UAE, Oman and other GCC countries). Each school has its own data, settings and staff. Modules:

- CRM and admissions: inquiries, applications, pipeline, offers, enrolment, seats, parent portal, finance, inbox, automation, reports, AI assistant.
- SIS (student information system): a per-school add-on switched on by a super admin. Built in Phase 5.
- Platform area for the super admin (`super-admin`): create schools, support mode with audit log, CRM and SIS switches, tenant health, plans and usage.

Live test site: https://crmst.standardtouch.com (see `docs/context/deploy-and-live-site.md`).

## Stack (current, as built)

- Laravel 11 on PHP 8.2 or newer (CI uses 8.3), Inertia.js with Vue 3 in plain JavaScript (not TypeScript), Tailwind CSS.
- MySQL 8 in production and CI. Local tests may run on MariaDB, but CI uses MySQL 8, so check `only_full_group_by` issues on grouped queries (use `reorder()` before grouped counts).
- Database queue. No Redis, no Horizon. Scheduled jobs and queue workers run from cron on cPanel.
- Laravel Fortify for sign-in, two-factor (TOTP and recovery codes), password reset. Sign-in is rate limited. Idle session timeout (`SESSION_IDLE_MINUTES`).
- spatie/laravel-permission in team mode. Team = school.
- Dompdf and FPDF/FPDI for PDFs. Tests use Pest (`php artisan test`).
- The older brief in the project files (Redis, Horizon, PrimeVue, TypeScript, Sanctum) is out of date. Follow this file and the code.

## Run it locally

```
composer install
npm ci
cp .env.example .env
php artisan key:generate
php artisan migrate --seed --seeder=DemoSeeder   # optional demo data
npm run dev        # or npm run build
php artisan serve
php artisan test
```

Demo accounts and the super admin password come from the seeders and `.env`. Do not copy them into docs.

## Standing rules (from Hamzah, the product owner)

These apply to every session and thread.

1. **Models by job.** Plan on `claude-opus-5-5`. First screen designs on `claude-sonnet-5-5`. Coding, tests and everything else on `claude-haiku-5-5`. Sonnet is only for first designs. Use the full model ID.
2. **Plan first, questions now.** While writing an implementation plan, ask every question at once, with the assumed default for each. Once Hamzah approves the plan, stop asking. Code to the end and save remaining questions for the final report.
3. **Merge without asking.** Once Hamzah has approved a plan, open PRs to `main` and merge them yourself. Do not wait for per-PR approval. Merging to `main` deploys to the live test site, so keep the tests green first.
4. **Bundle related work.** One PR per related feature set, not one PR per small feature. One merge should start one deploy.
5. **Deploy only from GitHub.** The deploy runs from `main` over SSH by GitHub Actions (`.github/workflows/deploy.yml`). Do not upload by FTP, and do not deploy from a laptop or the desktop.
6. **The live test site is for testing.** crmst.standardtouch.com is a test site. Testing sessions may click buttons and change data there freely. Do not change data on a real school (there are none yet).
7. **Swarm (parallel agents).** Allowed for testing and review. Not for coding. Coding is single-threaded so changes do not collide.
8. **Dev panel.** The developer panel shows on demo schools only, never on a live school.
9. **Money.** Each currency uses its own decimal places: OMR, BHD and KWD use 3, AED, SAR and QAR use 2. VAT comes from the country and the school admin can change it. Store money as integers in minor units.
10. **Demo data.** Demo records belong only to demo schools. `demo:remove` keeps school setup. `demo:reset` reseeds the demo schools.
11. **Writing for people.** Emails, social posts, client-facing replies and documents must read like a person wrote them. No stock AI phrasing, no filler openings, no lists of three adjectives. Plain sentences.
12. **Questions.** Save questions for the end of the work, unless the work is still planning.

## Rules for the code (never break these)

- **School isolation.** Every school-owned table has `school_id` and the `BelongsToSchool` global scope. Do not call `withoutGlobalScope` outside the platform area. Every new index or show route needs a test that a user from school A gets 404 on school B data.
- **Permissions on the server.** Every protected action goes through a policy or a `Support\Access` check. Hiding a button in Vue is not a permission check. Permission names are `module.action`.
- **History.** Status changes write a history row (who, when, from, to, reason).
- **Bilingual.** No hard-coded user-facing strings. Use the translation keys in `resources/js/lang/en` and `ar`, and logical RTL classes in Tailwind. Check new screens in Arabic.
- **External services behind interfaces.** Each external service has Fake, Real and Null drivers chosen per school. Null shows "Configuration pending". Keys are blank by default, so the app runs without them.
- **Sensitive fields** (national IDs, health notes, confidential references) use the encrypted cast and need the `view_sensitive` permission.
- **AI is off by default** for each school. Admissions decisions are made by staff, never by AI or automation.
- **Idempotency.** Automated actions use an idempotency key so retries never send or charge twice.
- **Migrations.** After a migration, update `docs/data-model.md`.

## How to work

- Every feature ships with tests in the same PR. Run `php artisan test` before you open the PR. Passing tests are needed to merge.
- Keep each PR to one related set of changes. Branch names: `claude/<topic>`. Work on the branch the session names.
- Commits: short imperative subject. Attribution lines come from the session, not from this file.
- Before you finish: check for missing school scope on new queries, permission checks only in Vue, and hard-coded English strings.

## Pull requests on this repo

- The repo is public. Start the PR body with only the attribution comment the session gives you. Do not add project names, thread links or who asked for the change, unless the repo is private.
- Assign the PR to `hamzahali` and request his review after you create it. These are separate calls.
- End a PR body with the footer the session provides.
- Watch CI. If it fails for a reason you caused, fix it in the same branch. If it fails because of billing or Actions limits, say so and stop.

## Context files

`docs/context/` holds what a fresh session needs:

- `status.md`: what is built, what is open, what to check next.
- `decisions.md`: product and technical decisions, with dates.
- `deploy-and-live-site.md`: deploy path, secrets by name, cron jobs, live site.
- `desktop-and-access.md`: the Windows desktop, WHM access, remote control, what needs the desktop.
- `integrations.md`: each external service, its status and what is still needed from Hamzah.
- `phase-history.md`: what each phase built and which PRs did it.

Older planning docs live in `docs/` (phase plans, SIS design, AI sales plan, alerts plan, lead intake). Read the plan for a feature before you change it.
