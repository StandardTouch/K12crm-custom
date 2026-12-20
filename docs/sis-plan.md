# Phase 5 (SIS): implementation plan

Standard Touch School CRM, Phase 5 (SIS). Called "Phase 5 (SIS)" in PR titles and docs. Written 20 Dec 2026 against `main` at 6537d2d.
Source spec: StandardTouch_K12_SIS_Feature_Specification.md (SIS-01 to SIS-42, SIS-A01 to A13).

Model routing for this work: plan on Opus, key screens designed on Sonnet, all coding on Haiku,
coding done by a swarm of parallel agents (section 7).

Items marked **[assumed]** are defaults I picked until Hamzah answers. Items marked
**[unverified]** depend on an outside system nobody has tested against yet.

---

## 1. Repository inventory

What the CRM already has, and what the SIS does with it.

| Area | What's there now | SIS call |
| --- | --- | --- |
| Tenancy | `BelongsToSchool` global scope, `Tenant` resolves school from session, URL slug (`/s/{school}`) or parent guard. Spatie team = school. | **Reuse.** Every SIS table gets `school_id` and the trait. Campus isolation is new (see 4.3). |
| Schools | `schools.settings` JSON, `School::setting()`, country presets in `Support/Countries`, `SchoolSetup` service. | **Extend.** Add `sis_enabled`, `sis_enabled_at`, `sis_enabled_by` columns (a real column, so jobs and queries can filter cheaply). SIS defaults live under `settings.sis.*`. |
| Admin level | No platform owner role. Highest is "Group administrator" (view only) and "School administrator" (`*`). | **Build.** Platform admin flag on users + a `/platform/schools` page with one SIS switch per school **[assumed, Q1]**. |
| Roles | `Support/Access` constants, `*.view` style wildcards, custom roles (P4). No teacher role. | **Extend.** New permission module `sis.*` and roles Teacher, Homeroom teacher, Head of department, Registrar, Nurse, Counsellor, Safeguarding lead, Student. |
| Student | `students` (name, DOB, gender, nationality, encrypted national ID and passport, previous school), tied to `family_id`. | **Extend.** Add permanent `student_no`, Arabic names, preferred name, photo, legacy IDs, custom fields, ID type. Enrollment state goes in a new table, not on the student. |
| Family / guardian | `families`, `guardians` (parent login guard, `can_view`, `can_pay`). Parent sees every child in the family. | **Extend.** New `student_guardian` link table with per-child rights (view, pickup, emergency, restricted). Parent access resolves per child once SIS is on. |
| Campus, grade, curriculum | `campuses`, `grades` (with curriculum), `curricula` (P4). | **Reuse** and extend with academic years, terms, grading periods. |
| Sections | `sections` (campus, grade, academic_year int, max seats, teacher_id) used by admissions seat planning (P4.4). | **Extend.** Becomes the SIS homeroom/section. Add `academic_year_id`, `room_id`, `is_homeroom`. Keep the int column so admissions keeps working. |
| Admissions | `applications.stage`, `Pipeline` moves to Enrolled and calls `SisExport` (fake / csv / webhook) + ERPNext push. `sis_sync_logs`. | **Extend.** When SIS is on, Enrolled puts the application in the SIS handoff queue instead of (or as well as) the outside export. When off, nothing changes. |
| Re-enrolment | `reenrolment_cycles/records` (P3). | **Extend.** Rollover reads confirmed / not returning; SIS writes renewal status back. |
| Finance | invoices, payments, instalments, receipts, statements, credit notes, ERPNext connector. | **Reuse** for SIS-17 fee visibility (read-only projection + source + timestamp). |
| Comms | `Messaging`, channels (WhatsApp Meta / Twilio / Unifonic, SMS, email), `MessageTemplates`, contact preferences, saved audiences. | **Reuse** for attendance alerts and notices (SIS-11). |
| Imports | `LeadImport` (CSV/xlsx, preview, confirm), `XlsxReader`, `XlsxWriter`. | **Extend** pattern into a resumable SIS import with per-row results (SIS-19). |
| PDF | dompdf + `Pdf::shape()` for Arabic, `ApplicationPdfMerger`. | **Reuse** for report cards, transcripts, letters. Arabic output checked in a test. |
| Gov export | `GovExport` (placeholder Noor/Madares layout). | **Extend** into per-authority profiles with versions and submission tracking (SIS-18, section 6). |
| Audit | `sensitive_access_logs`, security page (P4). | **Extend** with a general `sis_audit_logs` (actor, source, before/after). |
| AI | `Ai` service with master switch + per-feature switches, Hermes per school. | **Extend** with SIS features (report comment drafts, attendance summary), off by default, scoped data only. |
| Portals | Parent portal (Inertia, mobile friendly, preferences, fees, tickets, re-enrolment). | **Extend** with sibling switcher, attendance, timetable, grades, reports. **Build** a student portal guard. |
| Tests | 109 Pest feature files, MariaDB, ~140 s full run. | **Extend.** Each SIS PR adds its own feature tests; acceptance scenarios in section 9 become tests. |
| Routes / nav | One `routes/web.php` (400 lines), nav array in `AppLayout.vue`. | **Change.** SIS routes in their own `routes/sis.php` (and parent/student files) so parallel agents don't collide. SIS nav group only shows when SIS is on. |

Gaps to build from scratch: academic years and terms, subjects and courses, class groups, staff
assignments, timetable, attendance, gradebook, report cards, lifecycle and rollover, safety records,
student portal, registrar, SIS import, integration outbox, and everything in the Important tier.

## 2. Data ownership and the CRM/SIS seam

| Record | Owner | Notes |
| --- | --- | --- |
| Inquiry, lead, campaign, application, offer, admissions documents | CRM | Unchanged. Attribution stays in CRM. |
| Student identity (`students`) | Shared table, SIS owns after handoff | Same row. CRM keeps reading name/DOB. After handoff, edits to identity go through SIS audit. |
| Enrollment, placement, roster, attendance, marks, reports, lifecycle | SIS | New tables. |
| Family, guardian | Shared | Same rows. SIS adds the per-child link table. Duplicate review is a shared queue. |
| Invoices, payments | Finance (CRM finance or ERPNext) | SIS shows a read-only projection. |
| Authority registration | Government platform | SIS stores references and outcomes, separate from internal enrollment state. |

### Enrollment handoff (SIS-04, SIS-21)

1. Application reaches **Enrolled** (or a registrar picks an approved application) and the school has SIS on.
2. A `sis_handoffs` row is created with `idempotency_key = "app:{application_id}"` (unique index). A replay or a second concurrent call hits the unique key and returns the existing row.
3. Registrar approves the handoff (or auto-approve if the school turns that on **[assumed: manual approval by default, Q11]**).
4. In one transaction with a row lock: validate campus, academic year, grade, required fields; search for the student (application's `student_id` first, then same family + name + DOB, then national ID). Clear match links, no match creates, two-or-more or a sibling clash goes to the **reconciliation queue** and stops there.
5. Create the `enrollment` (unique on `application_id`) and the student's `student_no`.
6. Write `applications.sis_enrollment_id`, log to `sis_audit_logs` and to `sis_sync_events` (outbox) with status. CRM screens show "In SIS: active / pending review / failed".
7. Authority registration is tracked separately on the enrollment (`authority_status`, `authority_ref`).

Siblings sharing one guardian phone never merge: matching is by student, never by guardian.

Failure and recovery: every outside write (webhook SIS, ERPNext, LMS, messaging) goes through `sis_sync_events` with attempts, last error and a Retry button. Retries reuse the idempotency key.

Rollback: SIS tables are all new, and the columns added to existing tables are nullable. Turning SIS off for a school hides it and stops jobs but never deletes data. Each migration has a working `down()`.

Possible clashes with work underway: `sections` (P4.4 seat planning) and `reenrolment` (P3). Both are extended, not replaced, and their tests must stay green.

## 3. Module switch (SIS-01)

- `schools.sis_enabled` (bool, default false), `sis_enabled_at`, `sis_enabled_by`.
- Platform admin page `/platform/schools`: list of all schools with an SIS toggle, the date it was turned on, and a "load SIS demo data" button. Only users with `users.is_platform_admin` see it **[assumed, Q1]**.
- Enforcement in four places: `EnsureSisEnabled` middleware on every SIS route (staff, parent, student, API); `Sis::assertEnabled()` at the top of every SIS service entry point; scheduled SIS jobs loop over `School::where('sis_enabled', true)` only; nav and portal widgets read a shared `sisEnabled` prop.
- Turning it off: SIS pages return 404 for that school, jobs skip it, data stays.

## 4. Data model (new tables)

All tables carry `school_id` + `BelongsToSchool`. Campus-scoped tables also carry `campus_id`.

### 4.1 Structure and calendar
`academic_years` (name, starts_on, ends_on, status draft/active/closed), `terms`, `grading_periods`, `subjects` (code, name_en, name_ar), `courses` (subject + grade + curriculum, credits, mandatory, elective), `class_groups` (teaching groups: course, section or elective set, year), `rooms`, `staff_assignments` (user, section or class_group, role teacher/co-teacher/homeroom/head, starts_on, ends_on, replaced_by), `calendar_days` (date, type school/holiday/exam/half-day, schedule_id), `bell_schedules` + `periods` (normal, Ramadan, exam; effective dates), `working_weeks` from country.

### 4.2 Student, family, safety
Columns on `students`: `student_no` (unique per school), `first_name_ar`, `last_name_ar`, `preferred_name`, `photo_path`, `legacy_ids` json, `id_type` (national, iqama, emirates_id, civil, passport), `custom` json, `sis_status`.
`student_guardian` (student, guardian, relationship, can_view, can_pickup, is_emergency, receives_reports, restricted, priority).
`enrollments` (student, academic_year, campus, grade, status pending/active/withdrawn/transferred/graduated/completed, starts_on, ends_on, source crm/direct/import, application_id unique, authority_status, authority_ref).
`section_placements` (enrollment, section, starts_on, ends_on) and `class_group_members` (student, class_group, starts_on, ends_on). Mid-year moves close one row and open another, so old attendance and marks still point at the old placement.
`medical_alerts`, `safety_incidents` (restricted), `escalation_contacts`.

### 4.3 Access rules
- Teachers see students only through an active `staff_assignment` on the date in question.
- Campus-bound staff (new `campus_user` link) see only their campuses. School admins see all.
- Guardians see a child only through `student_guardian.can_view` and not `restricted`.
- Students see only their own published items.
- The same policy class (`SisAccess`) is used by controllers, exports, file links (signed URLs check again on download) and jobs.

### 4.4 Attendance
`attendance_codes` (code, label_en, label_ar, category present/absent/late/excused/early_departure, counts_as_present), `attendance_registers` (section or class_group, date, session AM/PM/period id, taken_by, submitted_at, status open/submitted/overdue), `attendance_marks` (register, student, code, reason, minutes), `attendance_mark_changes` (old, new, reason, actor), `absence_requests` (from guardian, dates, reason, status).
Scheme per campus: daily, AM/PM or per period **[assumed: daily for KG and primary, per period for secondary, Q5]**.

### 4.5 Gradebook and reports
`grading_schemes` (type percent/letter/points/standards/rubric, bands json, rounding, version), `assessments` (class_group, grading_period, category, weight, max_score, due_on), `assessment_scores` (score, status scored/missing/exempt/absent, comment, rubric json, retake_of), `score_changes`, `period_locks`, `term_results` (computed with `rule_version`), `report_templates` (curriculum, layout, sections), `report_cards` (student, period, status draft/review/approved/published, revision, pdf_path), `report_card_revisions`, `issued_documents` (transcript, letter, certificate; issuer school or authority, authority_ref).

### 4.6 Lifecycle and rollover
`lifecycle_events` (student, type promote/retain/transfer/withdraw/graduate/archive/reactivate, effective_on, reason, actor, approved_by), `rollover_runs` (from year, to year, status preview/applying/done/failed), `rollover_items` (student, proposed action, proposed grade/section, chosen, applied_at, error). Applying is idempotent per item, so a failed run is retried safely.

### 4.7 Registrar, import, integration, audit
`authority_profiles` (campus, country, authority noor/madares/khda/adek/oman_portal, format version, effective from), `authority_submissions` (enrollment or batch, ref, status, outcome, discrepancy, reconciled_by).
`sis_import_batches` (type, file, mapping, status), `sis_import_rows` (row number, row hash, status, created ids, errors). Re-upload skips rows whose hash already succeeded.
`sis_handoffs`, `sis_reconciliation_items`, `sis_sync_events` (direction, target, idempotency_key, status, attempts, last_error), `sis_audit_logs` (actor, source ui/api/import/job, action, subject, before, after).

## 5. Delivery phases

Each phase ends with its release gate: its tests pass, the full suite passes, the four "school without SIS" checks pass (CRM pages, admissions, lead import, AI, comms), and it is merged to main and deployed with SIS still off for real schools.

| Phase | Requirement IDs | What ships | Key tests |
| --- | --- | --- | --- |
| **S0 Foundation** | SIS-01, 20 (part) | Switch column, platform admin page, `EnsureSisEnabled`, `Sis` service, `routes/sis.php`, SIS nav group, roles + `sis.*` permissions, `sis_audit_logs`, academic years and terms screens. | School A on, School B off: routes, jobs, exports respect it. |
| **S1 First slice** | SIS-02, 04, 05, 08, 10 (core) | Handoff queue from Enrolled, student record + `student_no`, enrollment, section placement, teacher assignment, teacher takes daily attendance on phone. | Concurrent handoff gives one student and one enrollment. Teacher only sees own section. |
| **S2 Students and families** | SIS-02, 03, 16 | Full student profile (bilingual, photo, IDs per country, custom fields, history), per-child guardian rights, pickup list, emergency, medical alerts, incident log, duplicate review. | Guardian of child A can't open child B. Two siblings, one phone, no merge. |
| **S3 Structure, calendar, timetable** | SIS-05, 06, 07, 08, 09 | Subjects, courses, class groups, rooms, bell schedules incl. Ramadan, holidays, working week, grading profiles, timetable grid with clash checks, dated versions, publish. | Clash detection. Mid-term schedule change with effective date. |
| **S4 Attendance and alerts** | SIS-10, 11 | AM/PM and per-period registers, school codes, amendments with reason, overdue registers, guardian absence requests, same-day alert through existing channels, notices by audience, delivery history. | Amended excused absence keeps history. Alert respects contact preference. |
| **S5 Gradebook and reports** | SIS-12, 13 | Assessments, weights, scores (zero vs missing vs exempt), rubrics, versioned calc, lock and controlled correction, report card draft/review/approve/publish, bilingual PDF, transcript, school letters. | Corrected term mark keeps history. Arabic PDF renders. |
| **S6 Lifecycle and rollover** | SIS-14 | Promote, retain, transfer, withdraw, graduate, archive, reactivate. Year-end preview and apply, retry-safe. Renewal status back to CRM re-enrolment. | Rollover rerun doesn't duplicate. Prior-year reports still open. |
| **S7 Portals** | SIS-15 | Parent portal sibling switcher, attendance, timetable, grades, reports, notices, absence request. Student portal (own login). Staff "My day" (today's classes, registers due). | Parent/student see only published items for their own child. |
| **S8 Fees, registrar, country** | SIS-17, 18, country config | Fee panel on student and portal (source + timestamp), manual reconciliation path, registers and summaries, completeness checks, authority profiles per campus, exports, submission refs, discrepancy reconciliation. | Regulator rejection recorded and reconciled. |
| **S9 Migration and import** | SIS-19 | Templates (students, guardians, links, classes, enrollment, history), mapping, preview, duplicate candidates, per-row results, resume on re-upload, direct SIS activation without admissions. | Corrected re-upload doesn't duplicate. |
| **S10 Integration hardening** | SIS-20, 21 | Outbox with retries and staff reconciliation, CRM-to-SIS API with per-school keys, restricted exports, retention settings, tenant-aware backup command. | ERP/CRM down: workflows keep working, failed sync visible and resumable. |
| **S11 Important tier** | SIS-22 to 32 | Advanced timetabling and cover, exams, curriculum report layouts, progression and GPA, learning support plans, behaviour, safeguarding cases, clinic, family workflows (conferences, consent), leadership reports, inspection evidence. | Role-restricted access on safeguarding, clinic, IEP. |
| **S12 Good-to-have** | SIS-33 to 42 | EY journal, portfolio, houses, achievements, SIS alumni link, digital IDs, self-service documents, room booking, offline attendance (PWA), saved views. | Offline register sync conflict. |
| **S13 Add-ons** | SIS-A09, A11 (+ others per Q2) | Enhanced comms on existing channels, academic AI assistant (off by default, permitted data only). Others only if Hamzah asks. | AI sees nothing when switched off. |

S0 and S1 are the small end-to-end slice the spec asks for: one approved admission becomes one active student in a section, and one teacher takes attendance.

## 6. Country configuration

Each campus picks an authority profile. Launch position for all: field validation, exports, submission references, outcome tracking and registrar reconciliation. No direct government API submission.

| Market | Built | Unverified |
| --- | --- | --- |
| Saudi Arabia | National ID / Iqama fields and checks, Sun-Thu week, SAR, Noor and Madares registrar tracking, export layout | Noor and Madares file formats **[unverified]**, found online and kept in one layout class |
| Dubai | Emirates ID, KHDA registration status, transfer certificate tracking, AED fee info, leaving records, mandatory subjects (Arabic, Islamic, Moral, Social Studies) | KHDA export format **[unverified]** |
| Abu Dhabi | Separate ADEK eSIS profile (student, attendance, regulator report) | ADEK eSIS format **[unverified]** |
| Oman | Civil / resident ID, OMR (3 decimals), MoE Educational Portal tracking | Portal format **[unverified]** |
| Qatar, Bahrain, Kuwait | Profile stubs with ID and currency settings | Everything authority-side |

## 7. How the build runs (swarm)

- I coordinate on Opus; coding agents run on Haiku, each in its own git worktree and branch; screen designs from Sonnet first.
- S0 and S1 are built in sequence (everything depends on them). After that, up to five lanes in parallel:
  - Lane A: structure, calendar, timetable (S3, then SIS-22)
  - Lane B: attendance and alerts (S4, then SIS-41 offline)
  - Lane C: gradebook, reports, lifecycle (S5, S6, then SIS-23, 24, 25)
  - Lane D: students, families, safety, portals (S2, S7, then SIS-26 to 30)
  - Lane E: fees, registrar, import, integration (S8, S9, S10, then SIS-31, 32)
- Collision rules: each lane adds its own route file under `routes/sis/`, its own lang file, its own migration timestamp range, and its own permission list file that `Access` reads. Nav entries come from a config array, one line per lane.
- Each lane opens one PR per finished piece, I review it, run the full suite and merge to main (per the standing rule), then the lane rebases and carries on.
- Sonnet designs, done before the lanes start: SIS home, student profile, teacher register on a phone, gradebook grid, report card (English and Arabic), rollover preview, import wizard, parent portal child view, platform admin switch page.

## 8. Rollout and rollback

- Every migration is additive and nullable on existing tables. Deploy runs migrations as now (GitHub Actions, SSH).
- SIS stays off for every real school after deploy. Demo schools get it on with demo data.
- Pilot activation: turn on for one school, run a sample import, check the registrar report, then add staff.
- Monitoring: failed sync events and overdue registers on the SIS home, daily summary to school admin.
- Recovery: `sis:backup {school}` writes a per-school JSON/SQL export of SIS tables before rollover and before bulk import; `sis:restore` brings one school back. Turning SIS off is the first rollback step and is always safe.

## 9. Acceptance scenarios (each becomes a test)

All 13 scenarios from spec section 9, mapped: on/off schools (S0), old CRM schools still work (every gate), concurrent handoff (S1), one phone two children (S2), start with import (S9), cross-campus and other-child denial incl. files and jobs (S2, S10), mid-year move (S3), amended absence and corrected mark (S4, S5), Arabic portal and report (S5, S7), year advance (S6), regulator rejection (S8), integration down (S10), AI scope (S13).

## 10. Decision log

See the questions posted in the thread. Defaults in use until answered:

1. **Confirmed:** a StandardTouch super admin (the SaaS operator) switches SIS on per school on `/platform/schools`.
2. **Confirmed:** SIS-01 to SIS-42 all in scope. Add-ons: A09 and A11 by default, others pending Hamzah.
3. Pilot market: Dubai (Al-Basma demo), with all country profiles built as export-only.
4. Grading: percentage, letter, standards and early-years rubric; British and American layouts first.
5. Attendance: daily for KG/primary, per period for secondary, campus setting.
6. **Confirmed:** no client samples, so one default bilingual template per curriculum, editable sections.
7. Fees from CRM finance, ERPNext read-only where connected.
8. Student portal from Grade 6, school can change it.
9. Teachers are normal staff users with new roles.
10. Already-enrolled CRM applications go to the handoff queue for bulk approval, not auto-created.
11. Handoff needs registrar approval; school can turn on auto-approve.
12. Student number `{SCHOOLCODE}{YY}{00001}`, prefix editable.
13. Working week and time zone from country.
14. Absence alert at 10:00 local through the family's preferred channel, on for demo schools, off for real ones until the admin turns it on.
15. Timetable: manual grid + CSV import + clash checks, no auto-generator.
16. Government: export-only, formats from online sources, marked unverified.
17. Roles Nurse, Counsellor and Safeguarding lead get the restricted records.
18. Retention: keep records 7 years after leaving, archive not delete.
19. Mobile: PWA, no native apps.
20. **Confirmed:** all SIS work goes straight to main (SIS off for real schools), deploy as usual.
21. Swarm of up to five Haiku agents after S0/S1.
22. SIS demo data for Al-Basma and Tarbiyah, as a section in the demo installer.
23. LMS: OneRoster CSV export only, no live connector.
24. Exams: generic, with Cambridge / Pearson candidate numbers.
25. Grade labels follow the curriculum already set on each grade.
