# AI Sales workspace: screen designs (first pass, Sonnet)

Patterns first; the rest of the screens copy them. Uses the existing tokens (`card`, `btn-*`, `badge`, `input`, `label`, brand colours as CSS variables) and logical RTL classes only (`ms-`, `me-`, `ps-`, `pe-`, `text-start`, `start-`, `end-`).

## 1. Lead card (`Components/LeadCard.vue`), used by Kanban, queue and list rows
- Top line: child name (bold), ref number (muted), forecast tier badge at the end.
- Second line: parent name, campus and grade.
- Chips: tags (max 3, then "+n"), channel autopilot state per channel (WhatsApp, Email) as a small dot plus label: Off grey, Active green, Paused yellow, Needs review pink, Handed over blue, Complete purple.
- Footer: owner initials, "last parent contact 2d", next task due. Overdue values show in pink.
- Whole card is a link to the lead; drag handle only on Kanban.

## 2. Mode badge and "who can act" strip (`Components/AiModeBadge.vue`)
- Coach: blue badge "Internal only". Assistant: yellow badge "Staff confirm". Autopilot: purple badge "CRM policy approves each send".
- Always shown next to any AI output so staff know what the AI is allowed to do.

## 3. AI Sales Workspace panel (`Components/AiWorkspacePanel.vue`), right rail of the lead page
- Header: "AI Sales Workspace", master state chip (On / Off). If the AI engine is off: one card with "AI engine is off" and, for admins, a link to Settings > AI. No buttons.
- Mode tabs: Coach | Assistant | Autopilot. A tab appears only when its features are switched on and the user has the permission.
- Action buttons per tab (only enabled features):
  - Coach: Review lead, Coach me.
  - Assistant: Draft reply, Suggest tags and tasks, Handover note.
  - Autopilot: Enable autopilot (opens channel dialog), Take over, Pause.
- Result area: a card per output with the text, an evidence list ("Based on: message 12 Dec, tour 14 Dec", each a link) and the mode badge. Staff actions under it: Use, Edit, Dismiss.
- Below results: Lead memory (confirmed items first, unconfirmed with a "Confirm" and "Wrong" button), Forecast (tier, completeness bar, positives, blockers, unknowns, the one missing question and who should ask it), Tags (applied plus pending suggestions with approve and reject).
- Autopilot status per channel: state badge, pending action, next follow-up, pause reason.

## 4. Autopilot dialog
- Pick the guardian contact and thread, tick channels (WhatsApp, Email), goal (confirmed tour, submitted application, accepted offer, paid deposit), authorised actions (checkboxes), follow-up limit (preset 3), schedule (preset 8am to 8pm), expiry date. Summary line at the bottom: "Replies only in this WhatsApp thread, up to 3 follow-ups, stops at a confirmed tour." Never inherited by siblings or other guardians (stated in the dialog).

## 5. Leads board and list (`Pages/Leads/Index.vue`)
- One filter bar: search, stage, owner, campus, grade, tag, forecast tier, autopilot state, "Needs a reply now". Saved views as chips above it.
- View switch: Board | List, same filters and selection kept.
- Board: columns by lead status with counts; cards are LeadCards. Drag applies only allowed transitions; a rejected move shows the reason in a toast.
- List: configurable columns, sortable, checkbox selection, bulk bar (apply tag, create task).

## 6. Daily opportunity queue (`Pages/Leads/Queue.vue`)
- Ranked list: LeadCard on the left, to its right the suggested action sentence, evidence chips and buttons (Open lead, Snooze, Done). Group headers: Reply now, Follow up today, Recover, Offer and deposit.

## 7. Role-play (`Pages/Leads/Practice.vue`)
- Scenario picker (fictional parents), chat pane, "End and score" button, score card with four bars: listening, accuracy, handling objections, next step agreed. Banner: "Practice only. No real family is contacted."

## 8. Settings > AI
- Master switch "AI engine". When on, a list of feature switches with one-line explanations, grouped by Coach, Assistant, Parent assistant, Insights, Autopilot. Autopilot limits (follow-ups, hours, no-send weekdays), forecast target with a plain explanation, Hermes connection card, channel connection cards (WhatsApp provider, mailbox type).

## Empty, loading and error states
- Loading: skeleton lines in the result card. Error: "The AI could not answer. You can still reply yourself." with Retry. AI off: neutral card, no error colour.
