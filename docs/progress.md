# Progress log

## Dec 16, 2026: full build (branch full)

Done:
- Fortify staff sign-in with TOTP two-factor and recovery codes, password reset, password confirmation, and a Security page. Sign-in is rate limited (5 a minute per email and IP). Self-registration is off.
- Idle session timeout for staff and parents (`SESSION_IDLE_MINUTES`, default 30).
- Staff pages also under `/s/{school}`. A user who is not in the school gets 404. Root staff pages use the session school, as before.
- Parent sign-in throttled the same way. Activity and message authors come from the staff guard only.
- Database queue. Automation workflows can run in the queue (`WORKFLOWS_ASYNC`) with idempotent runs.
- Calendar on FullCalendar: week, month and list views, drag or resize to reschedule (same clash check as booking), click to set status, select a slot to book.
- Demo data: `demo:remove` (command and Settings button) removes demo records and keeps school setup. `demo:reset` reseeds the demo schools. Settings > Demo data loads chosen sections into a school.
- Money: each currency has its own decimal places (OMR, BHD, KWD use 3; AED, SAR, QAR use 2). Formatting and amount entry follow it.
- New school: VAT defaults per country (Saudi 15%, UAE 5%, Oman 5%, Bahrain 10%, Kuwait and Qatar 0%) with a typed override, and a currency override.
- New school: asks for the country (Saudi Arabia, UAE, Oman or another Gulf country) and sets currency, VAT and time zone from it. Creator becomes School administrator.
- Deploy runs from `main` and `full`.
- Claude for the assistant, summaries and reply drafts. Each call has a timeout and falls back to the knowledge base or canned text. AI is off per school by default. Each school chooses on/off, Claude or OpenRouter, and the model, in Settings > AI, and can test the connection. Record text is sent only when the school ticks that option too.
- Arabic pass on the screens: keys in `resources/js/lang/en|ar`, logical RTL classes.
- Theme key renamed to `standard` (default brand colours from the logo). The school name is Standard Touch School CRM.
- Tests: 45 passing (was 27).

Not done or partial:
- Redis and Horizon (not needed on cPanel; database queue used).
- Playwright end-to-end tests.
- TypeScript (the screens stay in plain JS).
- Sensitive-field access logging is still not wired.
- Arabic for server-side data labels (statuses stored in the database) shows the English stored value unless a key exists.
- Local test database is MariaDB 10.11 (CI runs MySQL 8 on the runner).

Next:
- Confirm the demo school that opens first (Al-Basma is the default in the seeder).
- Real school logos (Al-Basma and Tarbiyah al-Islamiyah) from Hamzah.
- Deploy: set the six secrets and SSH, then add the cron jobs in docs/deploy-cpanel.md.

---

## Dec 16, 2026: mock build (one session)

Done:
- Laravel 11, Inertia and Vue 3, Tailwind, MySQL 8, spatie permissions in team mode, Pest.
- Multi-tenancy: BelongsToSchool scope, lazy tenant resolution, public school URLs by slug.
- Roles and permission matrix (10 roles + group admin), server-side checks on every protected action.
- Inquiries: list with filters, new inquiry wizard (skip optional steps), detail with timeline, tasks, AI summary and draft, siblings, convert to application. Public web form and assistant widget.
- Applications: pipeline board with drag, allowed transitions, history, approvals with permission, documents verify/reject, reviews, checklist, decision panel, offers (draft, approve, send), enrolment with SIS log.
- Form builder per role: steps, fields, conditions, private fields, skip on optional steps, templates, draft from a plain-language request, publish with versioning.
- Parent portal (mobile first): login, children, application wizard with save draft and submit, documents upload, visit booking, offers accept or decline, fake checkout, messages. Ownership checks on every parent route.
- Seats: grid by grade and campus, capacity, reservations, expiry, waitlist.
- Calendar, finance (fees, invoices with VAT, manual and fake card payments, refunds), inbox with fake WhatsApp, SMS and email, dev panel (WhatsApp in, missed call, ad lead).
- Automation: four seeded workflows, idempotent runs.
- AI: knowledge-base answers (Claude when ANTHROPIC_API_KEY is set, canned otherwise), summaries, reply drafts, translation stand-in, next steps, form drafting.
- Reports: eight reports with CSV export (UTF-8 BOM for Arabic).
- Settings: setup wizard with skip, colour themes (Standard Touch default, Ocean, Forest, Slate), integrations with status badges, knowledge base, feature flags.
- Demo: three schools, 210 inquiries, 72 applications, 28 staff, 44 students, `php artisan demo:reset`.
- Tests: 27 Pest tests passing (isolation, permissions, parent isolation, stage rules, seats, payments and refunds, workflow idempotency, duplicates, AI, demo journey, smoke).

Not in the mock (shell or simplified): Fortify (MFA, password reset, session timeout), Redis and Horizon, FullCalendar, PrimeVue, TypeScript, full Arabic translation (navigation and some labels only), Playwright, sensitive-field access logs, custom report builder, real drivers.

Next:
- Decide on the logo (see the question in the chat), product name, subdomains, and which demo school opens first.
- Replace the simple login with Fortify, and add MFA and session timeout.
- Translate all screens to Arabic, and check every screen at 390 px.
