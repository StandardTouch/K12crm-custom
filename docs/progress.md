# Progress log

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
