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

- **22 Dec 2026.** A duplicate inquiry means the same contact and the same child. Siblings get separate inquiries and share a family.
- **22 Dec 2026.** An offer approver must not be the person who drafted it.
- **22 Dec 2026.** An expired offer closes the application (system actor) and frees the seat.
- **22 Dec 2026.** Moving an inquiry on the board follows the same rules as the status action.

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

## Staff management (2026-12-22)

- The Staff screen uses the existing `users.view` and `users.edit` permissions.
- A new school's first administrator gets an invite link instead of a temporary password.
- Invites expire after 7 days. Resend makes a new link and the old one stops working.
- Nobody can grant, remove or turn off a role holding permissions they lack.
- The last active School administrator cannot be removed or turned off.
- Super admins are left out of staff lists and counts.
- Custom roles with `inquiries.assign` receive leads.
- Deactivated officers keep their open leads.

## 2026-12-22: education groups, suspension and role home pages

- Group administrators are stored per group and mirrored as a role in each school of the group.
- Suspending a school blocks sign-in and public pages, including provider webhooks. Data is kept, nothing is deleted, and scheduled jobs still run.
- A school in a demo group must be a demo school. demo:reset refuses to run otherwise.
- A new group administrator without an account gets a set-password link. An existing account is added after the super admin confirms.
- After sign-in the order is: group overview for group administrators, admissions dashboard, finance, applications, forms, registrar, SIS, then a "no home page" notice. Adding ?admissions=1 opens the admissions dashboard for anyone with inquiries.view.

## SIS isolation and teaching permissions (2026-12-23)

- `sis_attendance.amend_own` replaces `sis_attendance.amend` for homeroom teachers. They correct only their own registers, within `sis.attendance.amend_window_days` (default 7, 0 to 60). The attendance office keeps `sis_attendance.amend`.
- `sis_grades.correct_all` (school administrators) grades every class group. Heads of department grade the class groups whose subject they head (`sis_subjects.head_user_id`, set in Setup > Structure). Nobody decides their own score correction.
- `sis_exams.approve` (Registrar, Principal, School administrator) approves imported results. Heads of department can import but not approve.
- `sis_notices.send_wide` (Registrar, School administrator) sends school, campus, grade-wide and SMS or WhatsApp notices. Teachers' notices to their own sections, class groups or students go straight through.
- `sis_families.conferences` lets a subject teacher publish their own conference slots. They see only their own slots, not letters, consents or documents.
- `sis_progression.manage` (Head of department, Registrar, School administrator) owns subject windows, requirements and prerequisites. These writes are audited.
- Digital ID verify links carry the school slug. The verifier sets the tenant from the link before the scoped lookup. Cards issued before this change stop verifying and must be reissued.

## Live school safety (2026-12-22)

- Demo behaviour follows `schools.is_demo`, not `DEMO_MODE`. `DEMO_MODE` only controls the demo sign-in lists (staff and parent), and those lists show demo-school accounts only. `is_demo` is set when a school is created on the platform. The Fake driver is refused on live schools.
- The AI endpoints for summary, draft reply, translate and form draft need the school's AI master switch. The knowledge-base assistant keeps answering in canned mode.
- Hermes is set up on the first AI switch-on, and `enabled_by` and `enabled_at` are recorded.
- The default AI spend cap is `AI_DEFAULT_SPEND_CAP_USD` (25). An empty cap means the default, and an explicit 0 means no cap.
- Public rate limits: apply 5 a minute per school and IP plus 30 an hour per IP; assistant 10 a minute per IP plus 300 an hour per school; reference and RSVP forms 10 a minute; kiosk capture 120 a minute; kiosk PIN 5 a minute and 20 an hour; student sign-in 5 a minute per account plus 20 a minute per IP. The apply form also has a honeypot field.
- The kiosk keeps queued leads on 419, 429 and server errors. Rejected leads (invalid, or the event closed) stay on the tablet for staff to download.

## School settings (2026-12-22)

- The Hermes connection is edited only in the platform area.
- Feature state on Settings > General is read-only and derived from the real settings.
- Currency changes only in support mode, and only while the school has no money rows: invoices, payments, deposits, deposit rules, credit notes, bank transactions, discount rules, SIS fee snapshots, or a non-zero amount on fee items, SIS fee verifications, re-enrolment deposits or marketing spend.
- `settings.admissions.manage` lets admissions managers edit lead distribution, away status, response rules and stages.
- `llm` and `lead_sources` are dropped from the setup wizard.

## Country rules (2026-12-23)

- `config/countries.php` is the single source for currency, VAT, weekend, phone format, ID types, documents, regulator and term preset. A school administrator overrides VAT and currency in school settings and the weekend in Settings > Response times.

## Messaging and notifications (22 Dec 2026)

- A real school with no email, WhatsApp or SMS provider gets the Null channel: the message is saved as "Not configured". Demo schools keep the fake driver.
- Every send has a purpose: conversation, transactional, automated or bulk. Automated and bulk respect opt-outs. Only conversation takes over autopilot and closes reply tasks.
- Parent-facing stages by default: Application Submitted, Documents Pending, Assessment Scheduled, Waitlisted, Payment Pending, Registration Pending and Enrolled. Schools can change them. Payment Pending and Registration Pending were added because the parent has to act (decision D3).
- Parents get an email when staff reply to their support ticket (decision D3).
- Automatic messages use the family's language.
- A lead gets one broadcast message per campaign.
- CRM bell notifications are scoped by the school of the record.

## 2026-12-22: Payments integrity

- Parents pay the next instalment when an instalment plan exists, otherwise the open balance after part payments and credit notes. The full balance is shown as information.
- Fake card pay is demo-only (driver `fake` and `is_demo`). Other schools show "Configuration pending".
- The gateway amount is recorded even when it differs from the amount asked, with a payments failure event so finance can refund an overpayment.

## 2026-12-22: Invoice ledger

- A deposit is credited as a VAT-inclusive amount that lowers subtotal and VAT in proportion.
- A refundable deposit that has been credited cannot be refunded (no reversal yet).
- A fully refunded invoice is closed (Refunded) and is not collected.
- One fee invoice and one deposit invoice per application.
- Card refunds go through the payments driver. With no driver set up the refund is refused with "Configuration pending".

## 2026-12-23: Fees and re-enrolment

- A discount marked "needs approval" needs a second person (`discounts.approve`).
- Discounts add up on the gross, never compound, and are capped at 100%.
- VAT follows the taxable flag of each line.
- The re-enrolment deposit is a non-refundable advance, credited to the fee invoice of the same student and year. VAT applies to it.
- Fee frequency is a label only.

## 2026-12-23: Parent portal accounts

- `Guardians::ensureForApplication` is the single place that creates a portal guardian from admissions. One email per family within a school.
- A new email gets no login when the family already holds a different one, or holds none but has enrolled children. Families are merged by phone number, so this stops a public inquiry from opening another family's account.
- Invite idempotency keys are `portal-invite:{guardian}:{trigger}`. Invite links are signed, tied to `portal_invited_at`, and dropped when the guardian email changes.
- Parent password reset links are per school (`/parent/s/{slug}/reset`).

## 2026-12-22: admissions workflow
- The application moves to Registration Pending only when every invoice for it is fully paid.
- Enrol is one action, and the stage menu uses it too. It walks the remaining stages with one history row each and sends the parent one message.
- Approving with open items needs an acknowledgement, recorded in history.
- Enrolling with open required checklist items needs a reason of 10 characters or more.
- Withdrawing after enrolment needs applications.approve and a reason, and frees the seat.
- Staff can mark their own appointments without calendar.edit.
- Reviewer and approver alerts are in-app only.

- 2026-12-23: Health and safeguarding narratives are encrypted at rest. Reading them stays behind the module permissions, not `view_sensitive`.

## SIS operations follow-through (2026-12-23)

- The overdue job creates the expected registers after their cut-off. It seeds no marks and assumes no absences.
- The office digest goes once a day per user, deduplicated through a `NoticeDelivery` marker.
- Behaviour points count for the student's house by default (`sis.behaviour.points_to_house`).
- Parents may cancel a conference booking until `sis.families.conference_cancel_hours` before it (default 24).
- Anyone with `sis_safety.view` may log a pickup release.
- Import undo removes only what the batch created, and keeps rows that other records reference through a foreign key.

## Platform email (2026-12-22)

- The super admin sets one SMTP server at Platform > Platform email. It sends staff invites, staff and super admin password links, "added to a school" notices and system alerts. Parent messaging still uses each school's own settings.
- Invite and password links appear on screen only for demo schools and demo groups. For live ones nobody gets the link, the super admin included; set up email and resend.
- The SMTP host must be a public address and the port 25, 465, 587 or 2525. The saved password is never sent to the browser, and must be typed again if the server, port, encryption or username changes. (Build choice, not from Hamzah.)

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

## 2026-12-22: bilingual polish

- Stored values (stages, statuses, payment methods, invoice line text, form option values) stay in English and are translated only when shown.
- On public pages the visitor's language choice beats the school default.
- Activity log lines stay in English (staff audit trail).
- label_ar, options_ar and title_ar are display only.
