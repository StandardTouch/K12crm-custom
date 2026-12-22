# Decisions

Dated, newest last within each group. Each decision came from Hamzah unless marked otherwise.

## Product and scope

- **16 Dec 2026.** Product name: Standard Touch School CRM.
- **16 Dec 2026.** Schools live in URL subfolders (`/s/{slug}`), not subdomains, for now.
- **16 Dec 2026.** Demo schools: Al-Basma (Dubai, default demo school) and Tarbiyah al-Islamiyah (Riyadh). Real logos are in the repo under `public/brand/`.
- **16 Dec 2026.** School creation asks for the country (Saudi Arabia, UAE, Oman, other GCC). Currency, VAT and time zone follow from it.
- **16 Dec 2026.** Default theme comes from the brand colours (yellow, purple, pink, sky blue). Other colour themes come later. Brand notes: `branding.md` in the project docs.
- **16 Dec 2026.** AI summaries and replies are off by default. The AI coach and AI replies are promoted in the product, and easy to switch on per school.
- **16 Dec 2026.** OpenRouter is an option next to Claude, with a model choice per school.
- **16 Dec 2026.** Each school can load demo data for chosen sections. Demo removal keeps school setup.
- **16 Dec 2026.** Money: each country's own decimal places. VAT default comes from the country, and the school admin can change it.
- **17 Dec 2026.** Add-ons (AI sales, social media and voice, SIS) sit in the same product, each switched on per school. SIS is switched on by a super admin.

## AI sales engine

- Hermes is one shared install. Each school gets its own Hermes profile (settings, memory, sessions) and its own OpenRouter key for tracking and spend caps. The profile is created when the school is added.
- The CRM has a settings screen for the Hermes connection. HTTPS with a per-school key.
- Playbooks are approved by an admin (the admissions manager in practice).
- WhatsApp goes through Meta Cloud API first. A business solution provider (Unifonic, Twilio) can be added later.
- Mailboxes: Google Workspace, Microsoft 365 or SMTP.
- Forecast target: enrolled within 60 days. Configurable per school and explained in the UI.
- No data-residency rule for now.
- Autopilot presets (3 follow-ups, 8am to 8pm, no Friday in Saudi Arabia) are all configurable.
- One master "AI engine" switch, plus one switch per feature. All off by default.

## Integrations

- Google and Microsoft calendar apps are owned by each school (per-school credentials).
- Unifonic and WhatsApp accounts are per school: the school's own account or one we provide.
- HyperPay: no keys yet. Settings stay blank.
- ZIWO and Unifonic SMS: test credentials for now.
- Noor and Madares export formats were taken from public sources.
- ERPNext: one-way push from the CRM.
- SIS data: CSV import plus a webhook.
- Government exports are export-only.

## Build and deploy

- **16 Dec 2026.** Planning on Opus, first designs on Sonnet, coding on Haiku.
- **16 Dec 2026.** Deploy: GitHub Actions over SSH to cPanel. Tests run first, then upload and migrate.
- **18 Dec 2026.** Deploy is over SSH, not FTP. Always. FTP and the token endpoint kept failing.
- **18 Dec 2026.** The live site deploys from `main`. The old `main` is kept on the branch `demo`. Pushes to other branches do not deploy.
- **18 Dec 2026.** Once a plan is approved, code and merge to `main` without asking per PR.
- **20 Dec 2026.** No swarm (parallel agents) for coding. Swarm is allowed for testing.
- **21 Dec 2026.** Bundle related features into one PR. One merge, one deploy.
- **21 Dec 2026.** Deploy is incremental: only changed files are uploaded (PR #84).
- **21 Dec 2026.** crmst.standardtouch.com is a test site. Testing may change data there freely.
- **21 Dec 2026.** Every thread merges its own PRs to `main` without asking.
- **20 Dec 2026.** Dev panel shows on demo schools only, never on live schools.
- **20 Dec 2026.** The repo is public because Actions minutes ran out. Public repo rules apply to PR bodies.

## Alerts

- School admins and the super admin both get alerts for email, SMS and WhatsApp send failures, staff sign-in gaps of a few days, and AI not working while it is on (low credit or other errors).
- A school "not in use" alert goes to the super admin after 7 or more days.
- Individual parent-message issues do not go to the super admin.
- Plan: `docs/alerts-plan.md`.

## Parent-bookable visit slots (2026-12-22)

- Parent-bookable visit slots are calendar appointments of type tour, open day or interview with no application attached. One family per slot for now.
- The parent portal never shows an appointment title, because a booked slot's title carries a child name.

## Group reports and id checks (2026-12-22)

- Group reports cover only the schools in the current school's education group, the same filter the group dashboard uses.
- `App\Rules\SchoolExists`, `App\Rules\SchoolStaff` and `User::staffOf()` are the standard way to check a submitted id and to list staff. Do not use a raw `exists:` rule for school-owned ids.

## Process

- Questions come in one batch. While planning, ask at once. While coding, finish and save the questions for the end.
- Planning and design work goes through the threads in the project. Coding happens in Claude Code sessions on the desktop, with Remote Control from Hamzah's phone.

## Permissions hardening (2026-12-22)

- `*.view` never grants `group.view`, `sis_safeguarding.view`, `sis_clinic.view` or `sis_support.view` (`Access::NEED_TO_KNOW`). Principal and Group administrator get `sis.access`.
- Reports are split into `reports.admissions.view`, `reports.finance.view` and `reports.staff.view`. Report builder datasets, schedules, schedule downloads and the government export follow the same split.
- Only the platform creates schools. The school-side create route is gone.
- Support mode needs a reason, ends after `SUPPORT_MODE_MINUTES` (default 60), logs every write as `support.write`, and the school sees the log on its access log page.
- Two-factor sign-in stays optional (decision D1). `AUTH_REQUIRE_TWO_FACTOR=true` makes it required for the super admin and for School administrators of live schools. It is off by default.
- API keys and retention need `sis_integrations.manage`. Lowering retention needs a confirmation and is audited.
- Parent portal admissions and finance records (documents, bookings, offers, invoices, receipts, statement, re-enrolment, corrections) follow guardian custody restrictions through `ParentAccess`.
