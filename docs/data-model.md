# Data model (mock)

Every school-owned table has `school_id` and uses the `BelongsToSchool` trait (global scope). Money is stored as integer minor units with a currency on the school. Reference numbers come from `sequences`, unique per school.

| Group | Tables | Notes |
| --- | --- | --- |
| Organisation | education_groups, schools, campuses, grades, school_user | Group → school → campus → grade. School has currency, VAT basis points, theme, settings (setup progress). |
| Access | users, roles, permissions, model_has_roles, role_has_permissions | spatie in team mode, team = school_id. Roles per school, 10 seeded (plus Group administrator, Forms designer). |
| Families | families, guardians, students | Guardians log in via the `parent` guard. Students hold encrypted national_id and passport_no. guardians.portal_invited_at and portal_activated_at track the portal invite; guardians.email is indexed. |
| Inquiries | inquiries | ref_no INQ-YY-NNNNNN. Duplicate check on phone, email, or child name + DOB. Score, source, status, lost reason. |
| Applications | applications, application_forms, application_status_histories, activities, tasks | Unique intake per school + student + year + campus. Stages and TRANSITIONS live on the Application model. History row on every stage change. |
| Documents | document_types, documents | Status Pending, Verified, Rejected, Expired. Confidential types flagged. |
| Assessments | appointments, reviews, offers | Appointments for tours, interviews, assessments, open days. Offers go Draft → Pending approval → Sent → Accepted/Declined. |
| Seats | seat_capacities, seat_reservations, waitlist_entries | Available = max − enrolled − active reservations. Reservations expire (scheduled daily). |
| Finance | fee_items, invoices, invoice_lines, payments | VAT from school basis points. Payment reference is the idempotency key. |
| Comms | messages, calls | Channels email, whatsapp, sms. Idempotency key on automated sends. |
| Automation | workflows, workflow_runs | workflow_runs idempotency key stops repeats. |
| Support | knowledge_entries | AI answers come only from these (en and ar). |
| Marketing | marketing_campaigns | Spend in minor units. |
| Integrations | integration_settings, sis_sync_logs | Driver per service: fake, real, null. SIS log written on Enrolled. |
| Audit | sensitive_access_logs | Table ready; view logging is not wired in the mock. |

## Changes on the full branch (Dec 16, 2026)

- `users`: added `two_factor_secret`, `two_factor_recovery_codes` (encrypted by Fortify) and `two_factor_confirmed_at`. Migration `2026_12_16_200000_add_two_factor_columns_to_users`.
- Demo removal (`DemoData::remove`) deletes rows with `is_demo = true` and the rows linked to them by subject (activities, tasks, appointments, messages, calls, workflow runs) and by foreign key. It keeps schools, campuses, grades, forms, fee items, document types, roles, knowledge base, workflows, integrations and real users.
- Built-in role permissions are re-synced from `Access::ROLES` by migration `2026_12_22_100000_resync_builtin_role_permissions` and by `BuiltInRoles::sync` (no schema change). New names: `reports.admissions.view`, `reports.finance.view`, `reports.staff.view`, `sis_integrations.manage`. A `*.view` grant never includes `Access::NEED_TO_KNOW` (`group.view`, `sis_safeguarding.view`, `sis_clinic.view`, `sis_support.view`).


## AI sales engine (branch ai-enabled)
- `tags`, `taggables` (source: staff, ai_approved, ai_auto), `tag_suggestions` (pending until staff decide).
- `lead_memories` (kind, text, status confirmed/unconfirmed/superseded, source staff/ai, superseded_by). Edits never overwrite: the old item is marked superseded.
- `ai_actions`: every model call from the gateway. Stores mode, purpose, engine, provider, model, fields_sent, output, status, stop_reason, policy_version.
- `autopilot_channels` (per lead, per channel), `contact_preferences` (opt-outs win), `ai_scheduled_sends` (valid_until, cancel_reason).
- `hermes_profiles` (status Setting up / Ready / Needs attention; api_key encrypted, hidden).
- `lead_forecasts` (tier, completeness, positives, blockers, unknowns, missing_question; probability null until calibrated).
- `playbooks` (stage, en/ar text, approved by an admissions manager).
- `messages` gains thread_ref, provider_message_id (unique per school), in_reply_to, references, sent_by, ai_action_id, inbound_event_id (unique per school).
- `inquiries` gains last_parent_contact_at, next_task_at. `integration_settings` gains encrypted `config`.
- AI settings live in `schools.settings.ai`: enabled (master), features (one switch per feature, all off by default), forecast_days, autopilot limits, provider and model.

## SIS data safety (Dec 2026)

- `sis_subjects.head_user_id` (nullable FK to users, nullOnDelete) is the head of department, used to scope grading.
- Encrypted text columns, which cannot be searched or sorted in SQL: `sis_medical_alerts` (condition, medication, instructions_en, instructions_ar), `sis_clinic_visits` (reason, treatment, medication_given), `sis_safeguarding_cases` (summary), `sis_safeguarding_entries` (body), `sis_safety_incidents` (description, actions), `sis_support_plans` (needs).
- Terms and grading periods with assessments, locks, term results, targets or report cards cannot be removed from the academic year form.

## SIS operations follow-through (Dec 2026)

- `sis_safety_incidents`: status (open, closed), closed_at, closed_by, close_note, escalated_at, escalation_acknowledged_at, parent_notified_at; index (school_id, status).
- `sis_pickup_releases` (new): school_id, student_id, pickup_person_id, guardian_id, released_to_name, released_by, released_at, note.
- `sis_document_requests`: reviewed_by, reviewed_at, review_note. New status values: accepted, rejected.
- `sis_conference_events`: cancelled_at, cancel_reason.
- `sis_behaviour_records`: voided_at, voided_by, void_reason.
- `sis_house_points`: behaviour_record_id, voided_at.
- `sis_authority_submissions`: skipped_rows, rejected_enrollment_ids.
- `sis_import_batches`: undone_at, undone_by. New status values: queued, undone. Import rows can be undone.

## Payment attempts (payments integrity)
- `payment_attempts`: one row per card checkout a parent opens, fake or HyperPay. Columns: `school_id` (BelongsToSchool), `invoice_id`, `driver` (fake or hyperpay), `checkout_id` (up to 100 chars; the idempotency key, and it becomes `payments.reference`), `amount_minor` (asked for at checkout, from `Finance::balanceDue`), `currency` (3 letters), `status` (Pending, Succeeded, Failed or Mismatch), `paid_minor` (the amount the gateway confirmed, nullable), `payment_id` (nullable, the payment it created), timestamps. Unique on (`driver`, `checkout_id`); index on (`invoice_id`, `status`).
- The row is the audit trail for gateway results: Pending moves to Succeeded, Failed or Mismatch. `SchoolRemoval` picks the table up because it has `school_id`.
- Migration `2026_12_23_110000_create_payment_attempts_table`. No backfill.

## SIS changes (Dec 22, 2026)

- `sis_handoffs.error_code` (string 30, nullable): short code of the last failure (`no_year`, `rule`, `unexpected`). The handoff queue links `no_year` to Setup, Academic years. Migration `2026_12_24_100000_add_error_code_to_sis_handoffs`.
- New permission `sis_grades.unlock` (School administrator, Principal), granted to existing SIS schools by migration `2026_12_24_100100_grant_sis_grades_unlock`.
