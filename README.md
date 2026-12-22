# Admissions CRM: mock

A working multi-tenant K-12 admissions CRM mock (Laravel 11, Inertia, Vue 3, Tailwind, MySQL 8).

## Run it

Requirements: PHP 8.3, Composer, Node 20+, MySQL 8.

```bash
cp .env.example .env          # set DB_* to your MySQL
composer install
npm install
php artisan key:generate
php artisan migrate --seed    # creates three demo schools
npm run build                 # or: npm run dev
php artisan serve
```

Open http://127.0.0.1:8000/login and pick any demo account. Password for all demo accounts: `demo1234`.

- Staff: admissions-manager@al-basma.demo, principal@al-basma.demo, finance@al-basma.demo, reviewer@al-basma.demo (same pattern for Tarbiyah al-Islamiyah).
- Parents: parent portal at /parent/login. Demo parent emails are listed on that page.
- Public form: /s/al-basma/apply (also /s/tarbiyah-al-islamiyah/apply, /s/tarbiyah-al-islamiyah/apply).

Reset demo data at any time:

```bash
php artisan demo:reset
```

Tests:

```bash
php artisan test              # needs a MySQL database named k12crm_test (see phpunit.xml)
```

## AI

Set `ANTHROPIC_API_KEY` in `.env` to answer from the knowledge base with Claude. Without it, the assistant answers with the best matching approved entry, or hands over to staff.

## Notes

- Demo behaviour follows each school's demo flag (`schools.is_demo`), not `DEMO_MODE`. The dev panel, demo data, Fake drivers and the demo badge work only in demo schools. `DEMO_MODE=true` only lists the demo accounts on the sign-in pages, and only for demo schools.
- Colour themes are CSS variables (`resources/css/app.css`) and are set per school in Settings.
- See `docs/data-model.md` and `docs/progress.md`.
