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

## SIS isolation and teaching permissions (2026-12-23)

- `sis_attendance.amend_own` replaces `sis_attendance.amend` for homeroom teachers. They correct only their own registers, within `sis.attendance.amend_window_days` (default 7, 0 to 60). The attendance office keeps `sis_attendance.amend`.
- `sis_grades.correct_all` (school administrators) grades every class group. Heads of department grade the class groups whose subject they head (`sis_subjects.head_user_id`, set in Setup > Structure). Nobody decides their own score correction.
- `sis_exams.approve` (Registrar, Principal, School administrator) approves imported results. Heads of department can import but not approve.
- `sis_notices.send_wide` (Registrar, School administrator) sends school, campus, grade-wide and SMS or WhatsApp notices. Teachers' notices to their own sections, class groups or students go straight through.
- `sis_families.conferences` lets a subject teacher publish their own conference slots. They see only their own slots, not letters, consents or documents.
- `sis_progression.manage` (Head of department, Registrar, School administrator) owns subject windows, requirements and prerequisites. These writes are audited.
- Digital ID verify links carry the school slug. The verifier sets the tenant from the link before the scoped lookup. Cards issued before this change stop verifying and must be reissued.
- 2026-12-23: Health and safeguarding narratives are encrypted at rest. Reading them stays behind the module permissions, not `view_sensitive`.

## SIS operations follow-through (2026-12-23)

- The overdue job creates the expected registers after their cut-off. It seeds no marks and assumes no absences.
- The office digest goes once a day per user, deduplicated through a `NoticeDelivery` marker.
- Behaviour points count for the student's house by default (`sis.behaviour.points_to_house`).
- Parents may cancel a conference booking until `sis.families.conference_cancel_hours` before it (default 24).
- Anyone with `sis_safety.view` may log a pickup release.
- Import undo removes only what the batch created, and keeps rows that other records reference through a foreign key.

## 2026-12-22: Payments integrity

- Parents pay the next instalment when an instalment plan exists, otherwise the open balance after part payments and credit notes. The full balance is shown as information.
- Fake card pay is demo-only (driver `fake` and `is_demo`). Other schools show "Configuration pending".
- The gateway amount is recorded even when it differs from the amount asked, with a payments failure event so finance can refund an overpayment.

## 2026-12-23: Parent portal accounts

- `Guardians::ensureForApplication` is the single place that creates a portal guardian from admissions. One email per family within a school.
- A new email gets no login when the family already holds a different one, or holds none but has enrolled children. Families are merged by phone number, so this stops a public inquiry from opening another family's account.
- Invite idempotency keys are `portal-invite:{guardian}:{trigger}`. Invite links are signed, tied to `portal_invited_at`, and dropped when the guardian email changes.
- Parent password reset links are per school (`/parent/s/{slug}/reset`).

## 2026-12-22: SIS handoff, setup and year lifecycle

- `applications.academic_year` is the start year of the school year. The handoff enrols into the matching active or draft SIS year.
- The handoff enrolment starts on the later of the handoff date and the year start.
- Identity answers from the application form are copied only into blank student fields.
- A section placement must match the enrolment's grade, campus and year. Placing over capacity needs a reason.
- Year-end rollover runs in queued chunks of 25 and can be stopped and resumed.
- A grading period can be unlocked by the School administrator and Principal, with a reason.
