# Lead Intake: screen designs (first pass, Sonnet)

Patterns first; the other screens copy them. Same tokens as the AI sales designs (`card`, `btn-*`, `badge`, `input`, `label`, `th`, `td`, brand colours as CSS variables) and logical RTL classes only (`ms-`, `me-`, `ps-`, `pe-`, `text-start`). Nav: one new item "Lead intake" under the Inbox group, visible with `intake.view`.

## 1. Outcome badge (`Components/OutcomeBadge.vue`), the pattern used everywhere
One small badge for every import row, review item and event: **New lead** green, **Existing updated** blue, **Duplicate skipped** grey, **Needs review** yellow, **Rejected** pink, **Provisional** purple outline. The title attribute holds the reason sentence. Colour is never the only signal: each badge also has its text.

## 2. Lead Intake overview (`Pages/Intake/Index.vue`)
- Header: title, primary button "Import leads", secondary "Question library".
- Row of three stat cards: Received today, Created, Needs review (the last is a link to the queue, pink when above zero).
- **Connections** list as cards, one per connection: provider icon-less name (Meta lead form, Messenger, Instagram Direct, Snapchat form, TikTok form, TikTok messages, Phone), the account or form name, campus default, health line ("Last event 2 h ago · last sync 5 min ago"), status badge (Healthy green, Needs attention pink, Not connected grey, Manual fallback yellow). Buttons: Send test submission, Settings. Trouble text appears under the health line in pink: "Permission missing: lead retrieval", "3 retries pending", "Backfill needed: gap since 3 Dec".
- Empty state: one card "No sources connected yet. Start with an Excel import, or connect a form." with both buttons. Not an error colour.

## 3. Connection wizard (`Pages/Intake/Connect.vue`), with Skip
Steps: Source, Authorise, Pick page/form/number, Campus default and routing, Test submission with a custom question. Same `Wizard` component as Settings; each step can be skipped and finished later. The last step shows the sample answer arriving with its question, raw answer, source and form version.

## 4. Import (`Pages/Intake/Import.vue`)
- Three blocks in order: **1 Download the template** (button, one line on what each sheet is for), **2 Upload** (drop zone, XLSX or CSV, file name and size once chosen), **3 Mapping and preview**.
- Mapping: each file column on the left, the CRM field or Question Key on the right as a select; approved mappings pre-filled and marked "Approved before". With AI on, suggested mappings show a "Suggested" chip with the reason on hover.
- Preview: filter chips by outcome with counts, then a table (Row, Guardian, Phone, Outcome badge, Field, Reason). Unknown Question Keys appear above the table as a yellow card with "Register as new question" and "Map to existing".
- Footer bar (sticky on phones): "Import 38 rows" primary, "Download corrected rows" ghost, "Cancel". After import: result card with totals (created, updated, skipped, review, failed) and links.
- **History** tab: file name, who, when, totals, "Open", "Download corrected rows".

## 5. Question library (`Pages/Intake/Questions.vue`)
- Table: Key, English, Arabic, type, applies to, used in evaluation (toggle), sensitive (lock badge), versions count.
- Row opens a side panel: wording, options, mappings per form with version history ("v2 changed order 3 Dec"), and the **Unmapped** list below with original answers and a select to map or register.

## 6. Review queue (`Pages/Intake/Review.vue`)
- List grouped by reason: Unmapped question, Ambiguous match, No contact route, Unclear intent, Conflicting fact.
- Each item: source evidence on the left (cell reference, message quote, call note with timestamp), proposed action on the right, buttons Approve, Edit and approve, Reject. The two columns stack on phones.

## 7. Call intake form (`Pages/Intake/Call.vue`)
Short form: caller number (prefilled), intent chips (Admissions, Callback needed, Existing family, Unrelated, Unclear), guardian and child fields, the school's relevant questions, notes. "Save as lead" or "Save as callback task".

## 8. Lead page additions (`Components/AnswersPanel.vue`)
- **Answers**: question (current wording), the answer, a small source line ("TikTok form · v2 · 12 Dec"), state chip for Not shown, Declined, Invalid. Unanswered optional questions are muted, never red.
- **Where this came from**: timeline of source interactions (form, call, message, import row) each linking to the raw item.
- **Evaluation**: intent chip, tier and a separate completeness label, signals and blockers each linking to their evidence, one missing detail with "Ask the guardian / Ask staff / Check the source", and the suggested next action.

## 9. Metrics (`Pages/Intake/Metrics.vue`)
Four cards: Received vs processed, Duplicate and review rate, Custom answers preserved, Median time from arrival to usable lead. Last 30 days with a table beneath per source.

## Empty, loading and error states
Loading: skeleton rows. Import errors: "This file could not be read" with the reason and the supported formats. Connector trouble is shown on the connection card, never as a page error.
