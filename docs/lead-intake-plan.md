# Lead Intake add-on: implementation plan

Branch `socialmedia`, cut from `ai-enabled` (so it reuses the AI engine switch, AiGateway, forecast, tags, lead memory, contact opt-outs and the channel drivers). `main`, `full` and `ai-enabled` stay unchanged.

Spec: "StandardTouch K–12 CRM | Lead Intake, Custom Questions and Excel Import" (calls, Facebook, Instagram, Snapchat, TikTok, spreadsheets; Saudi Arabia and Dubai).

## 1. Where we start from

| Area | What exists today | What the add-on needs |
| --- | --- | --- |
| Lead creation | `Inquiries::create()` used by the web form, staff, WhatsApp and dev-panel simulators. Sets `source`, scores, assigns, logs. | One `LeadIntake` service in front of it for every new source, with validation, provenance, review routing and no side effects unless allowed. |
| Duplicates | `findDuplicate()` merges a new inquiry into any open inquiry with the same phone **or** email. | Spec: a shared phone or email means "same guardian, maybe", not "same inquiry". Match at the family level, keep separate child inquiries, send unclear cases to review. Replay of the same provider submission ID is a no-op. |
| Side effects | Every new inquiry sends an acknowledgement email and fires `inquiry.created` workflows. | Creating or evaluating a lead must not grant permission to message. Imports and connectors create silently by default; opt-outs are checked first. |
| Calls | `calls`: from number, outcome, language, department, subject. Dev-panel simulator creates an inquiry on a missed call. | Provider call ID, direction, dialed number, timings, disposition, notes and transcript reference; one grouped activity per call across ring, transfer and end events; missed unknown call creates a callback item, not a lead. |
| Social | None. A dev-panel "Meta or Google lead" simulator only. | Meta lead forms, Messenger, Instagram Direct, Snapchat and TikTok Instant Forms, TikTok Business Messaging, each behind a verified school connection. |
| Spreadsheets | None. No spreadsheet library installed. | XLSX and CSV import with a downloadable template, mapping, preview, corrected-row export and history. |
| Custom questions | Form builder for application forms (different purpose). | A school question library, versioned source mappings and stored answers with state and evidence. |
| AI | Master AI engine switch with feature switches, AiGateway with action log and spend cap, forecast v1 (tier, completeness, one missing question, no probability), tags, lead memory. | Three new feature switches (AI mapping, AI lead creation, AI evaluation), and an evaluation that adds intent, evidence links and "where to ask" to the existing forecast. |
| Opt-outs | `contact_preferences` keyed by the raw contact string. | Normalised phone (E.164) and email so an opt-out survives a reimport with a differently formatted number. |
| Attribution | `inquiries.source` and `utm_campaign`. | Acquisition source separate from conversation channel, with evidence, and "unknown" when unknown. |

## 2. Architecture

### 2.1 One intake pipeline

Every input (webhook, poll or backfill export, spreadsheet row, staff call form) goes through the same steps:

1. **Receive** into `intake_events` (raw payload encrypted, provider, connection, external ID). The connection decides the school; nothing in the payload can choose a school.
2. **Normalise** to an `IntakeCandidate`: guardian, contact routes, child details, campus/grade/intake, answers keyed by source question, acquisition source, conversation channel, evidence references.
3. **Map questions** with the school's approved mapping for that form version. Unknown or changed questions go to review (AI may suggest a mapping when switched on).
4. **Validate** (school, source, at least one contact route for a contactable lead, server-side option checks, formula and macro checks for files).
5. **Match**: exact replay → skip; same guardian (normalised phone/email/platform ID) → attach to the family; same child and intake → update the existing inquiry with a new source interaction; anything ambiguous → review. Verified CRM fields are never overwritten; conflicts go to review.
6. **Decide** by the school's mode: create, update, hold for review, or reject, with a reason code.
7. **Save** the inquiry, answers, provenance link and source interaction. No outreach is triggered.
8. **Evaluate** (rules always; AI if the evaluation switch is on) only after the lead is saved.

### 2.2 Modes (per school, from the spec)

| Mode | Switches | Behaviour |
| --- | --- | --- |
| AI off | AI engine off or intake switches off | Deterministic mappings only. Messages and call notes needing interpretation go to the review queue. |
| AI on | `intake_ai_mapping`, `intake_ai_create` | AI proposes header and question mappings, extracts facts from permitted notes and messages, and clear unambiguous rows are created directly under the approved import setting. Uncertain items go to review. |
| AI evaluation only | `intake_evaluation` | Leads created by staff or connectors; AI suggests priority, missing question and next action. |

Switches live under the existing master AI engine switch and are checked on the server, like the rest of the AI features. The same validation, dedupe and audit rules apply in every mode. If the AI service is down or over the spend cap, the mapped template path keeps working.

### 2.3 Connectors

Each connector implements one interface: verify the webhook (signature or per-connection secret), fetch the full record where the webhook is only a pointer, normalise, and report health.

| Connector | Receive | Notes |
| --- | --- | --- |
| Meta lead forms (Facebook, Instagram) | Page `leadgen` webhook → fetch lead by ID | One app-level endpoint, `X-Hub-Signature-256` check, routed by Page ID to the school's connection. Placement kept as Facebook or Instagram when reported, else "Meta". |
| Messenger | Page messaging webhook | Separate connection from lead forms. Platform-scoped sender ID kept as a contact route; ad referral metadata kept for attribution. |
| Instagram Direct | Instagram messaging webhook | Only when the connected account has messaging access; otherwise the connection shows the manual fallback. |
| Snapchat Instant Forms | Snap lead-generation webhook | One webhook per form. If the slot is taken, the connection records "existing integration in place" and offers Ads Manager export upload as the path. Numbered custom fields mapped to the form's real questions. |
| TikTok Instant Forms | Lead Generation CRM webhook | Conditional questions and options preserved. Freshness monitor warns before TikTok's 90-day Ads Manager window closes. |
| TikTok Business Messaging | Business Messaging webhook | Only where the account and app have access; otherwise website form or manual intake. |
| Telephony (first provider) | Inbound and status webhooks | Events grouped by provider call ID into one call activity with the final outcome. Provider-neutral interface; Unifonic first unless you choose another (question 1). |
| Export upload (any source) | CSV/XLSX through the import pipeline | Backfill and fallback for every connector. |

Live accounts cannot be reached from the build environment, so every connector ships with signature checks, recorded sample payloads from the provider docs, a "send test submission" button that runs the full pipeline, and fake HTTP in tests.

### 2.4 Excel import

- Library: PhpSpreadsheet (MIT), read with data-only and no formula calculation. `.xlsm` and files containing `vbaProject.bin` are rejected. Cells holding formulas are flagged; formula values never set identity or answers. Error exports prefix risky leading characters (`= + - @`) so they are safe to open.
- Template workbook per school with four sheets (Instructions, Leads, Questions, Answers), text-formatted phone and ID columns, and dropdowns for campus, grade, source, intake, answer type. Options are validated again on the server.
- Both answer layouts are accepted: Answers sheet rows (Row ID, Question Key, Answer, repeat rows for multiple choice) and `Q_<key>` columns on the Leads sheet. Both store the same answers.
- Flow: upload → questions validated first → answers linked → preview (New, Existing updated, Duplicate skipped, Needs review, Rejected, with row, field and reason) → confirm → per-row results → corrected-row workbook with original Row IDs and an error column.
- Retry safety: each row's provenance key is `import:{first import id}:{Row ID}`. The corrected-row workbook carries that reference, so re-uploading never inserts a successful row twice. The file hash is stored, and an identical re-upload is flagged.
- AI on: "Create leads automatically" is chosen per file or per approved recurring format by a permitted user. Approved mappings win over AI suggestions. Every extracted fact keeps its sheet, row and cell reference.

### 2.5 Question library and answers

- `intake_questions`: key, English and Arabic wording, answer type (text, single, multiple, date, number, yes/no), options, applies to guardian or child, use in evaluation, sensitive flag (sensitive questions never reach ranking or the model).
- `question_mappings`: provider, connection, form ID, provider field key or position, question, version, status (approved, suggested, retired), approved by. A change in wording, options, order or meaning creates a new version; old answers keep the version they were captured under.
- `lead_answers`: inquiry, question, mapping version, raw question text, raw value, normalised value, state (answered, unanswered, not shown, declined, invalid), source and evidence reference (cell, message ID, call timestamp, quote), confirmed flag, captured at.
- An unanswered optional question never lowers an evaluation.

### 2.6 Calls and messages

- A call or conversation starts as an **intake item** with intent unknown. Staff (AI off) or the classifier (AI on) sets intent: admissions, callback needed, existing-family support, unrelated, unclear.
- Missed call from an unknown number → callback task on the intake item. A proposed lead only if other evidence points to admissions.
- A short **call intake form** shows the school's relevant questions for staff to fill during or after a call, and classify or create the lead.
- Social messages create a **provisional** inquiry when a parent clearly asks about admission and the thread is a usable contact route. It stays provisional until the child or intake is confirmed, when that matters.
- Recordings and transcripts are used only if the school has approved them (setting, off by default). Otherwise metadata and agent notes only.

### 2.7 Evaluation

Extends forecast v1 rather than replacing it:

- **Intent** with explicit facts kept apart from inferences.
- **Priority tier** and a separate **data completeness** label; reply urgency kept as a third signal.
- **Signals and blockers** linked to the exact answer, message or call note.
- **One missing detail** with where to get it: check the source, ask staff, or ask the guardian.
- **Next action and factual tags**, marked when staff should review.
- **Probability** stays hidden unless the forecast workflow has a validated model for the target and cohort (`forecast:backtest`).
- Re-evaluated after a verified answer or a staff correction. Evidence used and time are stored. Sensitive child information, and inferred wealth, nationality or other personal traits, never enter prioritisation.

### 2.8 Privacy and scope

- Connections, events, files and answers are school-scoped (`BelongsToSchool`); webhooks resolve the school only from the verified connection.
- Raw payloads and uploaded files are encrypted at rest on a private disk and purged after a retention period (question 5); normalised answers and evidence references stay.
- Intake collects parent contact and admission intent. Identity documents and medical details go to the existing restricted enrolment process; mapped questions flagged sensitive are kept out of evaluation and model inputs.
- Permission to contact is recorded only from source evidence; blank means unknown. Intake permission and channel consent are separate. Do-not-contact flags survive every import.

## 3. Data model

New tables (all with `school_id` and the school scope):

| Table | Purpose |
| --- | --- |
| `intake_connections` | Provider, kind (lead_form, messaging, telephony, export), external account/page/form/number IDs, campus default, status, encrypted credentials, webhook secret, last event, last sync, last error, pending retries, backfill note. |
| `intake_events` | Raw received item: connection, external ID (unique per connection), encrypted payload, received at, status (received, processed, review, failed, duplicate), attempts, error. |
| `intake_items` | Review queue entries: event or import row, reason code, proposed action, assigned to, resolved by and how. |
| `intake_questions`, `question_mappings`, `lead_answers` | Section 2.5. |
| `lead_imports`, `lead_import_rows` | File (private, encrypted), hash, format, mapping, mode, counts by outcome, created by; per row: Row ID, provenance key, parsed data, outcome, errors, inquiry. |
| `lead_sources` | Provenance links: inquiry, source type, source reference (unique per school), acquisition source, conversation channel, evidence, received at. One inquiry can have many. |

Changes to existing tables:

- `inquiries`: `intake_state` (confirmed, provisional), `intent`, `acquisition_source`, `acquisition_evidence`, `conversation_channel`, `preferred_campus_id` (the parent's stated preference, kept apart from the routed campus), `intake_term`.
- `calls`: `provider`, `provider_call_id` (unique per school), `direction`, `dialed_number`, `started_at`, `answered_at`, `ended_at`, `duration_seconds`, `disposition`, `notes`, `transcript_ref`, `connection_id`.
- `families`: `phone_e164`, `email_normalised`. `contact_preferences`: normalised contact.

## 4. Screens (Sonnet designs first, then replicated)

1. **Lead Intake overview**: connections with health (last event, last sync, permission trouble, retries, backfill), today's counts, review queue size.
2. **Connection setup wizard** (with skip): choose source, authorise, pick page/form/number, campus default, test submission with a custom question.
3. **Question library**: list, edit, versions, mapping per form, unmapped questions with original answers.
4. **Import**: download template, upload, mapping, preview table with outcome filters, confirm, results, corrected-row download, history.
5. **Review queue**: one list for unmapped questions, ambiguous matches, missing contact routes, unclear intent and conflicting facts, each with source evidence side by side.
6. **Call intake form**: quick classify and the school's questions.
7. **Lead page additions**: answers with source and version, provenance timeline, evaluation panel (intent, tier, completeness, evidence, missing detail and where to ask).
8. **Intake metrics**: received vs processed, duplicate and review rates, custom-answer preservation, time from arrival to usable lead.

## 5. Build phases (from the spec's delivery sequence)

**Phase 1: Import and question mapping.** Question library, template download, XLSX and CSV upload, mapping, preview, deterministic validation, dedupe, import with retry safety, corrected-row export, history, review queue, `LeadIntake` service with silent creation, normalised phones and opt-out checks.

**Phase 2: Structured live intake.** Connections table and wizard, Meta lead forms, Snapchat and TikTok Instant Forms, telephony provider with grouped call events and callback items, call intake form, connection health and freshness monitor, test submissions. Export upload as the fallback for each.

**Phase 3: Messaging and AI intake.** Messenger, Instagram Direct and TikTok Business Messaging, provisional inquiries, AI header and question mapping, AI fact extraction with evidence, direct creation of clear records, evaluation after save, uncertain cases to review.

**Phase 4: Measure the rollout.** Metrics screen and a nightly summary.

All four phases are built in this pass. Live connections are verified with fake payloads and signature tests; real account checks happen when each school connects.

## 6. Acceptance tests

Every row in the spec's test table becomes a feature test:

| Spec case | Test |
| --- | --- |
| Meta, Snap and TikTok forms each submit a custom answer | Each answer stored with the right question, raw answer, source and form version. |
| Snap slot taken, or no DM permission | Connection shows the fallback; nothing replaces the existing integration. |
| Call rings, transfers, ends | One grouped call activity with the final outcome; repeated event creates nothing new. |
| One guardian, two children | Two child inquiries under one family; no automatic merge. |
| AI off, one unknown Question Key, three valid rows | Preview flags the key; valid rows import on confirm; corrected retry does not duplicate. |
| AI on, Arabic headers, one clear and one ambiguous row | Clear lead created, ambiguous one held; source cells visible for both. |
| Form revision reorders two questions | Old answers keep their meaning; new mapping version verified or sent to review. |
| Opted-out guardian reimported | Opt-out preserved; no message triggered. |
| Grade 1, reachable thread, tour question only | Evaluation names missing campus and one question; no percentage. |
| Identifiers resembling another school's | Events and answers attach only inside the authenticated school. |

Plus: macro and formula files, phone normalisation for Saudi and UAE numbers, webhook signature failures, replayed submission IDs, sensitive questions excluded from model inputs, spend cap and AI-down fallback.

## 7. Permissions

`intake.view`, `intake.import`, `intake.review`, `intake.connections.manage`, `intake.questions.manage`, `intake.auto_create` (choose "Create leads automatically"). Admissions manager gets all; admissions officer gets view, import and review; school administrator gets everything.

## 8. Open questions for Hamzah

1. Telephony provider to build first: Unifonic, ZIWO, or another?
2. Should leads from connectors and imports ever get the automatic acknowledgement? Proposal: never for imports; for live forms only when the form captured consent and the school switches it on.
3. One StandardTouch Meta app for all schools (one app review), or each school's own Meta app?
4. Call recordings and transcripts: off by default per school, switched on by the school admin. Agreed?
5. How long to keep raw payloads and uploaded files before purging (proposal: 90 days; answers and evidence references kept)?
6. Do any schools already have Snapchat or TikTok lead forms with an active CRM integration we need to work around?

## 9. Model routing used for this work

Plan on Opus (`claude-opus-5-5`); first screen designs on Sonnet (`claude-sonnet-5-5`), then replicated; coding on Haiku (`claude-haiku-5-5`).
