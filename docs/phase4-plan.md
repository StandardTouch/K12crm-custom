# Phase 4 implementation plan

Status: draft, 19 Dec 2026. Planned on Opus, coded on Haiku (claude-haiku-5-5).
Scope: the 48 items tagged "Coming" in the Alpheya client feature list (client-feature-list/Standard-Touch-School-CRM-Feature-List-Alpheya.pdf).
Base: main at 9b0479c (Phase 2 and 3 partly merged). This plan sits on top of docs/phase2-3-plan.md and follows its ground rules (section 1 there): school_id + BelongsToSchool on every table, permissions checked on the server, drivers with Fake and Null, Arabic keys and 390 px check on every screen, a DemoData section per feature, Pest tests with an isolation check in every file.

Defaults marked **[assumed]** are used unless Hamzah says otherwise.

## 0. What main already has, and what the Phase 2/3 thread still owns

Checked on main (9b0479c):

| Item | Already there | Gap Phase 4 fills |
|---|---|---|
| Lost reasons | Free text `inquiries.lost_reason` | Fixed list per school, required on close, report |
| Automatic distribution | `Assignment` round-robin, campus first, least workload | Rules by campus, language, grade; weights; pause officer |
| Response time | `inquiries.first_response_at` column | Fill it on first outbound, report by officer and source |
| Section capacity | Seats per campus, grade, year | Sections under a grade |
| Deposit | Re-enrolment deposit only | Deposit invoice on offer confirmation, credited later |
| Password recovery | Staff only (Fortify) | Parent guard reset |
| Attribution | first, last, linear, position models in `Attribution` | Model picker in the report, per-campaign credit table |
| Audiences | Broadcast by lead source | Saved filters reused by broadcasts |
| Sensitive fields | `students.view_sensitive` permission, form fields flagged sensitive | Access log of who opened them |
| Document expiry | `documents.expires_at`, `document_types.requires_expiry` | Reminders and an expiry board |
| Workflow | Actions and wait steps, resume, stop on reply | Condition step, dry run (see below) |
| Telephony | ZIWO events into `calls`, `recording_path` | Click to call, recording player, IVR menu |

Split agreed with the "Plan and build Phase 2 and Phase 3" thread on 19 Dec:
- **Phase 2/3 keeps:** AI call summaries, playbook editor, AI report box, HyperPay on the invoice pay page, Snapchat and TikTok lead connectors, .xlsx import. Phase 4 does not build these; it checks them against the client wording once merged and only fills gaps.
- **Phase 4 builds:** Arabic and English message templates, workflow branching and test on a sample record, Messenger chat leads (lead ads already covers Messenger and Instagram forms), credit notes, AI WhatsApp replies, AI voice assistant, Unifonic and Twilio WhatsApp drivers. The Unifonic SMS and HyperPay checkout drivers already on main are reused.

## 1. Shared foundations (first PR)

- **PDF:** add `barryvdh/laravel-dompdf` with Noto Naskh Arabic, a `Pdf` service and a base Blade layout with the school logo and "Powered by StandardTouch". Used by receipts, statements, application export, offer letters.
- **Lookup lists:** one `lookup_values` table (school_id, list, key, label_en, label_ar, sort, active). Lists: lost_reason, curriculum, ticket_category, gift_type, escalation_reason. Settings > Lists screen to edit them.
- **Labels for stored data:** a `Labels` helper that maps stored keys (stages, statuses, sources, channels) to `lang/ar/data.php` and `lang/en/data.php`. Inertia shares the map; a Vue `t('data.status.'+value)` helper shows them. School-defined values use label_ar from `lookup_values` or the stage table. This is item 48 and every later PR uses it.
- **Notifications:** reuse the database notifications bell from Phase 2/3 if merged; otherwise add it here.

## 2. Features

### P4.1 Setup and security
1. **Curriculum rules.** `curricula` (school_id, key: british, american, ib, cbse, saudi, uae_moe, other; grade names per curriculum; age cut-off date; academic year start month). Campus picks one or more curricula; grades link to a curriculum. Age check on the inquiry and application uses the cut-off date of the chosen curriculum **[assumed]**. Seeded presets for each curriculum, editable.
2. **Custom roles.** Settings > Roles: list, create, copy a role. Permission matrix: rows are modules, columns are the actions from `Access::allPermissions()`, tick boxes. Stored as spatie roles with team = school. Built-in roles stay read-only but can be copied. A school admin can't grant a permission they don't hold. Audit row on every change.
3. **Access log for sensitive fields.** Sensitive values (national ID, passport, health notes, any form field marked sensitive) are masked by default; "Show" calls `POST /sensitive/{type}/{id}/{field}`, which checks `students.view_sensitive`, writes `sensitive_access_logs` (user, record, field, ip, at) and returns the value. Settings > Security > Access log with filters and CSV export. Exports that include sensitive columns also log.

### P4.2 Inquiries and leads
1. **Duplicate merging.** Duplicate finder (same phone, email or national ID within the school) lists pairs. An admissions manager approves a merge: pick the winner field by field; children, activities, messages, documents, tasks, touchpoints move to the winner; the loser is kept as `merged_into_id` with status Merged, never deleted. Undo within 7 days **[assumed]**. Two different children under one guardian are never merged (same rule as lead intake).
2. **Automatic distribution.** `assignment_rules` (priority, match: campus, language, grade, source; target: officer list or team; method: round-robin or least open). Officers can be marked away. Falls back to today's logic. Runs on every new inquiry including silent imports.
3. **Lost reasons.** Lookup list (fees, location, no seats, chose another school, no response, curriculum, other). Required when status is Lost or Closed; "other" asks for a note. Report: lost by reason, campus, source, officer.
4. **Messenger chat leads.** Messenger chat (direct messages) connector on the existing Meta app and webhook, same silent intake.
5. **Exhibition and open-day capture.** `/s/{slug}/event/{code}` kiosk form, installable as a PWA. Saves to IndexedDB when offline and syncs when back online, with a counter of unsent leads. Each lead is tagged with the event (a marketing campaign of type event). Staff pick the event and lock the tablet to it with a PIN **[assumed]**.
6. **Overdue alerts and escalation.** Per school: first reply due in N working hours (default 4), follow-up due in N days (default 2), escalate to the admissions manager after N hours overdue (default 24). Working hours and weekend from the country (Fri-Sat for KSA and UAE **[assumed]**). Scheduled `inquiries:overdue` every 15 minutes notifies once per breach. Overdue badge on lists.
7. **Response time tracking.** Fill `first_response_at` on the first outbound message, call or logged contact. Report: median and 90th percentile time to first reply by officer, source, campus, week, in working hours.
8. **Returning family recognition.** On new inquiry or parent sign-up, match phone, email or national ID against guardians, alumni and past families. Show a banner ("Returning family: 2 siblings enrolled, 1 alumnus") with a link, link the inquiry to the family, and score it via a scoring rule.

### P4.3 Applications and documents
1. **Correction requests.** Staff pick fields and documents and write a note; the application moves to "Correction requested" (new stage between Submitted and Under Review). The parent portal unlocks only those fields, shows the note, and resubmits. History keeps both versions.
2. **Custom admission stages per school.** `admission_stages` (school_id, key, label_en, label_ar, sort, colour, is_system, active) and `stage_transitions`. Seeded from today's `Application::STAGES` and `TRANSITIONS`. Schools rename and add stages and edit allowed moves; system stages (Submitted, Approved, Offer Sent, Enrolled, etc.) can be renamed but not removed, because seats, offers and finance hang on them. Pipeline, reports, workflows and scoring read the table.
3. **Document expiry reminders.** Expiry board (expires in 30, 60, 90 days or expired). Scheduled daily `documents:expiry` sends a reminder 60 and 14 days before **[assumed]**, through the template renderer, once per document per window.
4. **Preview and bulk download.** Inline preview for PDF and images in a side panel (signed temporary URLs). Bulk download: one application, or a filtered list, as a ZIP built in a queued job, link in the notification bell, expires in 24 hours.
5. **Confidential references.** Staff request a reference from a referee (name, email, school). The referee gets a signed link with no login, fills a short form (configurable questions) and can upload a letter. Stored as a document with `confidential = true`; only `documents.view_confidential` can open it; parents never see it. Reminder after 5 days, link expires after 21 days **[assumed]**.
6. **Application PDF export.** One PDF: cover sheet, all answers, then each PDF or image document appended in order. Sensitive fields masked unless the user has the permission (logged). Queued, delivered by link.

### P4.4 Seats, assessments, offers
1. **Section capacity.** `sections` (campus, grade, year, name, max seats, teacher optional). Grade capacity becomes the sum of its sections when sections exist, otherwise unchanged. Placement on enrolment, with a seat board per section.
2. **Configurable assessment forms.** Reuse the form builder with audience `assessment`. Each rubric can attach a questionnaire; reviewers fill it in the panel view; answers feed the weighted total where a question is scored.
3. **Appointment reminders.** Scheduled `appointments:remind` sends 24 hours and 2 hours before **[assumed]** by WhatsApp, SMS or email (per family preference), with an .ics attachment on email and a reschedule link. Once per appointment per window.
4. **Conditional offers.** `offer_conditions` (offer, text_en, text_ar, due date, met_at, met_by, evidence document). Offer letter lists them. Enrolment is blocked until all are ticked (or a manager overrides with a reason, logged).
5. **Deposit on confirmation.** When the parent accepts an offer, create one deposit invoice (amount per grade or flat per school; refundable flag) **[assumed]**. When the first fee invoice is issued, the deposit shows as a credit line. Re-enrolment already does this for returning students and keeps its own logic.

### P4.5 Parent portal and finance
1. **Parent password recovery.** Password broker for the parent guard, forgot and reset pages in English and Arabic, link valid 60 minutes, throttled, same response whether or not the email exists.
2. **Receipts and family statements.** Bilingual PDF receipt for each payment (VAT number, amounts in the school's currency and decimals). Family statement: invoices, payments, credits, running balance, date range, PDF and portal view.
3. **Credit notes**. `credit_notes` with number series CN-YY-NNNNNN, linked to the invoice, reason, lines, VAT reversed. Original invoice never edited; balance recomputed.
4. **Overdue reminders and reconciliation.** Scheduled reminders 3 days before due, on the due date and 7 days after **[assumed]**, stop when paid. Daily `payments:reconcile` checks gateway transactions against payments and lists mismatches (paid at gateway but not in CRM, amount differs, refund missing) on a Finance > Reconciliation screen.

### P4.6 Communications and calls
1. **Message templates in Arabic and English**. `message_templates` per channel and language with merge fields, preview with a sample record, WhatsApp approval status.
2. **Click to call.** Call button on inquiry, family and application pages. Telephony driver `dial(agent, number)` (ZIWO click-to-call API); Fake driver rings nobody and logs a call. The call shows on the timeline.
3. **Call recordings.** Player on the timeline for users with `calls.listen`. The file streams through a signed route from the provider; it is not stored on the cPanel disk **[assumed]**. Each play is logged.
4. **Phone menu (IVR) settings.** Settings > Telephony > Phone menu: languages, greeting text per language, options (key, label, department, target queue or officer group), working hours and after-hours route (voicemail, AI voice assistant, or a number). Pushed to ZIWO through its API where supported; otherwise shown as a config sheet to copy **[assumed]**.

### P4.7 Automation and marketing
1. **Branching steps** and 2. **Test on a sample record**. Condition step (field, operator, value, then yes and no lists); dry run picks a record and shows every step it would take, sending nothing.
3. **Multi-touch attribution.** Model picker (first, last, linear, position) on the attribution report and campaign detail, with credit per campaign and channel for inquiries, applications and enrolments, and cost per enrolment.
4. **Saved audiences.** `audiences` (name, entity: families or inquiries, filter json using the same whitelisted filters as the report builder). Count preview, opted-out excluded at send time. Broadcasts pick an audience.

### P4.8 Reports
1. **Scheduled reports.** On a saved report: daily, weekly (day), monthly (date), time, recipients (staff in the school), format Excel (.xlsx via `openspout/openspout`) or PDF. Scheduled `reports:send`; runs as the report owner so scope and permissions apply. Sent through the system mailer **[assumed]**.
2. **Group-wide reports.** Report builder gets a "All schools in group" scope for users with `group.view`, running per school with the tenant scope and merging, with a school column. Campus restrictions still apply.

### P4.9 Support and alumni
1. **Message to ticket.** "Make ticket" on an inbox message: creates a ticket with the message as the first entry, links the family, keeps the conversation linked.
2. **Saved replies.** `saved_replies` (title, body_en, body_ar, shortcut, shared or personal, category). Picker in the inbox and ticket composer, typing "/" searches; merge fields filled.
3. **Alumni events and invitations.** `alumni_events` and `alumni_event_invites` (invited, opened, registered, attended). Invite by audience (year, tag), RSVP link, check-in list at the event.
4. **Giving records.** `pledges` and `gifts` (alumnus or family, campaign, amount, currency, date, method, note). Gift campaigns with goal and progress. No online giving and no tax receipts **[assumed]**.

### P4.10 Integrations
1. **Google Calendar and Outlook.** Each staff member connects their own calendar by OAuth (Google, Microsoft Graph). Tours and interviews are pushed as events; changes and deletes in the external calendar flow back by webhook (Google push channels, Graph subscriptions) and a 15-minute catch-up sync. Busy times block booking slots. Needs a Google Cloud OAuth client and an Azure app registration, entered in Settings; blank until then.
2. **iSAMS and PowerSchool.** Named drivers on the existing `SisDriver`: push enrolled students and families, pull student IDs back. Built from the public API docs; Fake until credentials exist. Same sync log and retry.

### P4.11 AI
1. **Unifonic and Twilio WhatsApp**. Replace `BspStub` with real drivers behind the same channel interface.
2. **Forecast accuracy check.** Daily snapshot of each lead's forecast tier; `forecast:backtest` compares snapshots older than the horizon (60 days) with what happened, and shows hit rate per tier and a calibration chart in AI settings.
3. **AI WhatsApp replies**. After-hours answers on WhatsApp using the knowledge base, labelled "AI" in the inbox, handover words, off by default.
4. **AI call summaries:** Phase 2/3 thread. Phase 4 only checks the mood field and the "next step" task.
5. **AI voice assistant**. `VoiceAgent` driver, Vapi first **[assumed]**, after hours or when lines are busy, Arabic and English, can book a tour, posts transcript and summary.

## 3. Order and delivery

Foundations → P4.1 → P4.2 → P4.3 → P4.5 → P4.4 → P4.6 → P4.9 → P4.7 → P4.8 → P4.11 → P4.10.
Features that need no outside account go first so each merge is usable on the live site at once. One PR per section, merged into main after tests pass (deploys live over SSH), each pushed with a clear name. Coding on claude-haiku-5-5, no stopping until done, questions kept for the end.

## 4. New permissions

`roles.manage`, `security.audit`, `inquiries.merge`, `documents.bulk_download`, `references.request`, `sections.edit`, `calls.dial`, `calls.listen` (if missing), `telephony.manage`, `audiences.manage`, `reports.schedule`, `reports.group`, `alumni.events`, `giving.view|edit`, `calendar.sync`.

## 5. New scheduled commands

`inquiries:overdue` (15 min), `documents:expiry` (daily), `appointments:remind` (15 min), `invoices:remind` (daily), `payments:reconcile` (daily), `reports:send` (15 min), `calendar:sync` (15 min), `forecast:snapshot` and `forecast:backtest` (daily), `references:remind` (daily). Added to routes/console.php and docs/deploy-cpanel.md.

## 6. Outside accounts needed (blank settings until supplied)

Google Cloud OAuth client, Azure app registration, iSAMS and PowerSchool API access, ZIWO click-to-call and IVR API access, Vapi account and number, Unifonic or Twilio WhatsApp sender.

## 7. Done means

Same as Phase 2/3 section 10: actions work, forms validate, permissions enforced on the server, school data isolated, history kept, integration status shown, English and Arabic at 390 px, tests pass in CI, merged and live.
