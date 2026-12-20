# Phase 5 (SIS): screen designs (first pass, Sonnet)

Patterns first; the screens copy them. Same tokens as the AI sales and lead intake designs: `card`, `btn-primary`, `btn-accent`, `btn-ghost`, `btn-danger`, `badge`, `input`, `label`, `th`, `td`, `bg-canvas`, `border-line`, `text-muted`, brand colours as CSS variables (`brand-primary`, `brand-accent`, `brand-danger`, `brand-info`). Logical RTL classes only (`ms-`, `me-`, `ps-`, `pe-`, `text-start`, `text-end`, `start-`, `end-`). No hard-coded left or right. Plain JS in `<script setup>`, Inertia pages, text through `$t()` in `resources/js/lang` (English and Arabic keys together).

Source: `docs/sis-plan.md` (data model in section 4). Routes live in `routes/sis.php`. Every SIS page sits behind `EnsureSisEnabled`. Props are listed as camelCase, the way existing pages do it (`schoolName`, `canEdit`).

## 0. Shared patterns

### 0.1 Status chip (`Components/Sis/StatusChip.vue`)
One badge for every state in the SIS. Props: `tone`, `label`, optional `title` (the reason sentence). Colour is never the only signal: the text is always there.

| Tone | Colour | Used for |
| --- | --- | --- |
| ok | green tint, dark green text | Active, Submitted, Published, Present, Approved |
| info | `brand-info` tint | Pending, Draft, Scheduled, In review |
| warn | `brand-accent` tint | Needs review, Late, On hold, Overdue soon |
| bad | `brand-danger` tint | Failed, Absent, Overdue, Clash, Missing |
| quiet | `bg-canvas`, muted text | Exempt, Withdrawn, Archived, Not applicable |
| purple | `brand-primary` outline | Provisional, Restricted, Locked |

### 0.2 Alert badges (`Components/Sis/AlertBadge.vue`)
Small icon-less pills with a short word: "Medical", "Allergy", "Pickup restriction", "Court order", "Learning support". Medical and allergy are pink. Pickup restriction is pink outline. Learning support is blue. Each has a `title` with the one-line summary. Shown only to roles that may see them (server decides, see 4).

### 0.3 Bilingual name (`Components/Sis/BilingualName.vue`)
Props `en`, `ar`, `preferred`. Shows the name in the page language first and the other language below in muted small text. Arabic text always gets `dir="rtl"` and `lang="ar"` on its own span, even on an English page, so mixed lines do not scramble. Numbers (student no, phone, dates) get `dir="ltr"` with `unicode-bidi: isolate` inside Arabic text.

### 0.4 Student avatar
Round photo 40px (list) or 96px (profile). No photo: initials on `brand-primary/15`. Photo URLs are signed and re-checked on download.

### 0.5 Page frame
- Staff pages: `AppLayout`, title `h1 text-2xl font-bold`, one-line muted description, one primary button at the end of the title row (only one `btn-primary` per page).
- Portal pages: mobile first like `Parent/Dashboard.vue`: sticky white header, `max-w-xl`, pill tabs, cards. A bottom tab bar replaces the pill row on phones for the parent and student portals (see 11, 12).
- Filters: one bar above the table (search, selects, chips). Saved filters are not needed in the first pass.

### 0.6 States used everywhere
- Loading: skeleton lines inside the card (grey bars, `animate-pulse`). Tables show 5 skeleton rows.
- Empty: a muted sentence plus one button that fixes it. Never an error colour.
- Error: pink strip at the top of the card with the reason and Retry. A failed load never blanks the page.
- Locked: purple "Locked" chip with the reason on hover ("Term 1 closed on 12 Dec by A. Hassan"). Controls are disabled, not hidden, and a "Request correction" link appears where a flow exists.
- Read-only: same layout, inputs replaced by text, a muted "View only" chip by the title.
- Saving: button shows disabled state; a small "Saved" tick appears for 2 seconds. Failed saves stay on screen with a pink line beside the field.

### 0.7 Confirmation sheets
Destructive or bulk actions open a sheet (bottom sheet on phones, centred card on desktop) with a one-sentence summary of what will change and a count. Example: "Apply 212 changes? 3 will be skipped." Primary button repeats the verb ("Apply 212 changes").

### 0.8 Tab bar (`Components/Sis/Tabs.vue`)
Underlined tabs on desktop, horizontally scrollable pills on phones. Tab keys are in the URL (`?tab=attendance`) so links and reloads work. A tab the user may not see is not rendered. The server sends `tabs` as a list of `{ key, label, count? }`.

### 0.9 Props every SIS staff page gets (shared)
`sisEnabled` (bool, always true on SIS pages), `auth.can` (permission map, `sis.*` keys), `schoolBase`, `locale`, `dir`, `academicYear` (`{ id, name, status }` current), `campuses` (campuses the user may see). Nav shows the "Student information" group only when `sisEnabled`.

---

## 1. Platform admin: schools list with SIS switch

**Route:** `/platform/schools` (`Pages/Platform/Schools.vue`). **Who:** StandardTouch super admin only (`users.is_platform_admin`). School admins get a 404, not a "forbidden" page. This page is outside any school: it uses `AppLayout` with the school switcher hidden and a "Platform" label in place of the school name.

### Layout (desktop)
```
+--------------------------------------------------------------------------------+
| Platform  >  Schools                                          [ + New school ] |
| Switch modules on for each client school.                                      |
|  [ Search school or code ]  [ SIS: All v ]  [ Plan: All v ]                    |
+--------------------------------------------------------------------------------+
| School              Code  Country  Students  Staff   SIS            Since     |
|--------------------------------------------------------------------------------|
| Al-Basma Academy    ABA   AE       412       38     [ON ===o]      12 Dec 26  |
|   Demo school       2 campuses   Last SIS login 2 h ago     [ Load demo data ] |
| Tarbiyah School     TRB   SA       230       21     [OFF o===]     -          |
| Noor Kids           NRK   OM       95        9      [OFF o===]     -          |
+--------------------------------------------------------------------------------+
```
### Layout (phone)
Each school is a card: name and code on the first line, country and counts muted below, the switch on its own row with a 44px touch target, then "Load demo data" as a ghost button. Filters collapse behind a "Filters" button.

### Components and behaviour
- `SisSwitch` is a toggle with a label ("SIS on" / "SIS off"), `role="switch"`, `aria-checked`. Turning ON opens a confirmation sheet: "Turn on SIS for Tarbiyah School? Staff will see the Student information menu. No data is created. You can turn it off later; data is kept." Buttons: "Turn on SIS", Cancel.
- Turning OFF sheet: "Turn off SIS for Al-Basma? Pages and jobs stop for this school. Nothing is deleted." If the school has active registers today, the sheet adds a yellow note "3 attendance registers are open today." The button is `btn-danger` "Turn off SIS".
- "Since" shows `sisEnabledAt` and, on hover, who did it (`sisEnabledBy`).
- "Load demo data" shows only for schools flagged `isDemo`. It opens a sheet (same confirm pattern) and queues the job; the row shows a spinner chip "Loading demo data" until done. Hidden on real schools.
- Row expand (chevron) shows: campuses, counts of students and enrolments, failed sync events, last SIS audit entry. Read-only.
- Optimistic switch is not used: the toggle shows a spinner and flips only after the server confirms. On error the toggle snaps back and a pink strip shows the reason.

### States
- Empty (no schools match filters): "No schools match. Clear filters."
- Loading: skeleton rows.
- Error: pink strip with Retry.
- Locked: the switch is disabled with a title "A migration is running" while `sisBusy` is true for that school.
- Read-only: a platform user with `platform.view` but not `platform.manage` sees the state as a chip, not a switch.

### Primary action
The SIS switch (per row). The page-level primary button is "New school" (existing create flow, link only).

### Arabic / RTL
Table columns mirror. Switch knob moves toward the end side: ON is the start side in RTL, so use `rtl:` translate classes or logical transforms; the label text beside it does not flip. Country codes and school codes stay LTR isolated.

### Data (props)
```
schools: [{ id, name, nameAr, code, country, isDemo, studentCount, staffCount,
            campusCount, sisEnabled, sisEnabledAt, sisEnabledBy: { id, name } | null,
            sisBusy, failedSyncCount, lastSisActivityAt, plan }]
filters: { q, sis: 'all'|'on'|'off', plan }
canManage: bool
```
Actions: `POST /platform/schools/{school}/sis` body `{ enabled: bool }` returns back with flash. `POST /platform/schools/{school}/sis-demo` (demo schools only). Validation error shape: Inertia `errors.sis`.

---

## 2. SIS home (staff)

**Route:** `/sis` (`Pages/Sis/Home.vue`). **Who:** every staff user with any `sis.*` view permission. The content adapts to role: a teacher sees "My day", a registrar sees queues, a head sees school-wide numbers.

### Layout (desktop)
```
+--------------------------------------------------------------------------------+
| Student information          Academic year 2026-27 v        [ Take attendance ]|
| Good morning, Reem. Sunday 20 December.                                         |
+--------------------------------------------------------------------------------+
| TODAY'S TASKS                                                                   |
| +----------------+ +----------------+ +----------------+ +-----------------+    |
| | Registers due  | | Handoffs       | | Failed syncs   | | Marks to enter  |    |
| |      4         | | waiting   7    | |      2  (pink) | |      12         |    |
| | 2 overdue      | | 1 needs review | | oldest 3 h     | | 2 due today     |    |
| | [Open]         | | [Open queue]   | | [Review]       | | [Open gradebook]|    |
| +----------------+ +----------------+ +----------------+ +-----------------+    |
+--------------------------------------------------------------------------------+
| MY DAY (teachers)                       | SCHOOL AT A GLANCE (heads, registrar) |
| 07:45  Homeroom 5A      [Register]  OK  | Present today   384 / 412  93%        |
| 08:30  Maths 5A  Room 12   [Register]  | Absent, no reason       9             |
| 09:20  Maths 5B  Room 12   [Register]  | Late                   11             |
| ...                                     | New students this week  3             |
+--------------------------------------------------------------------------------+
| WATCH LIST                                                                      |
| Students with 3+ absences in 10 days: Omar K. (6B), Lina S. (4A) ...  [See all]|
+--------------------------------------------------------------------------------+
| SHORTCUTS: Students | Timetable | Reports | Rollover | Import                     |
+--------------------------------------------------------------------------------+
```
Phone: tiles become a 2x2 grid; "My day" comes first for teachers, then tiles. "Take attendance" is a sticky bottom button for teachers.

### Components
- `TaskTile`: label, big number, one muted line, link. Number is pink when `urgent` is true. A tile with zero shows a green tick and "All clear" and is dimmed, still clickable.
- `MyDayList`: rows time, class, room, register chip (Not taken, Submitted, Overdue, Not required). Tap opens that register.
- `GlanceCard`: numbers only, each links to a filtered list.
- `WatchList`: names with chip reason; opens the student profile.

### Role rules
Tiles shown by permission: Registers due (`sis.attendance.take` or `.view`), Handoffs (`sis.registrar`), Failed syncs (`sis.integration.view`), Marks to enter (`sis.grades.enter`). A tile the user cannot use is not rendered. If a user has none of these, the home shows "Nothing assigned to you yet" and a link to Students.

### States
- Empty (new school, no year): setup checklist card replaces the tiles: "1 Create academic year, 2 Add terms, 3 Add sections, 4 Import students or approve handoffs". Each opens its page. This follows the dashboard checklist principle.
- Loading: skeleton tiles.
- Error on one widget: that widget shows a small pink "Could not load. Retry"; others render.
- Read-only: tiles still link; action buttons hidden.

### Primary action
"Take attendance" for teachers (opens the first open register). For registrars the page's primary button is "Open handoff queue". Only one shows, chosen by role.

### Arabic / RTL
Tiles reorder start to end. Big numbers use Western digits by default; the school setting `numerals` (`latn` or `arab`) is applied through one `formatNumber` helper so the whole app agrees. Times show 24h or 12h per school setting, with "ص" and "م" in Arabic.

### Data (props)
```
greetingName, today (ISO date), academicYear, academicYears: [{ id, name }]
tasks: {
  registersDue:   { count, overdue, href } | null,
  handoffsWaiting:{ count, needsReview, href } | null,
  failedSyncs:    { count, oldestMinutes, href } | null,
  marksToEnter:   { count, dueToday, href } | null
}
myDay: [{ id, start, end, title, sectionName, room, registerId|null,
          registerStatus: 'open'|'submitted'|'overdue'|'not_required' }] | null
glance: { enrolled, presentToday, absentNoReason, late, newThisWeek } | null
watchList: [{ studentId, name, nameAr, grade, section, reason, count }]
shortcuts: [{ key, label, href }]
setup: { done: bool, steps: [{ key, label, done, href }] }
```

---

## 3. Admissions handoff queue and reconciliation

Two pages: the queue (`Pages/Sis/Handoffs/Index.vue`, `/sis/handoffs`) and one reconciliation item (`Pages/Sis/Handoffs/Reconcile.vue`, `/sis/handoffs/{id}`). **Who:** registrar (`sis.registrar`). Teachers never see these.

### 3.1 Queue layout
```
+--------------------------------------------------------------------------------+
| Admissions handoff                         [ Approve selected (5) ]            |
| Enrolled applicants waiting to become students.                                 |
| Tabs:  Waiting 7 | Needs review 2 | Done 148 | Failed 1                          |
| [ Search ] [ Campus v ] [ Grade v ] [ Year v ]                                  |
+--------------------------------------------------------------------------------+
| [ ] Child            Ref        Grade  Campus  Enrolled on  Check      Action   |
| [ ] Sara Al Nuaimi   APP-0412   KG2    Main    18 Dec       OK         [Approve]|
|     سارة النعيمي     Guardian: Hana N. +971...                                  |
| [ ] Omar Khalid      APP-0415   G3     East    18 Dec       2 matches  [Review] |
| [ ] Lina Saeed       APP-0420   G1     Main    19 Dec       Missing DOB [Fix]   |
+--------------------------------------------------------------------------------+
```
Phone: each row is a card with the check chip and one button; bulk selection is hidden on phones (approve one at a time).

- **Check column** chips: OK (green), Missing fields (yellow, lists them on hover), Match found (yellow, "2 candidates"), Failed (pink, error sentence).
- **Approve** creates the student, enrolment and student number through the idempotent handoff service. After success the row moves to Done with the new student no. as a link.
- **Approve selected** only works on OK rows; the confirmation sheet states "5 will be created, 2 skipped because they need review".
- Auto-approve banner when the school setting is on: "Auto-approve is on. Only items needing review appear here."
- Failed tab: shows `lastError`, attempts, "Retry" (same idempotency key).
- Empty: "No applicants are waiting. New enrolled applications appear here." with a link to Admissions.
- Locked: if the target academic year is closed, the row shows a purple "Year closed" chip, Approve disabled.

### 3.2 Reconciliation item layout
```
+--------------------------------------------------------------------------------+
| Review possible match           APP-0415 · Omar Khalid · Grade 3 · East campus  |
| This applicant looks like a student already in the school.                      |
+--------------------------------------------------------------------------------+
| INCOMING (from admissions)    | CANDIDATE 1  (score 92)   | CANDIDATE 2  (78)   |
| Name   Omar Khalid            | Omar Khaled     ~         | Omar Khalid         |
| Arabic عمر خالد               | عمر خالد        =         | -                   |
| DOB    04 May 2018            | 04 May 2018     =         | 04 May 2019    x    |
| Gender Male                   | Male            =         | Male           =    |
| Nat.ID ...4421 (masked)       | ...4421         =         | -                   |
| Family Khalid (Hana K.)       | Khalid (Hana K.) =        | Khalid (same fam.)  |
| Status -                      | Withdrawn 2025  (grey)    | Active G2 (sibling) |
|                               | [ Link to this student ]  | [ Link to this ]    |
+--------------------------------------------------------------------------------+
| [ Create new student ]   [ Hold for later ]   Note: [ ______________________ ]  |
+--------------------------------------------------------------------------------+
```
- Columns are cards side by side on desktop; on phones they stack with the incoming card pinned at the top and a "Compare" toggle per candidate that shows only differing fields.
- Cell markers: `=` same (green tick), `~` close (yellow), `x` different (pink), `-` not available (muted). Each marker also has text for screen readers ("same", "close", "different"). Differences are highlighted with a tinted cell.
- National ID is masked; "Reveal" needs `sis.safety.view_ids` and is written to the access log.
- **Link** merges the incoming enrolment onto the chosen student (no new student). Sheet: "Link APP-0415 to student ST2403117? The enrolment will be added to their history."
- **Create new student** is allowed, but if a candidate scores 90 or more the sheet warns "A very close match exists. Create new anyway?" and requires a reason in the note box.
- **Hold** puts the item in Needs review with the note and removes it from "Waiting". It never blocks other items.
- A sibling with the same guardian phone is shown as a candidate only as "Sibling (not a match)", with the Link button disabled and a hint "Siblings are never merged."
- Concurrency: if another registrar already resolved it, the page shows a blue strip "Resolved by A. Hassan at 10:42" and disables the buttons.

### Primary action
Queue: "Approve selected". Reconciliation: one of Link or Create new (both are `btn-primary`/`btn-ghost` pair; Link is primary when the top candidate scores 90 or more, otherwise Create new is primary).

### Arabic / RTL
Candidate columns run start to end; with RTL the incoming card is on the right. Arabic names are shown for every record when present; a missing Arabic name is a muted "Not entered" chip, never an empty cell. Dates use the school calendar setting (Gregorian default) and always show a month word.

### Data (props)
Queue:
```
tab: 'waiting'|'review'|'done'|'failed'
counts: { waiting, review, done, failed }
filters: { q, campusId, gradeId, yearId }
handoffs: { data: [{ id, applicationId, applicationRef, childName, childNameAr,
   guardianName, guardianPhone, gradeName, campusName, academicYear,
   enrolledAt, state, checks: [{ key, ok, message }], missing: [string],
   candidateCount, lastError, attempts, studentId|null, studentNo|null, yearClosed }],
   links, meta }
autoApprove: bool
canApprove: bool
```
Reconcile:
```
item: { id, handoffId, status: 'open'|'resolved'|'held', resolvedBy, resolvedAt, note }
incoming: { name, nameAr, dob, gender, nationalityId, idType, idMasked, familyName,
            guardianName, gradeName, campusName, applicationRef, applicationUrl }
candidates: [{ studentId, studentNo, score, name, nameAr, dob, gender, idMasked,
               familyName, status, gradeName, sectionName, isSibling, 
               fieldMatch: { name, nameAr, dob, gender, id, family } // 'same'|'close'|'different'|'missing'
             }]
canRevealIds: bool
```
Actions: `POST /sis/handoffs/{id}/approve`, `POST /sis/handoffs/bulk-approve` `{ ids[] }`, `POST /sis/handoffs/{id}/retry`, `POST /sis/reconciliation/{id}/link` `{ studentId, note }`, `.../create` `{ reason }`, `.../hold` `{ note }`.

---

## 4. Student profile

**Route:** `/sis/students/{id}` (`Pages/Sis/Students/Show.vue`). **Who:** registrar, heads, homeroom and class teachers (only their own students), nurse, counsellor, safeguarding lead (restricted tab). Access follows `SisAccess`: a teacher with no assignment gets a 403 page "You do not teach this student."

### Layout (desktop)
```
+--------------------------------------------------------------------------------+
| < Students                                                [ Edit ] [ More v ]  |
| +------+  Omar Khalid                         ST2603117      [Active]           |
| |photo |  عمر خالد   "Omi"                    Grade 3 · Section B · East campus  |
| | 96px |  DOB 04 May 2018 (8)  Male  UAE      Year 2026-27                       |
| +------+  [Allergy: peanuts] [Medical] [Pickup restriction] [Learning support]  |
+--------------------------------------------------------------------------------+
| Overview | Family & pickup | Enrolment history | Attendance | Grades | Reports  |
| | Safety (restricted) | Documents | Audit                                         |
+--------------------------------------------------------------------------------+
|  (tab content)                                                                  |
```
Phone: header collapses to avatar, name, number and status on two lines; badges wrap below; tabs are a scrollable pill row; "Edit" and "More" move into one "Actions" button at the end of the header.

### Header
- Photo (click opens upload sheet for `sis.students.edit`), `BilingualName`, preferred name in quotes, student no (copy button), status chip (Active, Pending, Withdrawn, Transferred, Graduated, Archived), grade, section, campus, year.
- Alert badges: only those the viewer may see. A teacher sees "Allergy" and "Pickup restriction" (needed on duty) but not clinical detail. Detail is on the Safety tab and the badge `title` holds the safe summary.
- "More" menu: Move section, Withdraw or transfer, Print ID card, Print profile, Merge (admin).
- Non-active students show a grey banner below the header: "Withdrawn on 3 Nov 2026. Records are kept." plus "Reactivate" for registrars.

### Tab: Overview
Cards: Identity (names in both languages, DOB, gender, nationality, ID type and masked number, legacy IDs, custom fields), Contact and address, Current placement (grade, section, homeroom teacher, class groups list), Attendance this term (rate donut with simple numbers, last 5 days as small squares coloured by code), Latest grades (3 rows), Open items (missing documents, unpaid fee status chip from finance with "as of 18 Dec 10:42" and source, pending absence requests). Fee line is read-only.

### Tab: Family & pickup
Table of guardians from `student_guardian`: name, relationship, phone, chips (Can view, Can pickup, Emergency, Gets reports, Restricted), priority number. Restricted guardians are shown in pink outline with "Cannot view records or collect". Drag handle (or up/down buttons) to set emergency priority. "Add guardian" opens a sheet (search existing family guardians or create). Below: siblings list (links) and "Authorised pickup list" with photo, name, ID check status and valid dates. A printable "Pickup list" button for the gate.

### Tab: Enrolment history
Vertical timeline, newest at the top: each enrolment (year, grade, section, campus, dates, source CRM/direct/import, status, authority reference chip) and lifecycle events (promoted, retained, moved section with date and reason, withdrawn). Section moves show "From 3A to 3B on 12 Oct, reason: parent request, by A. Hassan". Link to the originating application if source is CRM.

### Tab: Attendance
Month calendar with coloured days (code letter inside each cell, not colour only), a summary row (present, absent, late, excused, rate), a list of absences with reason and who recorded it. Amendments show a small "edited" mark with history on tap. Teachers with `sis.attendance.edit` can amend (opens reason sheet). Export CSV.

### Tab: Grades
Period switcher. Table by course: score or band, class average (if school allows), teacher comment, status chip (Missing, Exempt, Absent). Locked period shows the purple chip. Row opens the assessment list for that course. Read-only for everyone except via the gradebook.

### Tab: Reports
List of report cards and documents: title, period, status (only Published shown to non-staff roles), revision number, Download PDF, "Issue transcript" and "Issue letter" buttons for registrar. A revision link shows why a report was re-issued.

### Tab: Safety (restricted)
Rendered only for roles with `sis.safety.view` (nurse, counsellor, safeguarding lead, designated admins). Every open of this tab writes to `sensitive_access_logs`; a top strip says "Opening this tab is logged." Content is split by permission: Medical (conditions, medication, allergies, action plan, emergency contacts) for nurse; Incidents and safeguarding notes for safeguarding lead; Learning support plan for counsellor. A user with only one of the three sees only that block. Notes are append-only with author and time. Print "Emergency card".

### Tab: Documents
Table: type, file name, uploaded by, date, expiry chip (Expired pink, Expires soon yellow). Upload, replace, download (signed URL, access re-checked on download). Admission documents imported from CRM carry a "From admissions" chip and open the application.

### Tab: Audit
Table of `sis_audit_logs` for this student: when, who, source (UI, import, API, job), action, field, before, after. Filters by source and field. Only `sis.audit.view`. Sensitive fields show "changed" without values unless the viewer can see them.

### Primary action
"Edit" (opens inline edit mode on Overview). In tab context the primary action changes: Add guardian (Family), Amend (Attendance), Issue (Reports), Add note (Safety), Upload (Documents). Only one primary button visible at a time.

### States
- Loading: header skeleton, then tab skeleton. Tabs load their own data on first open (Inertia partial reload, `only: ['tabData']`).
- Empty tab: muted sentence plus the one action ("No documents yet. Upload one.").
- Error: strip in the tab only.
- Locked: closed year or period shows purple chip and read-only fields.
- Read-only: teachers and nurses see no Edit button; fields render as text.
- No access to a tab: tab absent.

### Arabic / RTL
Header mirrors: photo on the right, badges flow right to left. Arabic name is the headline in Arabic mode; the Latin name sits below in `dir="ltr"`. Calendar weeks start from the school's first working day (Sunday for Gulf schools by default). Phone numbers LTR isolated. Print pages carry `dir` for the viewer's language.

### Data (props)
```
student: { id, studentNo, firstName, lastName, firstNameAr, lastNameAr, preferredName,
   photoUrl, dob, age, gender, nationality, idType, idMasked, legacyIds, custom: [{key,label,value}],
   status, statusLabel, campus, grade, gradeId, section, sectionId, homeroomTeacher,
   academicYear, banner: { tone, text } | null }
alerts: [{ type: 'medical'|'allergy'|'pickup'|'court'|'learning_support', label, summary }]
tabs: [{ key, label, count? }]
tab: 'overview'
can: { edit, move, withdraw, reactivate, viewSafety, viewAudit, amendAttendance, issueDocuments, uploadDocuments, revealId }
overview: { classGroups: [{ id, course, teacher }], attendance: { rate, present, absent, late, recent: [{ date, code, category }] },
   latestGrades: [{ course, score, band, period }], openItems: [{ key, label, href }],
   fees: { status, balance, currency, asOf, source } | null }
tabData: {  // loaded per tab, one key per tab
   family:     { guardians: [{ id, name, relationship, phone, canView, canPickup, isEmergency, receivesReports, restricted, priority }],
                 siblings: [{ id, name, grade, section, studentNo }], pickup: [{ id, name, photoUrl, idChecked, validFrom, validTo }] },
   history:    { enrolments: [{ id, year, grade, section, campus, startsOn, endsOn, status, source, applicationId, authorityStatus, authorityRef }],
                 events: [{ id, type, effectiveOn, reason, actor }] },
   attendance: { month, days: [{ date, code, category, label, minutes, reason, edited }], summary: { present, absent, late, excused, rate }, absences: [...] },
   grades:     { periods: [{ id, name, locked }], periodId, rows: [{ courseId, course, score, band, average, comment, status }] },
   reports:    { cards: [{ id, period, status, revision, pdfUrl, publishedAt }], documents: [{ id, type, issuedAt, url }] },
   safety:     { medical, incidents, supportPlan, emergencyContacts } /* each null if the viewer lacks the block */,
   documents:  [{ id, type, name, uploadedBy, uploadedAt, expiresAt, fromAdmissions, url }],
   audit:      { data: [{ id, at, actor, source, action, field, before, after }], links }
}
```
Actions: `PATCH /sis/students/{id}`, `POST /sis/students/{id}/photo`, `POST /sis/students/{id}/guardians`, `PATCH /sis/student-guardians/{id}`, `POST /sis/students/{id}/move-section`, `POST /sis/students/{id}/lifecycle`, `POST /sis/students/{id}/documents`.

---

## 5. Teacher attendance register (phone first, desktop per-period)

**Routes:** `/sis/attendance/registers/{id}` (`Pages/Sis/Attendance/Register.vue`), list at `/sis/attendance`. **Who:** teachers and homeroom teachers (own sections and class groups on the register date), registrar, head. This is the busiest screen in the app, so it must work with one thumb, a slow network and no network.

### 5.1 Phone layout
```
+--------------------------------+
| < 5A Homeroom        Sun 20 Dec|   sticky header
| 24 students · 22 present       |
| [ OFFLINE: 3 changes saved ]   |   banner, only when offline
+--------------------------------+
| [ All present ]  [ Reset ]     |   one tap sets everyone Present
+--------------------------------+
| (o) Aisha Hassan          [ P ]|   avatar, name, code button
| (o) Bilal Khan  [!allergy][ P ]|
| (o) Carla Diaz            [ A ]|   pink row tint when absent
| (o) Dana Saeed            [L 5]|   late with minutes
| (o) Eli Omar              [ E ]|   excused
| ...                            |
+--------------------------------+
| Absent 1 · Late 1 · Excused 1  |   summary
| [        Submit register      ]|   sticky bottom, primary
+--------------------------------+
```
- **Default:** every student starts Present (`P`, green) when the register opens. The teacher only touches exceptions. A register never submits itself.
- **Tap the code button:** cycles Present, Absent, Late, Excused, then back to Present (the first four school codes flagged `quickCycle`). The button shows the letter and has the full word as its `aria-label` and a short vibration on tap where the device supports it.
- **Swipe a row** toward the end side sets Absent; toward the start side sets Late. Swipe is a shortcut only: every action also exists as a tap, so nothing depends on gestures.
- **Long press the code button** opens the **code sheet**: all school codes (for example Present, Absent, Late, Excused, Sick, Early departure, Medical appointment) as large buttons.
- **Late:** choosing Late shows a minutes stepper in the row (5, 10, 15 quick chips plus a number field). Default is empty and Submit warns if minutes are missing ("1 late student has no minutes. Submit anyway?").
- **Reason sheet:** Absent, Excused and Early departure open a bottom sheet after the choice: reason chips (Sick, Family, Transport, Appointment, Unknown) plus a free text field, a "Parent already told us" checkbox that links to a matching `absenceRequest` when one exists (it is shown as a chip "Parent request: sick, 20 Dec"). Skipping the sheet is allowed; the row then shows a small "No reason" mark.
- **Alert marks:** a small pink badge next to the name for allergy or pickup restriction, so the teacher sees it at roll call.
- **Submit:** opens the confirm sheet: counts per category, list of absent names, Submit button. After success the register becomes Submitted (green banner with time). Office staff and the teacher can still amend with a reason (see states).
- **Absence alerts:** after Submit the sheet text says "Parents of 1 absent student will be told at 10:00" when the school's alert is on (informational only).
- A student added to the section mid-year appears with a "New" chip and a start date. A student who left shows greyed with "Left 12 Oct" and cannot be marked.

### 5.2 Offline
- A yellow banner appears when `navigator.onLine` is false: "You are offline. Changes are saved on this phone and will send when you are back online." A counter shows queued changes.
- The register data is cached when opened (service worker plus local store). Changes queue by register and student. Submit while offline is accepted and shown as "Waiting to send" (blue chip); the sync runs on reconnect.
- On sync conflict (someone else amended): a sheet lists the differing students, shows "Yours" and "Theirs", and the teacher picks per student. Nothing is overwritten silently.
- Server-side idempotency key per register change, so retries never duplicate.
- Failed sync after 3 tries: pink banner "Not sent" with Retry and "Copy summary" fallback. The home tile shows it too.

### 5.3 Desktop per-period variant
```
+--------------------------------------------------------------------------------+
| Attendance      Date [20 Dec 2026 v]   View: ( ) Day  (o) Period  ( ) Week      |
| Class [ 5A Maths v ]          Period 2 · 08:30 to 09:15 · Room 12               |
+--------------------------------------------------------------------------------+
| Student           P1 Home  P2 Maths  P3 Sci  P4 Arabic | Day total              |
| Aisha Hassan        P        [P]      P        P         Present                |
| Bilal Khan          P        [A]      -        -         Absent from P2         |
| Carla Diaz          A        [A]      A        A         Absent                 |
+--------------------------------------------------------------------------------+
| [ All present ]  [ Copy from previous period ]                [ Submit period ]|
+--------------------------------------------------------------------------------+
```
- Rows are students, columns are periods; only the column of the teacher's own period is editable (outlined), other columns are read-only context. This helps secondary teachers see who left earlier.
- Keyboard: arrow keys move between cells, `P`, `A`, `L`, `E` set codes, Enter opens the reason sheet. Click on a cell cycles like the phone.
- "Copy from previous period" prefills absent and late students (not Present), with a confirm sheet.
- Daily-mode sections (KG, primary) show a single column named "Day" (or AM and PM columns when the campus uses AM/PM).

### 5.4 Register list (`/sis/attendance`)
Today's registers for the teacher (or all, for office): class, period, teacher, status chip (Open, Submitted, Overdue, Waiting to send), counts. Filters by campus and date. "Overdue" appears after the school's cut-off time (setting). Office staff can open any register and "Remind teacher" (sends a notification).

### States
- Empty: "No registers for you today. Check the calendar." If it is a holiday: "School closed: National Day" with no register (calendar day).
- Loading: skeleton rows (24 rows).
- Error: pink strip "Could not load. Retry" and, if a cached copy exists, "Showing saved copy from 07:40".
- Locked: after the amend window (setting, default 7 days) the register is read-only with purple chip; "Request amendment" opens a form sent to the registrar.
- Submitted: rows remain editable for the teacher until cut-off, each change asks a reason and is written to `attendance_mark_changes`. Read-only for others.
- Read-only role: no buttons, only coloured chips.

### Primary action
Phone: **Submit register** (sticky). Desktop: **Submit period**.

### Arabic / RTL
Avatars on the start side (right in Arabic), code button at the end side (left). Swipe directions follow logical start and end, not left and right, and the hint text says "swipe toward the end for Absent" in words with an arrow icon that flips. Code letters shown on the button come from `label_short_en` or `label_short_ar` per code (for example ح for حاضر, غ for غائب, م for متأخر, ع for عذر); letters never collide because the Arabic set is defined per school. Minutes digits follow the numeral setting. Touch targets 44px minimum; no hover-only information.

### Data (props)
```
register: { id, date, status: 'open'|'submitted'|'overdue', session: 'day'|'am'|'pm'|'period',
   period: { id, name, start, end } | null, sectionName, classGroupName, course, room,
   takenBy: { id, name } | null, submittedAt, locked, lockReason, cutoffAt, amendUntil }
students: [{ id, name, nameAr, photoUrl, studentNo, alerts: [{ type, label }],
   mark: { code, category, minutes, reason, edited } | null,
   note: 'new'|'left'|null, leftOn, startsOn,
   absenceRequest: { id, reason, dates } | null }]
codes: [{ code, labelEn, labelAr, shortEn, shortAr, category, countsAsPresent, quickCycle, needsReason, needsMinutes, color }]
reasonPresets: [{ key, labelEn, labelAr }]
summary: { present, absent, late, excused, other }
settings: { defaultCode: 'P', alertTime: '10:00', alertsOn, offlineEnabled }
period (desktop only): { columns: [{ id, name, start, end, editable }], matrix: { studentId: { periodId: code } } }
etag: string   // for conflict detection
```
Actions: `PATCH /sis/attendance/registers/{id}/marks` body `{ changes: [{ studentId, code, minutes, reason, clientId }], etag }`, `POST /sis/attendance/registers/{id}/submit`, `POST /sis/attendance/registers/{id}/amend`, `POST /sis/attendance/registers/{id}/remind`. Conflicts return 409 with `conflicts: [{ studentId, yours, theirs }]`.

---

## 6. Timetable grid

**Route:** `/sis/timetable` (`Pages/Sis/Timetable/Index.vue`). **Who:** head, timetabler (`sis.timetable.edit`) edit; teachers and others view. Published versions are read by teachers (My day), parents and students.

### Layout (desktop)
```
+--------------------------------------------------------------------------------+
| Timetable        Version: [ Term 1 v2 ]  (Draft)      [ Approve ] [ Publish ]  |
| +- banner: DRAFT. Not visible to staff, parents or students until published. -+ |
| View: (o) Class  ( ) Teacher  ( ) Room    [ 5A v ]     Effective from 4 Jan 27  |
+--------------------------------------------------------------------------------+
|          | Sun        | Mon        | Tue        | Wed        | Thu        |     |
| P1 07:45 | Homeroom   | Maths      | English    | Maths      | Arabic     |     |
|          | Ms Noor    | Mr Ali     | Ms Jane    | Mr Ali     | Mr Sami    |     |
|          | R12        | R12        | R8         | R12        | R3         |     |
| P2 08:30 | Maths      | Science    | ...                                       |
| Break    | -------------------------------------------------------------------- |
| P3 09:50 | Islamic    | !CLASH!    | ...                                       |
+--------------------------------------------------------------------------------+
| Clashes (2)  Mr Ali is in 5A and 5B at Mon P3 · Room 12 double-booked Tue P4   |
+--------------------------------------------------------------------------------+
```
Phone (view only): day tabs (Sun to Thu) and a vertical list of periods per day; edit is desktop only, with a note "Open on a computer to edit."

### Components
- **Version bar:** version select with chips Draft (blue), Approved (yellow), Published (green), Archived (grey). Banner colour follows the state. Draft banner says it is hidden. Approved banner says "Approved by A. Hassan on 15 Dec. Publish to make it live from 4 Jan." Published shows the effective date range; a newer draft can exist at the same time ("Draft v3 in progress").
- **View switch:** Class, Teacher, Room. The selector beside it picks the section, teacher or room. A "Whole school" overview (rows = classes, columns = a single period) is a later pass.
- **Cell:** subject (bold), teacher, room, small chips for Double period, Cover, Elective. Empty cell is a dashed box with "+" in edit mode.
- **Edit:** click a cell opens a side panel: course or class group, teacher, room, repeat (every week, week A, week B), effective from/to. Drag a cell to another slot (mouse) or use "Move" in the panel. Changes to a published version are blocked; the page offers "Create a new version from published".
- **Clash highlighting:** cell border and background pink with a "!" icon and text in the panel. Clash types: teacher double-booked, room double-booked, class double-booked, teacher not available (assignment ends), room capacity below class size. A clash list under the grid links each item to the cells. Clashes block Approve, not saving the draft.
- **Bell schedule row labels:** periods come from the active `bell_schedule` for the date (normal, Ramadan, exam). Switching schedule shows the matching times; the version bar shows which schedule applies.
- **Import:** "Import CSV" in the More menu opens a mini wizard (upload, map, preview with clashes) like the SIS import (section 10).
- **Cover and swaps (single day):** "Cover" button on a cell creates a one day substitute entry, shown with a "Cover" chip. Full cover management is S11.
- **Effective dates:** "Apply from" date picker when publishing; the confirm sheet states what changes and for which classes. Past days keep the old version, so past attendance still matches its period.

### States
- Empty (no version): "No timetable yet. Create a draft from the bell schedule." with "Create draft" and "Import CSV".
- Loading: skeleton grid.
- Error: strip.
- Locked: published version is read-only with purple "Published" chip and "Create new version" button.
- Read-only role: no "+" boxes, no side panel; version select only lists the published version.

### Primary action
Draft: "Approve" (disabled with a tooltip while clashes exist). Approved: "Publish". Published: "Create new version".

### Arabic / RTL
Days run right to left in Arabic, with the first working day at the start (right). Period labels stay in the first column on the start side. Time text is LTR isolated. Teacher and room names show in the page language with the other language in the cell `title`. Print view is landscape A4, one class per page, mirrored for Arabic.

### Data (props)
```
versions: [{ id, name, status: 'draft'|'approved'|'published'|'archived', effectiveFrom, effectiveTo,
             approvedBy, approvedAt, publishedAt, clashCount }]
version: { id, name, status, ... same }
bellSchedule: { id, name, kind: 'normal'|'ramadan'|'exam', days: ['sun','mon','tue','wed','thu'],
   periods: [{ id, name, start, end, isBreak }] }
view: 'class'|'teacher'|'room'
subject: { id, label }          // the selected class, teacher or room
subjects: [{ id, label }]       // options for the select
cells: [{ id, day, periodId, courseId, course, classGroupId, classGroupName, teacherId, teacher,
          roomId, room, weekPattern: 'all'|'a'|'b', isDouble, isCover, isElective,
          clashes: [{ type, message, otherCellId }] }]
clashes: [{ id, type, message, cellIds: [] }]
lookups: { courses: [...], classGroups: [...], teachers: [...], rooms: [{ id, name, capacity }] }
can: { edit, approve, publish, import }
```
Actions: `POST /sis/timetable/versions`, `POST /sis/timetable/versions/{id}/cells`, `PATCH .../cells/{cell}`, `DELETE .../cells/{cell}`, `POST .../approve`, `POST .../publish` `{ effectiveFrom }`, `POST .../import`. Clash check is also a server call, `GET .../clashes`, returned with each save so the UI never trusts only its own check.

---

## 7. Gradebook grid

**Route:** `/sis/gradebook/{classGroup}` (`Pages/Sis/Gradebook/Show.vue`). **Who:** the teacher of that class group (enter), head of department and registrar (view, approve corrections). Desktop first; phones show a read-only student view with one assessment at a time and a "score entry" mode (one student per screen, big number pad).

### Layout (desktop)
```
+--------------------------------------------------------------------------------+
| Maths · 5A     Period [ Term 1 v ]   Scheme: Percentage (A-F bands)            |
| +- LOCKED: Term 1 closed on 12 Dec 2026. [ Request correction ] ------------+  |
| [ + Assessment ]  [ Import scores ]  [ Export ]  Show: [x] comments [ ] avg    |
+--------------------------------------------------------------------------------+
|                   | Quiz 1    | Homework | Project   | Midterm   | Term mark   |
| Category          | Quiz      | Homework | Project   | Exam      |             |
| Max score         | 20        | 10       | 40        | 100       |             |
| WEIGHT            | 10%       | 10%      | 30%       | 50%       | 100%  OK    |
| Due               | 3 Nov     | 10 Nov   | 25 Nov    | 8 Dec     |             |
|-------------------+-----------+----------+-----------+-----------+-------------|
| (o) Aisha Hassan  | 18        | 9        | 36        | 82        | 85.4 (B)    |
| (o) Bilal Khan    | 0         | [MISSING]| 30        | [ABSENT]  | 41.2 (F)    |
| (o) Carla Diaz    | [EXEMPT]  | 8        | 35        | 74        | 76.0 (C)    |
| Class average     | 15.1      | 8.2      | 33.0      | 70.5      | 72.4        |
+--------------------------------------------------------------------------------+
```
- Sticky first column (student) and sticky header rows (category, max, weight). Horizontal scroll for many assessments.
- **Weight row:** editable inputs for teachers until the period is locked. The total cell shows the sum; it turns pink with "Weights add up to 90%. Fix before locking." when not 100. Weights can also be set per category.
- **Cell states** (text chips inside the cell, not colour only):
  - Number: scored. A true zero is a plain "0".
  - **Missing** (yellow): work not handed in; the term formula treats it per school setting (counts as zero or excluded, shown in the legend).
  - **Exempt** (grey): not counted at all, not in the average.
  - **Absent** (blue): was away for the assessment; not counted, can be re-assigned a make-up date.
  - **0 vs Missing** is a main point: empty cell means "not entered yet" (white), Missing and zero are explicit choices. Tapping the cell's small status control cycles Scored, Missing, Exempt, Absent.
- **Entry:** click a cell and type; Tab and Enter move across and down; paste a column from a spreadsheet; values above max show an inline pink warning ("Max is 20") but are accepted only after "Allow over max" for extra credit assessments. Auto-save per cell with a small tick. Offline entry is not supported in the first pass (shows "Reconnect to save").
- **Comment and rubric:** a small note icon in a cell opens a popover with comment text, and a rubric picker when the assessment uses a rubric (levels per criterion).
- **Term mark column:** computed server-side with the calculation `ruleVersion` shown on hover ("Rule v3: weighted average, rounding 1 dp"). Never editable in place. Band shown beside the number.
- **Locked period banner:** purple, with who locked and when. All score cells become read-only with a lock icon on hover. "Request correction" opens the flow below.
- **Correction request flow:** from a locked cell, "Request correction" opens a sheet: student, assessment, current value, new value, reason (required), optional attachment. Submit creates a request with status Pending (yellow). The head or registrar sees it under a "Corrections" tab with side by side old and new, approve or reject with note. On approval the score changes, the term mark recalculates, the history row is written (`score_changes`), and if a report card was already published a banner on the report offers "Re-issue report". The teacher sees a "1 correction pending" chip in the header.
- **Legend** under the title: Missing, Exempt, Absent, Locked with one line each.
- **Mobile (view only):** list of students with the term mark; tap a student for assessments; "Enter scores" is a full screen mode: assessment name at top, student photo and name, big number field, Missing, Exempt and Absent buttons, Next and Back, progress "7 of 24". Works with the on-screen number pad.

### States
- Empty class group: "No students in this class yet." with link to placements.
- No assessments: "Add your first assessment." with the `+ Assessment` button; the weight row hidden.
- Loading: skeleton grid.
- Error: strip; cells that failed to save keep a pink dot and "Retry" in the header.
- Read-only: head of department sees grid with no editing; weights are text.

### Primary action
"+ Assessment" when the grid is empty; otherwise the grid itself is the work surface and the page has no primary button except "Save and lock period" (head only) at period end.

### Arabic / RTL
The grid mirrors: student column on the right, assessments run right to left. Numbers inside cells stay LTR (`dir="ltr"` on input and cell values) so "85.4" never flips. Band letters show per scheme (A or أ) from `bands[].label` and `bands[].labelAr`. Pasting from spreadsheets accepts Arabic-Indic digits and converts them. Comments can be Arabic or English; the field has `dir="auto"`.

### Data (props)
```
classGroup: { id, name, course, section, teacher, studentCount }
periods: [{ id, name, locked, lockedBy, lockedAt }]
period: { id, name, locked, lockedBy, lockedAt, lockReason }
scheme: { id, type: 'percent'|'letter'|'points'|'standards'|'rubric', ruleVersion, rounding, missingRule: 'zero'|'exclude',
          bands: [{ min, max, label, labelAr }] }
categories: [{ id, name, nameAr, weight }]
assessments: [{ id, name, categoryId, weight, maxScore, dueOn, allowOverMax, rubricId|null, published }]
weightTotal: number
students: [{ id, name, nameAr, photoUrl, studentNo, note: 'new'|'left'|null }]
scores: { [studentId]: { [assessmentId]: { value, status: 'scored'|'missing'|'exempt'|'absent'|null, comment, rubric, version } } }
termMarks: { [studentId]: { value, band, ruleVersion } }
averages: { [assessmentId]: number|null, term: number|null }
corrections: [{ id, studentName, assessmentName, oldValue, newValue, reason, status, requestedBy, requestedAt, decidedBy, decidedAt, decisionNote }]
can: { enter, editWeights, lock, requestCorrection, approveCorrection }
```
Actions: `PATCH /sis/gradebook/{cg}/scores` body `{ changes: [{ studentId, assessmentId, value, status, comment, version }] }` (409 on stale `version`), `POST /sis/gradebook/{cg}/assessments`, `PATCH .../assessments/{id}`, `POST /sis/gradebook/{cg}/periods/{p}/lock`, `POST /sis/gradebook/{cg}/corrections`, `POST /sis/gradebook/corrections/{id}/decide` `{ decision, note }`.

---

## 8. Report card: PDF layout and publish workflow

### 8.1 Bilingual PDF layout (`resources/views/pdf/report-card.blade.php`, dompdf + `Pdf::shape()`)
Per curriculum default template, sections editable (plan decision 6). A4 portrait. Two layout modes, chosen per school (`reportLayout`): **side by side** (default, one page) and **two pages** (English page, then Arabic page).

Side by side, one page:
```
+--------------------------------------------------------------------------------+
| [logo]     Al-Basma Academy                                  مدرسة البصمة [logo]|
|            Student Report Card                         بطاقة التقرير الدراسي   |
|            Term 1 · 2026-27                              الفصل الأول · 2026-27  |
+--------------------------------------------------------------------------------+
| Student   Omar Khalid                                          عمر خالد  الطالب |
| Student no ST2603117     Grade 3 · B                 الصف الثالث · شعبة ب       |
| Attendance  Present 54 · Absent 3 · Late 2            الحضور  حاضر 54 ...       |
+--------------------------------------------------------------------------------+
| Subject          Score  Grade  Teacher comment          التعليق      المادة     |
| Maths            85.4   B      Good progress ...        ...                     |
| English          78.0   C      ...                                              |
| Arabic           90.0   A      ...                                              |
+--------------------------------------------------------------------------------+
| Skills / standards (EY and primary): Meets / Exceeds / Developing               |
| Homeroom comment (English)                      تعليق معلم الصف (عربي)         |
| Signatures:  Teacher ____  Head ____  Parent ____            Issued 20 Dec 2026|
| Footer: ref REP-2603117-T1-r2   page 1 of 1   verification code / QR           |
+--------------------------------------------------------------------------------+
```
- English column block on the left, Arabic block on the right, mirrored label order in the Arabic block. Each table row holds the English label at the start side and the Arabic label at the end side so a row reads either way. Subject names come from `subjects.name_en` and `name_ar`.
- Two-page mode: page 1 is the same content in English LTR, page 2 the same in Arabic RTL, with the other language's name in the header only.
- Arabic text is shaped (`Pdf::shape()`), uses IBM Plex Sans Arabic, 11pt body, headings 14pt. Numbers use the school numeral setting. A test renders a sample with Arabic and checks the glyphs are not isolated letters.
- Blocks come from `report_templates.sections` (header, student, attendance, grades table, skills, comments, signatures, footer). Admin can hide a block, reorder, and edit its labels in both languages. British (term + grade bands) and American (letter + GPA) default layouts exist.
- Revision: reissued reports show "Revision 2, replaces revision 1 of 12 Dec" in the footer; old revisions stay downloadable by staff.
- Colour is minimal (brand primary for headings and table header) so it prints well in greyscale.
- Draft watermark "DRAFT" diagonal across the page when status is not Published.

### 8.2 Review, approve and publish workflow screen
**Route:** `/sis/reports/{period}` (`Pages/Sis/Reports/Workflow.vue`) and one report at `/sis/reports/cards/{id}`. **Who:** homeroom teacher (comments), class teachers (marks only), head and registrar (approve and publish).

Statuses: Draft, In review, Approved, Published. Revisions after publish create Revision n+1 in Draft.

```
+--------------------------------------------------------------------------------+
| Report cards · Term 1 · Grade 3 B                  [ Approve selected ]        |
| Progress:  Draft 3 > In review 18 > Approved 3 > Published 0   (bar)           |
| [ Grade v ] [ Section v ] [ Status v ] [ Search ]       Blocking issues (4) v   |
+--------------------------------------------------------------------------------+
| [ ] Student          Marks   Comments  Attendance  Status       Action          |
| [ ] Aisha Hassan     6/6 OK  EN+AR OK  OK          In review    [Open]          |
| [ ] Bilal Khan       5/6 !   Missing   OK          Draft        [Open]          |
| [ ] Carla Diaz       6/6 OK  EN only ! OK          Approved     [Preview]       |
+--------------------------------------------------------------------------------+
| Selected (3): [ Send for review ] [ Approve ] [ Publish to parents ] [ Return ] |
+--------------------------------------------------------------------------------+
```
- **Readiness checks** per report (all must be OK to Approve): marks complete for every course, period locked, attendance computed, comment present in both languages when the school requires both, no pending corrections. Failing checks show as chips and in the "Blocking issues" list with a link to fix (gradebook, comment box).
- **Single report page:** left a live PDF preview (iframe of the draft PDF, English and Arabic tabs or side by side), right a panel with comment boxes (English, Arabic, `dir="auto"`), a "Suggest comment" button when AI is on (draft only, shown with the AI mode badge, teacher must edit and save), history of revisions, and the workflow buttons.
- **Workflow buttons by role:** teacher "Send for review"; head "Approve" or "Return with note"; registrar or head "Publish". Publishing opens a confirm sheet: "Publish 18 reports? Parents and students will see them now. Notify guardians by their preferred channel." with a toggle "Notify" (default on, shows the channel counts).
- **Unpublish** (withdraw a published report) needs a reason and creates an audit row; the parent view shows nothing until re-published.
- **Bulk PDF download** (zip) for printing; progress chip while generating.
- Locked: Approved and Published cards cannot be edited; "Create revision" is offered.
- Read-only: a class teacher sees the status but no workflow buttons.
- Empty: "No report cards yet. Open the period and click Generate drafts." (button `Generate drafts` creates a draft per active student).
- Loading: skeleton rows. Error: failed PDF render shows a pink chip "PDF failed" with Retry; the row stays usable.

### Primary action
"Approve selected" for heads, "Send for review" for teachers, "Publish to parents" at the Approved stage.

### Arabic / RTL
The workflow screen mirrors as a normal table. The preview iframe has its own direction as designed in the PDF. Comment boxes: English box is `dir="ltr"`, Arabic box `dir="rtl"`; both are labelled in both languages.

### Data (props)
Workflow:
```
period: { id, name, locked }
filters: { gradeId, sectionId, status, q }
statusCounts: { draft, review, approved, published }
cards: { data: [{ id, studentId, studentName, studentNameAr, section, status, revision,
   checks: { marks: { ok, done, total }, comments: { ok, en, ar }, attendance: { ok }, corrections: { ok } },
   pdfUrl, publishedAt }], links, meta }
issues: [{ cardId, studentName, kind, message, href }]
can: { comment, sendForReview, approve, publish, unpublish, generate }
settings: { requireBothLanguages, notifyDefault, layout: 'side_by_side'|'two_pages' }
notifyCounts: { whatsapp, sms, email, none }
```
Single card:
```
card: { id, status, revision, student, period, comments: { en, ar, homeroomEn, homeroomAr },
        previewUrl, revisions: [{ revision, createdAt, createdBy, reason, pdfUrl }], returnNote }
aiEnabled: bool
```
Actions: `POST /sis/reports/{period}/generate`, `PATCH /sis/reports/cards/{id}`, `POST /sis/reports/cards/transition` `{ ids[], to, note, notify }`, `POST /sis/reports/cards/{id}/revision` `{ reason }`, `GET /sis/reports/cards/{id}/pdf`, `POST /sis/reports/{period}/zip`.

---

## 9. Year-end rollover preview

**Route:** `/sis/rollover` (`Pages/Sis/Rollover/Index.vue`). **Who:** registrar and school admin (`sis.rollover`). Uses a `Wizard` for the first part (pick years, review, apply), then a progress view.

### Wizard steps
1. **Choose years:** from year (current) and to year (draft or new). Warns when the target year has no grades or sections ("Create sections first" link). Shows readiness checks: all report cards published, registers submitted, re-enrolment cycle closed, backup taken (button "Take backup now" runs `sis:backup`).
2. **Preview** (the main screen below).
3. **Apply** with confirmation and progress.
4. **Result** with retry for failed items. Steps 2 and 3 are required (no Skip); step 1 checks can be overridden with an admin checkbox and reason.

### Preview layout (desktop)
```
+--------------------------------------------------------------------------------+
| Rollover 2026-27 > 2027-28           Backup taken 20 Dec 09:12 OK              |
| Summary: Promote 318 · Retain 12 · Graduate 40 · Withdraw 9 · Needs decision 6 |
| [ Grade v ] [ Section v ] [ Action v ] [ Not returning ]   [ Search ]          |
| Bulk: [ Set action v ] [ Set next section v ]  (applies to 14 selected)        |
+--------------------------------------------------------------------------------+
| [ ] Student          Now         Proposed action   Next grade / section   Why  |
| [ ] Aisha Hassan     G3 B        [Promote v]       G4 [Auto v]       Re-enrol OK|
| [ ] Bilal Khan       G3 B        [Retain v]        G3 [A v]          Marks low  |
| [ ] Carla Diaz       G5 A        [Promote v]       G6 [Auto v]       NOT RETURNING!|
| [ ] Dana Saeed       G12 A       [Graduate v]      -                 Final year |
| [ ] Eli Omar         G7 C        [Needs decision]  -                 No re-enrol|
+--------------------------------------------------------------------------------+
| Capacity: G4 sections A 22/24, B 24/24 FULL    [ Open section planner ]        |
|                    [ Cancel ]            [ Apply 336 changes ]                  |
+--------------------------------------------------------------------------------+
```
- **Proposed action select:** Promote, Retain, Graduate, Withdraw, Transfer out, Needs decision. Defaults come from rules: next grade exists and re-enrolment confirmed means Promote; final grade means Graduate; re-enrolment "not returning" means Withdraw (shown as a suggestion, yellow, never applied silently); no re-enrolment record means Needs decision (pink).
- **Next section:** Auto (balanced by seats, honours siblings together setting) or a chosen section; sections at capacity show FULL and cannot be picked without an override reason.
- **Bulk change:** select rows (select all in filter, with a "Select all 318 matching" link) and set action or section in one step. A confirm sheet shows the count.
- **Row warnings:** overdue fees (info only, from finance projection), pending corrections, open absences; shown as small chips, never blocking.
- **Apply:** blocked while any "Needs decision" row exists unless "Leave as is" is chosen for them. Confirm sheet: counts per action, "A backup was taken at 09:12", "You can retry failed items; nothing is applied twice."
- **Progress view:** a bar with counts (Done, Failed, Waiting), live updates every 3 seconds (polling), chunked processing in a queue. A running run shows a yellow banner on the SIS home and blocks a second run. Cancel stops after the current chunk.
- **Result:** summary with Done, Failed and "Download results (CSV)". Failed table: student, action, error sentence ("No capacity in G4 B"), buttons Retry row, Change action. "Retry all failed" button. Rerunning applied items does nothing (idempotent per item). Prior-year reports and registers still open under the old enrolment.
- **Renewal write-back:** after apply, a note "Re-enrolment records updated for 298 families" with a link to the cycle.

### States
- Empty: "No active students to roll over for this year."
- Loading: skeleton table; large lists page server-side (50 rows) with filters applied server-side.
- Error on load: strip with Retry. Error during apply: the progress view stays and the failed count rises; the page never loses the run.
- Locked: a completed run is read-only (purple "Applied on 21 Dec by A. Hassan"); a "Run correction" link is not offered, use lifecycle events on individual students.
- Read-only: heads without `sis.rollover` can open the preview but not the buttons.

### Primary action
Preview: "Apply N changes". Progress: none (watch). Result: "Retry all failed" when there are failures, otherwise "Finish".

### Arabic / RTL
Table mirrors; the action select and section select keep their labels in both languages (`Promote / ترقية`). "G4" style labels come from grade names with Arabic names. Progress bar fills from the start side (right in RTL). Capacity text keeps numbers LTR.

### Data (props)
```
run: { id, status: 'preview'|'applying'|'done'|'failed'|'cancelled', fromYear, toYear, createdBy, startedAt, finishedAt,
       progress: { total, done, failed, waiting } } | null
years: { from: { id, name }, to: { id, name } | null, options: [{ id, name, status }] }
readiness: [{ key, label, ok, detail, href, overridable }]
backup: { takenAt, ok } | null
summary: { promote, retain, graduate, withdraw, transfer, needsDecision }
filters: { gradeId, sectionId, action, notReturning, q }
items: { data: [{ id, studentId, studentName, studentNameAr, studentNo, fromGrade, fromSection,
   proposedAction, chosenAction, nextGradeId, nextGrade, nextSectionId, nextSection, reason,
   warnings: [{ key, label }], status: 'pending'|'applied'|'failed', error }], links, meta }
capacity: [{ gradeId, grade, sections: [{ id, name, used, max, projected }] }]
actions: ['promote','retain','graduate','withdraw','transfer','decision']
can: { apply, override }
```
Actions: `POST /sis/rollover` `{ fromYearId, toYearId }` (creates preview), `PATCH /sis/rollover/{run}/items` `{ ids[], action?, sectionId?, reason? }`, `POST /sis/rollover/{run}/apply`, `GET /sis/rollover/{run}/status` (polling JSON), `POST /sis/rollover/{run}/retry` `{ ids? }`, `POST /sis/rollover/{run}/cancel`, `GET /sis/rollover/{run}/results.csv`.

---

## 10. Import wizard

**Route:** `/sis/import` (`Pages/Sis/Import/Wizard.vue`), history at `/sis/import/batches`. **Who:** registrar and admin (`sis.import`). Built on `Wizard.vue` and the Lead Intake import look. Handles students, guardians, student-guardian links, classes, enrolments and history. Also the way to start a school with SIS without admissions (S9).

### Steps
1. **Type and template:** pick what to import (Students, Guardians, Family links, Classes and sections, Enrolments, Marks history). "Download template" (XLSX) per type with one sample row and a notes sheet. A "Start from scratch" school sees a recommended order list: Classes, Students, Guardians, Links, Enrolments.
2. **Upload:** drop zone (XLSX or CSV, max size shown), file name and size after choosing, encoding check (UTF-8 with Arabic). Parsing errors show "This file could not be read" with the reason.
3. **Map columns:** each file column on the left, a SIS field select on the right (for example `student_no`, `first_name_ar`, `dob`, `guardian_phone`, `custom.*`). Previously approved mappings are pre-filled with an "Approved before" chip; unmapped columns show "Ignore" as default; required fields not mapped show a pink "Required" chip. "Save this mapping" checkbox. Date format select (DD/MM/YYYY, MM/DD, ISO) with a three-sample preview to prove it.
4. **Preview and duplicates (optional to skip? no, required):** summary chips (New, Update, Duplicate candidate, Error, Skip) with counts as filters. Table: Row, key fields, Outcome chip, Reason. Rows flagged **Duplicate candidate** open a side panel with the incoming row beside up to 3 candidates (same as the reconciliation compare in section 3) and a per row choice: Link to this student, Create new, Skip. Bulk "Skip all duplicates" and "Link all exact matches" buttons. Errors list the cell, the problem and the fix hint ("DOB 31/02/2018 is not a date"). "Download corrected rows" gives an XLSX with only error rows and an Error column.
5. **Import and results:** progress bar, then per row result table: Row, Result (Created, Updated, Skipped, Failed), created ids (links), error. Totals card. "Download results", "Download failed rows".

### Resume
- A batch is saved after the upload and after each step (status Draft). "Resume" appears on the history page and as a banner on step 1 ("You have an unfinished import from 18 Dec: students.xlsx, step 3. Resume or discard").
- Each row has a hash. Re-uploading a corrected file in the same batch skips rows that already succeeded (shown as "Already imported" quiet chip) and only processes failed or new rows.
- A crashed or closed browser during step 5 is safe: the job continues server-side and the page reconnects to the progress poll.
- Rollback: for batches in the last 7 days, "Undo this import" is offered if no one has edited the created records since (sheet lists what will be removed). A backup is taken automatically before bulk imports above 200 rows.

### Components and states
- Stepper at top (Wizard component), each step labelled; Back and Next at the bottom; Next disabled until the step is valid, with the reason in muted text beside it.
- Sticky footer on phones: "Import 38 rows" primary, Cancel ghost. The wizard works on phones but the mapping step is a vertical list and shows a hint that a computer is easier.
- Empty history: "No imports yet. Start with the Students template."
- Loading: parse spinner with row count. Error: pink strip with Retry.
- Locked: a batch in Importing state is read-only; closed academic year blocks enrolment imports into it.
- Read-only role: sees history and results only.

### Primary action
"Next" on each step; "Import N rows" on step 4.

### Arabic / RTL
Column headers in files may be Arabic or English; header matching tries both and shows the guess. Mapping layout puts file columns on the start side in both directions. Names import as Arabic and Latin separately; a name written in Arabic in the English column is detected and a yellow "Looks like Arabic" suggestion is offered. Row numbers and cells with IDs LTR isolated.

### Data (props)
```
types: [{ key, label, templateUrl, order }]
batch: { id, type, status: 'draft'|'mapped'|'previewed'|'importing'|'done'|'failed',
         fileName, fileSize, rowCount, step, createdAt, createdBy, canUndo, undoUntil } | null
columns: [{ index, header, sample: [string], suggestedField, approvedBefore }]
fields: [{ key, label, required, group }]
mapping: { [columnIndex]: fieldKey|null }
dateFormats: [{ key, label, sample }]
preview: { counts: { new, update, duplicate, error, skip, already }, rows: { data: [{ rowNumber, key, outcome, reason, errors: [{ column, message }],
            candidates: [{ studentId, studentNo, name, score, dob, fieldMatch }], choice }], links, meta } }
progress: { total, done, failed }   // polled from GET /sis/import/{id}/status
results: { data: [{ rowNumber, result, ids: [{ type, id, url }], error }], totals: { created, updated, skipped, failed } }
resumable: [{ id, type, fileName, step, updatedAt }]
```
Actions: `POST /sis/import` (upload), `PUT /sis/import/{id}/mapping`, `POST /sis/import/{id}/preview`, `PATCH /sis/import/{id}/rows/{row}` `{ choice }`, `POST /sis/import/{id}/run`, `POST /sis/import/{id}/undo`, `GET /sis/import/{id}/corrected.xlsx`.

---

## 11. Parent portal: child view (phone first)

**Route:** `/parent/children/{student}` (`Pages/Parent/Child.vue`), linked from the existing parent dashboard child cards when SIS is on for the school. **Who:** guardians through `student_guardian.can_view` and not `restricted`. A restricted guardian never reaches the child's page (404, not 403, so it does not reveal the child). Follows `Parent/Dashboard.vue`: sticky white header, `max-w-xl`, cards, big touch targets, bottom tab bar on phones.

### Layout (phone)
```
+--------------------------------+
| Al-Basma Academy        EN/AR  |   sticky header
| [ Omar ] [ Lina ] [ Sara ]     |   sibling switcher (chips with photo)
+--------------------------------+
| Omar Khalid · Grade 3 B        |
| ST2603117                      |
+--------------------------------+
| TODAY                          |
| [ Present ]  arrived 07:42     |
| Next: Maths, Room 12, 09:20    |
+--------------------------------+
| Absence? [ Tell the school ]   |
+--------------------------------+
| TIMETABLE (today, tap for week)|
| 07:45 Homeroom · Ms Noor       |
| 08:30 Maths · Mr Ali           |
| ...                            |
+--------------------------------+
| LATEST GRADES                  |
| Maths   85  B   Quiz 1  3 Dec  |
| English 78  C   ...            |
| [ See all ]                    |
+--------------------------------+
| REPORTS                        |
| Term 1 report  Published  [PDF]|
+--------------------------------+
| NOTICES (2 new)                |
| School closed 23 Dec ...       |
+--------------------------------+
| Home | Attendance | Grades | More|   bottom tab bar
+--------------------------------+
```
Desktop: same single column, `max-w-xl` centred (portal stays narrow); tabs sit at the top as pills.

### Components
- **Sibling switcher:** chips with photo and first name; only children the guardian may view. Active chip filled with `brand-primary`. Switching keeps the same tab. If a guardian has one child the switcher is hidden.
- **Today card:** status chip (Present, Absent, Late, Excused, Not yet marked, No school today) in plain language; the time of register submission; for absent days the reason and a "Add a reason" link if the school allows. Source line "Updated 09:12".
- **Absence request:** button opens a sheet: from and to dates (default today), reason chips (Sick, Appointment, Family, Other), note, optional attachment (doctor note). Submit creates `absence_requests` (Pending) and the register shows a "Parent request" chip to the teacher. Confirmation text: "The school has your request. You do not need to call." A list of earlier requests with status chips (Pending, Accepted, Declined with reason).
- **Timetable:** today by default, tab for week (day pills Sun to Thu). Only published versions. Cover changes show "Changed today: Mr Sami covers Arabic".
- **Latest grades:** only assessments the teacher published and periods not hidden. Shows score, band, class average only when the school allows. Missing, Exempt, Absent chips appear in plain wording ("Not handed in", "Not counted", "Away"). Does not show unpublished term marks.
- **Reports:** only Published report cards; Download PDF opens the signed URL; shows revision note "Updated on 18 Dec". A new report triggers a badge on the tab.
- **Notices:** school and class notices addressed to this child's audience, newest first, unread dot; tap expands. Read receipts recorded.
- **Fees link:** if the school shows fees to parents, one line "Fees: 1 unpaid invoice" linking to the existing fees page (read-only projection; source and time stated).
- **Language:** EN/AR toggle in the header as existing pages do.
- **Bottom tab bar:** Home, Attendance (calendar month and request list), Grades, More (timetable, reports, notices, fees, preferences). Tabs have icons plus text, 56px high.

### States
- Empty today (weekend or holiday): "No school today: National Day."
- No data yet: "Grades will appear here when teachers publish them."
- Loading: skeleton cards. Error: card-level strip with Retry; Today still shows if grades fail.
- Locked/read-only: the portal is read-only apart from absence request and notices. If the child is withdrawn: grey banner "Omar left the school on 3 Nov. Past reports remain available." and the Today and Timetable cards are hidden.
- Access ended: guardian removed or restricted gets a 404.

### Primary action
"Tell the school" (absence request) on the Home tab, because it is the most frequent parent action. Other tabs have no primary button.

### Arabic / RTL
Layout is `dir="rtl"` from the shared `dir` prop. Bottom tab order mirrors (Home at the right). Child names show in Arabic first when the page is Arabic. Times and dates use the school numeral setting; "Updated 09:12" becomes "آخر تحديث 09:12" with the time LTR isolated. Chips keep short words so they fit a 360px phone.

### Data (props)
```
guardian: { id, name }
schoolName
children: [{ id, name, nameAr, photoUrl, grade, section }]      // switcher
child: { id, studentNo, name, nameAr, photoUrl, grade, section, campus, status, leftOn }
tab: 'home'|'attendance'|'grades'|'more'
today: { date, state: 'present'|'absent'|'late'|'excused'|'unmarked'|'no_school', label, reason, submittedAt,
         holidayName, nextClass: { title, room, start } | null }
absenceRequests: [{ id, from, to, reason, note, status, decisionNote, createdAt }]
absenceReasons: [{ key, labelEn, labelAr }]
attendanceMonth: { month, days: [{ date, category, label }], summary: { present, absent, late, excused } }
timetable: { effectiveFrom, today: [{ start, end, title, teacher, room, isCover, changeNote }],
             week: { sun: [...], mon: [...] } } | null
grades: [{ id, course, assessment, score, maxScore, band, status, publishedAt, average, comment }]
reports: [{ id, title, period, publishedAt, revision, revisionNote, pdfUrl, isNew }]
notices: [{ id, title, body, postedAt, isRead, audience }]
fees: { status, unpaidCount, asOf, source, href } | null
settings: { showAverages, showGradesRaw, allowAbsenceRequests, alertTime }
```
Actions: `POST /parent/children/{student}/absence-requests`, `POST /parent/notices/{id}/read`, existing PDF download with signed URLs checked again on request.

---

## 12. Student portal home (phone first)

**Route:** `/student` (`Pages/Student/Home.vue`), own login guard (`student`), own login page. Available from the grade set in settings (default Grade 6). **Who:** students, strictly their own record. Shows only published items. Younger-feeling but plain: large type, few words, no data the school did not publish.

### Layout (phone)
```
+--------------------------------+
| Al-Basma Academy        EN/AR  |
| Hi Omar                        |
| Grade 3 B · Sunday 20 Dec      |
+--------------------------------+
| NEXT CLASS                     |
| 09:20  Maths                   |
| Room 12 · Mr Ali   in 25 min   |
+--------------------------------+
| TODAY                          |
| 07:45 Homeroom   Ms Noor       |
| 08:30 Science    Ms Jane       |
| 09:20 Maths      Mr Ali   <-   |
| 10:15 Break                    |
| ...                            |
+--------------------------------+
| MY ATTENDANCE                  |
| This term 94%   (3 absences)   |
| [Mon P][Tue P][Wed A] ...      |
+--------------------------------+
| NEW GRADES                     |
| Maths Quiz 2    18/20          |
| English essay   B+             |
| [ All grades ]                 |
+--------------------------------+
| NOTICES                        |
| Sports day moved to Thursday   |
+--------------------------------+
| My report: Term 1 [Download]   |
+--------------------------------+
| Home | Timetable | Grades | Me |
+--------------------------------+
```

### Components
- **Next class card:** computed from the published timetable for the current time; countdown in minutes; after the last class shows "Done for today". Weekend or holiday: "No school today" and the next school day.
- **Today list:** periods with subject, teacher, room; the current period highlighted with `brand-primary/10` background and a "Now" chip. Cover or room changes marked "Changed".
- **My attendance:** term rate and the last 10 days as small squares with code letters. Read-only; students cannot change anything or request absences (parents do that). If the school hides attendance for students the card is not rendered.
- **New grades:** published assessments in the last 14 days, with status words in plain language. A "Not handed in" status appears as a gentle chip, not red. Unpublished and term marks are hidden until the report is published.
- **Notices:** those addressed to the student's grade, section or school. Mark as read on open.
- **Report:** published reports only; PDF download.
- **Me tab:** name (both languages), student no, grade and section, teacher, language switch, change password, Log out. No guardian or medical data is shown.
- **Digital ID** (S12): a "Show my ID" card with photo, name, number, QR, available offline. Later pass; the layout reserves the slot in the Me tab.
- **Sign-in:** student number plus password or code from the school, first login forces a password change (screen with strength hints). Locked after 5 attempts for 15 minutes (message is plain: "Ask your teacher to reset your code").

### States
- Empty (no timetable published): "Your timetable is not ready yet."
- Loading: skeleton cards. Error: card-level strip with Retry.
- Read-only: the whole portal. Anything that looks like an action is a link to view.
- Withdrawn or graduated: login shows "Your account is closed. Contact the school office." and no data.
- Parent preferences can hide grades from students (`allowStudentGrades` on the school or student); then the Grades tab says "Your school has not turned this on."

### Primary action
None. This is a read screen. The most prominent element is "Next class".

### Arabic / RTL
Same as the parent portal: `dir` from the server, tab bar mirrors, Arabic names first in Arabic mode, numbers per numeral setting, times isolated LTR. Greeting uses the student's preferred name if set, with a gender-neutral phrase in Arabic ("أهلاً").

### Data (props)
```
student: { id, name, nameAr, preferredName, studentNo, grade, section, homeroomTeacher, photoUrl, status }
today: { date, isSchoolDay, holidayName, nextSchoolDay, periods: [{ id, start, end, title, teacher, room, isBreak, isCover, changeNote }] }
nextClass: { title, teacher, room, start, minutesUntil } | null
attendance: { rate, absences, recent: [{ date, label, category }] } | null
grades: [{ id, course, assessment, score, maxScore, band, status, publishedAt }]
reports: [{ id, title, period, publishedAt, pdfUrl, isNew }]
notices: [{ id, title, body, postedAt, isRead }]
settings: { showAttendance, showGrades, locale, numerals }
mustChangePassword: bool
```

---

## Cross-cutting notes for coding agents

- **One shared lang file per lane** (`resources/js/lang/sis-*.js` or the existing pattern), English and Arabic keys added together. A page with an untranslated key is not done.
- **Never trust the browser:** every list, tab and file link goes through the same `SisAccess` policy on the server. Props named `can` are for showing buttons, not for security.
- **Money and fees** are always a read-only projection with `source` and `asOf`.
- **Safe summaries:** alert badge text must not carry diagnosis detail; only the Safety tab does.
- **Accessibility:** every colour state has a text label, tap targets are at least 44px on phones, focus rings are kept (`focus:border-brand-primary`), sheets trap focus and close on Escape, and the register works with a screen reader (`aria-label` on code buttons, `aria-live` on counters).
- **Performance:** lists page at 50 rows; gradebook and rollover load rows with eager relations; the register payload is one request for up to 40 students.
- **Tests that map to these screens:** SIS off returns 404 on all of them (screen 1), one handoff creates one student (3), teacher sees only own section (4, 5), amended absence keeps history (5), corrected mark keeps history (7), Arabic PDF renders (8), rollover rerun does not duplicate (9), corrected import re-upload does not duplicate (10), parent of child A cannot open child B (11), student sees only published items (12).
