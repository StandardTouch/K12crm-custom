# Phase 2 and Phase 3 implementation plan

Status: draft, 18 Dec 2026. Planned on Opus. Coding runs on Haiku, first screen designs on Sonnet.
Source: requirements.md section 36, plan.md "Path from demo to MVP". This plan refines plan.md; it does not replace it.

Update 18 Dec 2026 (Hamzah: "go ahead with 2 and 3, including the AI sales engine and social media add-on"):
- All 13 planning questions go with the defaults marked **[assumed]** below.
- The social media and voice intake add-on is unpaused and built in this run, from docs/lead-intake-plan.md (now on main with its first designs). Meta and Google lead ads are included. See section 5.
- Gaps in the AI sales engine (docs/ai-sales-plan.md) are finished here too. See section 6.

Each **[assumed]** default is cheap to change later because every provider sits behind a driver.

## 1. Ground rules for every feature

- **Tenancy:** every new table has `school_id` and uses the `BelongsToSchool` trait. Every new test file includes one cross-school isolation check.
- **Permissions:** new permissions are added to `Access::allPermissions()` and to the role map, and checked on the server in each controller action.
- **Drivers:** every outside provider goes through an interface with a `Fake` driver (default) and a `Null` driver. Settings > Integrations shows a status badge for each one (Not connected, Fake, Connected, Error) and a "Test connection" button. Secrets are stored in `integration_settings.config` with Laravel's encrypted cast.
- **Webhooks:** one route `POST /hooks/{provider}/{school:slug}`. Each provider verifies its signature, writes the raw body to `webhook_events` (unique on provider + external id, so a repeat is ignored), then a queued job processes it.
- **Queue and schedule:** database queue (cPanel has no Redis). New scheduled commands go in `routes/console.php` and are listed in docs/deploy-cpanel.md.
- **Arabic:** every new screen gets keys in `resources/js/lang/en|ar` and logical RTL classes, and is checked at 390 px wide.
- **Demo data:** each feature adds a section to `DemoData` so "Load demo data" and `demo:remove` cover it.
- **Delivery:** one PR per feature into `main`, merged after tests pass. Each merge deploys to crmst.standardtouch.com over SSH through GitHub Actions. The locked menu items (Re-enrolment, Support, Alumni, Voice AI) are switched on when their feature lands.
- **Tests:** Pest feature tests per feature: happy path, permission refusal, school isolation, and idempotency for anything a webhook or the scheduler touches.

## 2. Shared foundations (build first)

| Piece | What | Files |
|---|---|---|
| Integration registry | One list of services (whatsapp, sms, email, ivr, voice_ai, payments, erpnext, sis, government) with drivers, config fields, and status. Settings > Integrations reads from it instead of a hard-coded list. | `app/Integrations/Registry.php`, `SettingsController@integration`, `Settings/Integrations.vue` |
| Webhook intake | `webhook_events` table (school_id, provider, external_id, payload json, status, attempts, error). `WebhookController` + `ProcessWebhook` job + retry button. | migration, `app/Http/Controllers/WebhookController.php`, `app/Jobs/ProcessWebhook.php` |
| Notifications | `notifications` table (Laravel database notifications) and a bell in the header. Replaces "Manager notified" log lines. | `app/Notifications/*`, `AppLayout.vue` |
| Templates | `message_templates` table: channel, key, language, subject, body, variables, provider status (for WhatsApp approval). One renderer used by email, SMS, WhatsApp, offers and surveys. | `app/Services/Templates.php`, `Settings/Templates.vue` |
| PDF | `barryvdh/laravel-dompdf` with an Arabic font (Noto Naskh Arabic) for offers, receipts, statements. | `resources/views/pdf/*` |

## 3. Phase 2

### 2.1 WhatsApp Business (Meta Cloud API)
Built already: `MetaCloudWhatsApp` driver, inbox, autopilot send policy.
Build:
1. Webhook `/hooks/meta-whatsapp/{school}`: GET verify token, POST with `X-Hub-Signature-256` check against the app secret.
2. Inbound text, image and document messages create `messages` rows, match the guardian by phone (E.164), or create a silent inquiry with source `whatsapp`.
3. Status callbacks (sent, delivered, read, failed) update `messages.status` by `provider_message_id` (new column).
4. 24-hour window: outside it, only approved templates can be sent. The inbox composer switches to a template picker and says why.
5. Template sync: pull templates and approval status from the Graph API into `message_templates`.
6. Media: download to `storage/app/private/whatsapp/{school}`; link to the inquiry's documents if the parent sends a file.
Tests: signature refusal, repeat webhook ignored, window rule, unknown number creates one inquiry.

### 2.2 SMS
Driver interface `SmsDriver` with Fake, Unifonic **[assumed]**, Twilio.
Build: send through `Messaging`, delivery report webhook, sender ID per school, OTP for parent sign-in (optional per school, 6 digits, 5-minute expiry, 5 tries), SMS templates in the templates screen, character and segment counter in the composer (Arabic is UCS-2, 70 per segment).
Tests: OTP expiry and lockout, delivery report updates status.

### 2.3 IVR and telephony
Driver `TelephonyDriver` with Fake and ZIWO **[assumed]**.
Build: call webhook (ringing, answered, missed, ended, recording ready) writes to `calls` (new columns: provider_call_id, direction, agent_id, duration_s, recording_path, ivr_path). Caller match by phone; missed call creates a callback task (already there, now from the webhook). Click-to-call button on inquiry and family pages calls the provider's API. IVR menu settings screen stores the menu (language, departments) and pushes it if the provider supports it, otherwise shows it as reference. Recording player on the timeline, with permission `calls.listen`.
Tests: missed call creates one task on repeat webhook, recording access refused without permission.

### 2.4 Workflow automation v2
Built: 6 triggers, 6 actions, idempotent runs.
Build:
1. Steps model: `workflows.steps` json with step types `action`, `wait` (hours or days, or until a date field), `condition` (field, operator, value, then yes/no branches).
2. `workflow_runs` gains `current_step`, `resume_at`, `status` (Running, Waiting, Done, Failed, Stopped). A scheduled command `workflows:resume` every minute picks up due runs.
3. New triggers: stage changed to X, document rejected, offer expiring in N days, invoice overdue, ticket SLA breached, no reply in N days. New actions: send template, add tag, change stage (allowed transitions only), notify user or role, create ticket, webhook out.
4. Stop rules: a run stops when the parent replies, opts out, or the record is closed.
5. Builder screen: vertical list of steps with add, move, delete; branch shown as two indented lists. "Test on a sample record" runs in dry-run mode and shows what would happen.
6. Drip sequences are workflows with waits; seed three (new inquiry nurture, tour no-show, offer chase).
Tests: wait resumes once, branch picks the right path, reply stops the run, dry run sends nothing.

### 2.5 Lead scoring
Build: `score_rules` table (school_id, field or event, operator, value, points, active). Default rules match today's hard-coded scores. Events: inbound reply, tour booked, tour attended, application started, document uploaded, no contact 14 days (negative). `Inquiries::score()` reads the rules; `LeadScored` recalculates on each event and writes `score_history`. Settings > Lead scoring screen with a live preview on 10 recent inquiries. Priority bands (Hot, Warm, Cold) configurable.
Tests: rules change the score, history row per change, isolation.

### 2.6 Assessment management
Built: reviewers, scores, decision.
Build: `rubrics` table (name, grade range, criteria json with weight and max), pick rubric per grade; assessment slots with capacity in the calendar (type `assessment`); panel view showing all reviewer scores side by side with the weighted total; pass mark per rubric; result notice to parent by template; reschedule and no-show handling.
Tests: weighted total, reviewer sees only assigned applications, pass mark drives the recommendation.

### 2.7 Admission offers
Build: offer templates (ar/en) using the template renderer, with merge fields (student, grade, campus, fees, deposit, expiry); bilingual PDF letter; e-acceptance in the portal records IP and time; `offers:expire` daily marks expired, releases the seat reservation and fires the trigger; reminder 3 days and 1 day before expiry; conditional offers (conditions list that staff tick off before enrolment).
Tests: expiry releases the seat once, PDF renders Arabic, conditions block enrolment.

### 2.8 Fee management
Build: `fee_structures` (academic year, grade, items, due schedule); discounts (`discount_rules`: sibling by child order, staff, scholarship code, percentage or fixed, approval needed above a limit); instalment plans (`installment_plans` with due dates and amounts, invoice lines per instalment); overdue reminders by workflow trigger; family statement PDF; credit notes instead of edits on issued invoices. VAT and currency decimals already handled.
Tests: sibling discount applies to the second child, instalments add up to the total to the minor unit, credit note keeps the audit trail.

### 2.9 Payment integration
Driver `PaymentGateway` with Fake (current checkout), HyperPay **[assumed]** (mada, Visa, Mastercard, Apple Pay), and room for Checkout.com, Telr, PayTabs.
Build: hosted checkout redirect, server-side status check on return (never trust the return URL alone), webhook with signature check, `payments.gateway_ref` unique, partial and instalment payments, refunds through the API with permission `payments.refund`, daily reconciliation command that compares gateway settlements with payments and lists mismatches.
Tests: duplicate webhook records one payment, a failed status never marks paid, refund over the paid amount refused.

### 2.10 Marketing campaigns
Built: `marketing_campaigns` table, cost per inquiry report.
Build: Marketing menu with campaign list and detail (name, channel, dates, budget, spend entries, UTM codes), UTM link builder, UTM and referrer capture on the public form (stored on the inquiry with first and last touch), audiences (saved filters over inquiries and families, honouring opt-outs), broadcasts by email, WhatsApp template or SMS to an audience with a send-time limit and an unsubscribe link, results (sent, delivered, read, replied, inquiries, applications, enrolments, cost per each).
Tests: opted-out guardians excluded, UTM stored, broadcast idempotent per recipient.

### 2.11 Advanced reporting
Build: report builder (pick a dataset: inquiries, applications, payments, tickets, calls, messages; pick columns, filters, group by, totals; chart type); saved reports shared by role; scheduled email of a saved report (daily, weekly, monthly) as Excel or PDF (`maatwebsite/excel`); export permission checked; every export logged.
Tests: builder only allows whitelisted columns, saved report respects the viewer's school and campus scope.

### 2.12 Re-enrolment
Build: `reenrolment_cycles` (year, open and close dates, deposit amount, deposit optional **[assumed]**), `reenrolment_records` per current student (status: Not sent, Sent, Opened, Confirmed, Not returning, Undecided; reason if leaving). Staff board by grade with bulk send; parent portal card "Confirm next year" with intent, transport, updates to contact details; deposit invoice on confirm (credited against next year's fees); reminders by workflow; leavers flow into Alumni (3.9) and free seats into the seat grid and capacity forecast.
Tests: confirm creates one deposit invoice, not returning releases next year's seat, parent can only act on own children.

### 2.13 Parent support tickets
Build: `tickets` (ref TKT-YY-NNNNNN, category, priority, status, assignee, family, SLA due, first response at, resolved at), `ticket_messages`. Created from the portal, the inbox (convert message to ticket), email in and WhatsApp. SLA from priority with working hours and weekend per country (Fri–Sat in Saudi, Sat–Sun in UAE) **[assumed: 4h urgent, 24h normal, 72h low]**. Breach fires a trigger and notifies the manager. On resolve, a satisfaction survey (1–5 and comment) goes out by the parent's channel; results on a support report. Canned replies from templates.
Tests: SLA skips weekends, breach fires once, parent sees only own tickets, survey answered once.

### Phase 2 order
Foundations → 2.4 Automation v2 → 2.5 Scoring → 2.13 Tickets → 2.12 Re-enrolment → 2.8 Fees → 2.9 Payments → 2.7 Offers → 2.6 Assessments → 2.1 WhatsApp → 2.2 SMS → 2.3 IVR → 2.10 Marketing → 2.11 Reporting.
The order puts things that work without outside accounts first, so each merge is usable on the live site straight away.

## 4. Phase 3

### 3.1 AI admissions assistant on WhatsApp
Reuse the website assistant and the AI sales engine (`AiGateway`, knowledge base, handover words, send policy). Inbound WhatsApp from a parent with no human owner gets an AI answer if the school switched it on; handover when confidence is low, on handover words, or when the parent asks for a person. Every AI reply is labelled in the inbox and logged in `ai_actions`. Off by default.

### 3.2 AI call summaries
When a recording is ready (2.3), a queued job sends it to a transcription driver (Fake, OpenAI Whisper or a provider's own transcript), then `AiGateway` writes a summary, sentiment, and suggested next step to the inquiry timeline. Staff can edit or delete it. Off by default, separate switch.

### 3.3 AI voice assistant
Driver `VoiceAgent` with Fake and Vapi **[assumed]**. The agent answers after-hours or overflow calls in Arabic or English, uses the knowledge base, can book a tour slot through a signed tool endpoint, and posts the transcript and outcome to `calls`. Settings: hours, languages, greeting, transfer number, max call length. The current locked page becomes the settings and call list.

### 3.4 AI reporting (questions in plain words)
The model gets the report builder's dataset schema (not raw SQL) and returns a builder definition (dataset, columns, filters, group by). The app validates it against the whitelist and runs it like any saved report, so school scope and permissions always apply. Shows the definition so staff can save or adjust it.

### 3.5 Multi-school group dashboard
For Group administrator: schools side by side (inquiries, conversion, enrolments, seat use, revenue, overdue, SLA), trends, drill-down that switches into the school. Queries run per school with the tenant scope and are cached for 10 minutes. Group reports in the report builder with a "group" scope.

### 3.6 ERPNext integration
Driver over the ERPNext REST API (API key and secret per school). One way, CRM → ERPNext **[assumed]**: Customer (family), Student, Sales Invoice, Payment Entry. Mapping screen for fee items to ERPNext items and companies. Sync on enrol, invoice issue and payment, through the queue with retry and a sync log (reuse `sis_sync_logs`, renamed `sync_logs` with a target column). Manual "resync" per record.

### 3.7 SIS integrations
`SisDriver` with Fake, CSV export (always available), generic webhook (JSON to a URL with HMAC), and later named drivers (iSAMS, PowerSchool) **[assumed]**. Field mapping per school. Same sync log and retry as 3.6.

### 3.8 Authorised government integrations
No live API unless an approved interface exists **[assumed]**. Build export files for Noor (KSA) and KHDA/Madares (UAE) in the formats schools upload today, a checklist per student of required documents, and status fields with dates. The integration card says "Export only" clearly.

### 3.9 Alumni management
`alumni` records created from leavers and graduates (from re-enrolment and student status), with year, last grade, contact consent, university, job. Alumni list with search and tags; events with invitations and attendance (reuse appointments); simple giving records (pledge, amount, date, campaign, no payments) **[assumed]**; updates through a portal link the alumnus can open with a one-time code.

### 3.10 Advanced marketing attribution
Touch points table (`touchpoints`: inquiry, source, medium, campaign, at) from UTM, referrer, inbound channel and campaign broadcasts. Models: first touch, last touch, linear, position-based (40/20/40). Report: inquiries, applications, enrolments and revenue by channel and campaign, with cost per enrolment per model.

### 3.11 Advanced capacity forecasting
Per campus, grade and year: current enrolled + expected progression (retention rate from re-enrolment history, default 90%) + pipeline weighted by stage conversion rates (from history, default table) − known leavers. Forecast for next year and the year after, with a range. Seats screen gets a forecast tab; warnings when a grade is expected over or under capacity. `forecast:capacity` runs nightly.

### Phase 3 order
3.5 Group dashboard → 3.11 Capacity forecasting → 3.10 Attribution → 3.9 Alumni → 3.4 AI reporting → 3.6 ERPNext → 3.7 SIS → 3.8 Government exports → 3.2 Call summaries → 3.1 WhatsApp assistant → 3.3 Voice assistant.

## 5. Social media and voice intake add-on

Full spec: docs/lead-intake-plan.md. Built in its own order (import first, then forms, then messaging and AI), in PRs after the Phase 2 foundations, because it reuses webhook intake, templates and telephony.

Defaults for its six open questions:
1. Telephony: one provider-neutral interface shared with 2.3; ZIWO first, Unifonic voice second.
2. No automatic acknowledgement for imports. Live forms only when the form captured consent and the school turns it on.
3. One StandardTouch Meta app for all schools (one app review), each school connects its own pages and numbers.
4. Call recordings and transcripts off by default per school, switched on by the school admin.
5. Raw payloads and uploaded files purged after 90 days; answers and evidence references kept.
6. No existing Snapchat or TikTok CRM integrations assumed; the "slot taken" path (Ads Manager export upload) is still built.

Connectors: Meta Lead Ads (Facebook and Instagram), Google Ads lead form webhook, Snapchat and TikTok instant forms, Messenger, Instagram Direct, TikTok messaging, Excel/CSV import, telephony. All create leads silently and never merge two children under one guardian.

## 6. AI sales engine gaps

- Unifonic and Twilio WhatsApp drivers to replace `BspStub`.
- Mailbox drivers: finish send and inbound sync for Google Workspace (Gmail API), Microsoft 365 (Graph) and SMTP/IMAP, with OAuth connect buttons.
- Playbook editor screen (list, edit, submit, approve) on the existing model and endpoint.
- Hermes: live connection check and clear errors on the settings screen; provisioning retries from the screen.
- Browser checks of the AI screens at 390 px and in Arabic.

## 7. New permissions

`tickets.view|create|edit|assign`, `reenrolment.view|edit`, `marketing.send`, `calls.listen`, `fees.discount_approve`, `alumni.view|edit`, `integrations.manage`, `reports.build`, `reports.schedule`, `group.view`.
Role defaults: Support agent gets tickets; Finance officer gets fees and discounts; Marketing manager gets marketing.send and attribution; Admissions manager gets re-enrolment and tickets; Group administrator gets group.view.

## 8. New tables (summary)

webhook_events, message_templates, score_rules, score_history, rubrics, fee_structures, discount_rules, installment_plans, credit_notes, payment_gateway_events, audiences, broadcasts, broadcast_recipients, saved_reports, report_schedules, reenrolment_cycles, reenrolment_records, tickets, ticket_messages, ticket_surveys, alumni, alumni_gifts, touchpoints, capacity_forecasts, sync_logs (renamed from sis_sync_logs). Column additions: messages.provider_message_id, calls (provider fields), workflow_runs (step state), inquiries (first and last touch).

## 9. What needs real accounts from Hamzah

| Feature | Needed |
|---|---|
| WhatsApp | Meta app ID and secret, phone number ID, permanent token, verify token |
| SMS | Provider account and sender ID |
| IVR | Provider account, API key, numbers |
| Payments | Gateway merchant account (test and live keys), mada enabled |
| ERPNext | URL, API key and secret, company name |
| Voice AI | Provider account and a phone number |
| Email (already built) | Google Workspace, Microsoft 365 or SMTP details |

Until then each runs on the Fake driver and the card says "Not connected".

## 10. Done means

Section 37 of requirements.md for each feature: actions work, forms validate, permissions enforced, school data isolated, history traceable, payment status verifiable, integration status shown. Tests pass in CI, the feature is live on crmst.standardtouch.com, and docs/progress.md is updated.
