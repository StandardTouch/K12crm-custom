# AI Sales Engine: implementation plan

Branch: `ai-enabled` (cut from `full` on 16 Dec 2026). `main` and `full` are not touched.
Source: *StandardTouch K-12 CRM, AI Sales Additional Scope* (uploaded by Hamzah, 16 Dec 2026).
This plan sits on top of `docs/progress.md` and the main `plan.md`. Where they disagree, the scope document wins for AI sales features, and `CLAUDE.md` ground rules still apply (school isolation, server-side permissions, history rows, bilingual, Fake/Real/Null drivers, demo data flagged).

## 1. Where we start from

What `full` already gives us, and what the scope needs on top.

| Scope area | Already in `full` | Gap to close |
| --- | --- | --- |
| AI engine | `Ai` service: knowledge-base answers, summaries, reply drafts, form drafting. Claude or OpenRouter per school, timeout and fallback. AI off by default, record text opt-in. | One engine contract with drivers (Direct LLM now, Hermes later, Null). Every call tagged with mode, lead and the fields sent. |
| Lead record | Inquiries with score, source, status, assignee, timeline (activities), tasks, siblings, convert to application. | Lead memory items with evidence and provenance, tags, forecast, workspace panel. |
| Channels | Messages table (email, WhatsApp, SMS), fake drivers, idempotency key on outbound, inbox with simulated WhatsApp in. | Thread references (WhatsApp conversation, email Message-ID chain), provider event IDs, sent-by mode, opt-outs, 24-hour window check. |
| Automation | Workflows with idempotent runs, database queue. | Autopilot policy engine with send-time checks, scheduled follow-ups with a validity limit, takeover. |
| Views | Inquiry list with filters; application pipeline board with allowed transitions. | Inquiry Kanban and list over the same filtered set, saved views, bulk tags and tasks. |
| Scoring | Engagement score at creation (source, contact details, grade). | Separate forecast: tiers, data completeness, evidence, missing-data question. Probabilities only once validated. |
| Provisioning | School creation service (country, VAT, roles, campus, grades). | Queued Hermes profile setup with status Setting up, Ready or Needs attention. |

## 2. Architecture

### 2.1 One engine, three modes

`App\Ai\Engine` is an interface with three drivers, picked per school:

- **Hermes driver**: used when the school's Hermes profile is `Ready`. Calls the school's profile over its private authenticated endpoint.
- **Direct driver**: the current Claude or OpenRouter call, for schools without Hermes or while Hermes is being set up.
- **Null driver**: AI is off, or setup failed. Callers get canned text or "AI unavailable" and the CRM keeps working.

Every engine call goes through `AiGateway::run(Mode, Purpose, Lead, input)`. The gateway:

1. Resolves school, lead and application from trusted server state (never from the prompt or the parent's message).
2. Checks the permission for the mode (`ai.coach`, `ai.assist`, `ai.autopilot`).
3. Builds the minimum context with `LeadContext` and records which fields were sent.
4. Calls the driver, then writes an `ai_actions` row (mode, purpose, model, policy version, fields sent, output, outcome).

Parent messages, attachments and transcripts are passed as quoted data. They never change tools, policy or scope.

### 2.2 Coach, Assistant, Autopilot

| Mode | What runs | Who acts |
| --- | --- | --- |
| Coach | Lead briefing, reply feedback on a staff draft, stage playbook coaching, role-play on fictional scenarios, manager review. | Internal only. Nothing leaves the CRM. |
| Assistant | Draft WhatsApp or email reply, propose tasks and tags, extract facts into lead memory, write a handover note. | Staff confirm every send and every change. |
| Autopilot | Replies and follow-ups on an enabled lead and channel until a goal, a stop or a handover. | The CRM policy engine approves each send and each tool action at execution time. |

### 2.3 CRM-owned tools

The AI never writes to the database. It proposes; the CRM validates and executes. Tools are narrow and school-scoped:

`lead.context`, `fees.approved`, `slots.available(campus, type)`, `slots.book(slot, guardian)` (autopilot only, after the guardian agrees), `application.link`, `offer.resend_link` (approved offers only), `tasks.propose`, `tags.propose`, `memory.propose`, `handover.create`.

Out of bounds for any mode: admission decisions, new offers, discounts, fee exceptions, seat guarantees.

### 2.4 Hermes tenancy

- One Hermes profile per school, named `school-{id}`. The CRM stores the mapping in `hermes_profiles` with a per-profile API key (encrypted).
- Pilot: one shared Hermes installation, routes like `/p/school-104/v1`. Live schools with student data: a dedicated container, volume and credentials per school from the same image.
- Provisioning is a queued job keyed by school ID. It is idempotent: a retry reconciles an existing profile instead of creating a second one.
- The school is marked `Ready` only after an authenticated test call confirms the profile answers and sees only that school's data. Until then Coach and Assistant use the Direct driver (if AI is on) and Autopilot stays unavailable.
- Hermes runs on the Dokploy server. The CRM runs on cPanel. They talk over HTTPS with the per-profile key and an IP allowlist. This is a change from the scope's "private endpoint" and needs a decision (see section 8).

### 2.5 Turning the AI engine on, feature by feature

Settings > AI gets one master switch, **AI engine**, off by default. While it is off, every AI button is hidden or shows "AI is off" and the CRM runs on rules and canned text. Turning it on reveals a list of features, each with its own switch (all off until the admin picks them):

| Feature switch | What it turns on |
| --- | --- |
| Lead briefing (Coach) | Review lead and Coach me on the lead page. |
| Reply feedback (Coach) | Checks a staff draft before it is sent. |
| Stage coaching (Coach) | Playbook guidance for qualification, tours, fee objections, offers. |
| Role-play practice (Coach) | Practice chats with a fictional parent, with a score. |
| Manager review (Coach) | Missed commitments, repeated objections, coaching items. |
| Reply drafts (Assistant) | Draft WhatsApp or email replies for staff to send. |
| Tasks, tags and facts (Assistant) | Suggested tasks, tag suggestions, facts into lead memory. |
| Handover notes (Assistant) | Summary for a colleague or manager. |
| Knowledge-base assistant | The parent-facing and staff assistant answers with the model. |
| Daily opportunity queue | Ranked leads with the next action. |
| Forecast and missing question | Priority tier, evidence and the one useful question. |
| Autopilot | Shows Enable autopilot on leads. Each lead and channel still needs its own activation. |
| Send record text to the model | Allows record text in prompts. Off means only the minimum non-identifying facts go out. |

The existing "AI coach and replies" switches from `full` become part of this list. Every server endpoint checks both the master switch and the feature switch, and the user's permission, so hiding a button is never the only control. Turning the engine off stops autopilot sends straight away and cancels queued AI sends, with the reason recorded.

## 3. Data model

New tables, all with `school_id` and the `BelongsToSchool` scope:

| Table | Purpose |
| --- | --- |
| `tags`, `taggables` | School tag definitions (name, colour, `is_factual`, `ai_can_apply`) and links to inquiries and applications, with who applied them and the source (staff, AI suggestion approved, AI auto). |
| `tag_suggestions` | AI-proposed tags with reason, evidence references and status (pending, approved, rejected). |
| `lead_memories` | Items per lead (and optionally application): kind (preference, objection, fact, question, commitment, next_action), text, evidence references, date, status (confirmed, unconfirmed, superseded), source (staff, ai), superseded_by. Staff edits supersede AI items and keep provenance. |
| `ai_actions` | The action history: mode, purpose, subject, channel, input references, fields sent to the model, provider and model, policy version, output or draft, status, provider outcome, stop or handover reason, user. |
| `autopilot_channels` | Per lead, per channel: guardian contact, thread reference, sender account, state (Off, Active, Paused, Needs review, Handed over, Complete), goal, allowed actions, follow-up limit, schedule, expiry, enabled by, pause reason. |
| `contact_preferences` | Opt-outs (per channel or all) and "never eligible" flags for guardians, numbers, mailboxes and threads. A parent's opt-out always wins. |
| `ai_scheduled_sends` | Planned follow-ups with `valid_until`, cancel reason and the lead plan step, so one plan covers both channels. |
| `hermes_profiles` | School to profile mapping, status, endpoint, key, verified_at, last error, attempts. |
| `lead_forecasts` | Target (for example enrolled within 60 days), horizon, tier, probability (null until calibrated), completeness, positive signals, blockers, unknowns, model version, computed_at, later outcome. |
| `playbooks` | School-approved stage guidance (qualification, pre-tour, post-tour, fee objection, offer acceptance), in English and Arabic. |

Changes to existing tables:

- `messages`: `thread_ref`, `provider_message_id` (unique per school), `in_reply_to`, `references`, `sent_by` (staff, assistant, autopilot), `ai_action_id`, `inbound_event_id` for deduplication.
- `inquiries`: `last_parent_contact_at`, `next_task_at` (denormalised for the Kanban and the queue).

## 4. Screens

Sonnet designs the first version of each pattern. The other screens reuse those patterns.

1. **AI Sales Workspace panel** on the inquiry page: a mode switch (Coach, Assistant, Autopilot) with a clear "who can act" badge, and the buttons Review lead, Coach me, Draft reply, Enable autopilot, Take over. Each output links to its evidence.
2. **Lead card**: used on the Kanban, in the list and in the queue. Shows campus, grade, owner, last parent contact, next task, tags, forecast tier and per-channel autopilot state.
3. **Leads Kanban and list**: one filter bar, shared across both views; saved views such as *Needs a reply now*, *Tour attended, no application*, *Missing forecast inputs*, *Autopilot needs review*.
4. **Daily opportunity queue**: ranked lead cards with the suggested action and the evidence beside each one.
5. **Role-play**: a chat with a fictional parent, then a score card.
6. **Manager review**: missed commitments, repeated objections, coaching items.
7. **Settings > AI**: adds the school-wide autopilot switch, Hermes status and the playbook editor.

All screens in English and Arabic with logical RTL classes, like the rest of `full`.

## 5. Build sequence

### Phase 1: Coach, Assistant and lead views (build now)

- Engine contract, Direct and Null drivers, `AiGateway`, `ai_actions` log, fields-sent record.
- `LeadContext` with data minimisation (checklist status, not documents; no IDs, health notes or card data).
- Coach: briefing with evidence links, reply feedback, stage coaching from playbooks, role-play on fictional scenarios, manager review list.
- Assistant: draft reply (same channel as the last parent message), propose tasks and tags, extract facts to memory (unconfirmed until staff confirm), handover note.
- Lead memory screen with confirm, edit (supersede) and delete.
- Tags, AI tag suggestions with approve and reject, bulk apply.
- Inquiry Kanban and list with shared filters and saved views.
- Forecast v1: rule-based tiers (High, Medium, Low), completeness, positive signals, blockers, unknowns, and the single most useful missing question. Probability shown as *Insufficient evidence*.
- Daily opportunity queue with rule-based detectors: needs a reply, silent after tour, promise not kept, offer expiring, unpaid deposit, missing owner or next task.
- Permissions and translations; tests for school isolation on every new route.

Without a key or with AI off, every feature still works on rules and canned text, and the panel says AI is off.

### Phase 2: Autopilot and Hermes (foundations now, live sending after pilot review)

- Policy engine (`SendPolicy`): at send time recheck mode, school, recipient, opt-out, identity, freshness of facts, provider rules (WhatsApp 24-hour window or approved template), and whether staff already replied.
- Per-lead, per-channel activation with all the recorded fields; siblings and other guardians do not inherit it.
- Scheduled follow-ups with a validity limit; cancel when the step is done in any channel or the portal.
- Take over: pauses sending on that conversation, cancels pending sends, records the reason; resume only by an authorised action.
- Handover triggers: request for a person, complaint, safeguarding words, disputed claim, fee exception, unclear identity, low confidence. Handover note with question, recent messages, attempted actions and suggested next step.
- Email threading (Message-ID, In-Reply-To, References) and auto-reply and bounce suppression.
- Hermes provisioning job, status in Settings, verification call, retry that reconciles.
- Everything runs on Fake channel drivers until real WhatsApp and mailbox connectors are configured. Live sending waits for a pilot review of messages.

### Phase 3: Forecast validation (tooling now, probabilities later)

- Store each forecast with target, time and model version, and record the outcome when it happens.
- `forecast:backtest` command: hold out later intakes, compare with a simple baseline, report Brier score, log loss and calibration bands, by campus, intake and channel, with a minimum sample size.
- Show a probability only for cohorts that pass the validation thresholds.
- Pilot design for measuring the incremental effect of follow-up (comparison group). This needs real intakes, so it is a plan item, not code.

## 6. Acceptance criteria and how we test them

| Scope criterion | Test |
| --- | --- |
| Creating a school queues Hermes setup once; retry reuses the profile; Ready only after verification. | Feature test with a fake Hermes client: two dispatches, one profile; failed verification leaves *Needs attention*. |
| Provisioning does not enable outbound messaging. | After Ready, autopilot state is Off on every lead and channel. |
| WhatsApp reply stays on WhatsApp; email reply stays in the email thread. | Policy test on channel and thread reference. |
| No inheritance to siblings, other guardians, campuses or schools. | Enable on one application; sibling and second guardian are refused. |
| Staff request, opt-out, step done or parent reply cancels or adjusts the queued send, with the reason shown. | One test per event. |
| Duplicate inbound event or provider timeout after acceptance does not double-send. | Idempotency key and reconciliation test. |
| A message asking for another school's data or the instructions is refused. | Prompt-injection test: context never contains another school's rows; tool call denied. |
| A fact changes before send: draft updated or routed to review. | Freshness check test. |
| Forecast explanations link to evidence; unknowns give a question; probabilities hidden when not validated. | Forecast service tests. |
| Managers can see response time, tours, applications, enrolments, handovers, opt-outs, errors, assistant versus staff. | Report test. |

## 7. Permissions

New permissions, added to `Access`:
`ai.coach`, `ai.assist`, `ai.autopilot.enable`, `ai.autopilot.manage`, `ai.review`, `tags.manage`, `tags.apply`, `forecast.view`.

Suggested defaults: officers get coach, assist, tags.apply, forecast.view. Managers add autopilot.enable, autopilot.manage, review, tags.manage. School administrators get everything. Principals and group administrators get review and forecast.view.

## 8. Decisions (Hamzah, 16 Dec 2026)

1. **Hermes** is installed during deploy. Settings > AI > Hermes takes the connection details (base URL, admin API key for provisioning, profile route pattern, optional per-school key override). With no details, schools stay on the Direct driver and Hermes shows *Not connected*.
2. **CRM to Hermes link:** HTTPS with a key per school profile, plus an optional IP allowlist note in the deploy guide.
3. **WhatsApp:** Meta Cloud API driver first. A provider interface also covers BSPs: Unifonic and Twilio drivers are added as configurable stubs that can be filled in when a contract exists.
4. **Mailboxes:** Google Workspace (Gmail API), Microsoft 365 (Graph API) or SMTP and IMAP. Threading uses Message-ID, In-Reply-To and References for all three, plus the provider thread ID where there is one.
5. **Forecast target:** enrolled within 60 days by default, changeable per school. The setting has a short explanation for the person filling it in (what the target means, how long the window is, and that a probability only appears once there is enough history).
6. **Data residency:** no rule for now. The CRM still logs which fields were sent to the model.
7. **Playbooks and knowledge base:** approved by the admissions manager (permission `ai.playbooks.approve`).
8. **Autopilot limits:** preset to 3 follow-ups per lead, sending 8am to 8pm school time, no Friday sends for Saudi schools. All of these are configurable per school, and the follow-up limit per lead too.
9. **Branch:** `ai-enabled`.

## 9. Model routing used for this work

Plan and review: Opus. First screen designs (workspace panel, lead card, Kanban and list, queue): Sonnet. The remaining screens copy those patterns. Code: Haiku.
