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
| Finance | fee_items, invoices, invoice_lines, payments | VAT from school basis points. Payment reference is the idempotency key. invoice_lines carry school_id (BelongsToSchool), backfilled from invoices on 2026-12-22. |
| History | status_changes | Polymorphic who/when/from/to/reason for tickets and re-enrolment records (applications keep application_status_histories). |
| Comms | messages, calls | Channels email, whatsapp, sms. Idempotency key on automated sends. |
| Automation | workflows, workflow_runs | workflow_runs idempotency key stops repeats. |
| Support | knowledge_entries | AI answers come only from these (en and ar). |
| Marketing | marketing_campaigns | Spend in minor units. |
| Integrations | integration_settings, sis_sync_logs | Driver per service: fake, real, null. SIS log written on Enrolled. |
| Audit | sensitive_access_logs | Table ready; view logging is not wired in the mock. |

## Changes on the full branch (Dec 16, 2026)

- `users`: added `two_factor_secret`, `two_factor_recovery_codes` (encrypted by Fortify) and `two_factor_confirmed_at`. Migration `2026_12_16_200000_add_two_factor_columns_to_users`.
- Demo removal (`DemoData::remove`) deletes rows with `is_demo = true` and the rows linked to them by subject (activities, tasks, appointments, messages, calls, workflow runs) and by foreign key. It keeps schools, campuses, grades, forms, fee items, document types, roles, knowledge base, workflows, integrations and real users.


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

## Payment attempts (payments integrity)
- `payment_attempts`: one row per card checkout a parent opens, fake or HyperPay. Columns: `school_id` (BelongsToSchool), `invoice_id`, `driver` (fake or hyperpay), `checkout_id` (up to 100 chars; the idempotency key, and it becomes `payments.reference`), `amount_minor` (asked for at checkout, from `Finance::balanceDue`), `currency` (3 letters), `status` (Pending, Succeeded, Failed or Mismatch), `paid_minor` (the amount the gateway confirmed, nullable), `payment_id` (nullable, the payment it created), timestamps. Unique on (`driver`, `checkout_id`); index on (`invoice_id`, `status`).
- The row is the audit trail for gateway results: Pending moves to Succeeded, Failed or Mismatch. `SchoolRemoval` picks the table up because it has `school_id`.
- Migration `2026_12_23_110000_create_payment_attempts_table`. No backfill.

## Admissions integrity (Dec 22, 2026)
- `inquiry_status_histories` (school_id, inquiry_id, user_id nullable, from_status, to_status, reason, timestamps). One row per inquiry status change, written by `Inquiries::changeStatus`. Migration `2026_12_23_120000`.
- `offer_status_histories` (school_id, offer_id, user_id nullable, from_status, to_status, reason, timestamps). One row per offer status change (draft, approve, send, accept, decline, expire). Migration `2026_12_23_120100`.
- `offers.drafted_by` (nullable user id, set null on delete). The approver must differ from the drafter. Offers drafted before this change keep NULL, so the check is skipped for them.
- Seat backfill (`2026_12_23_120200`, data only): Active reservations of Enrolled applications become `Converted`; one Active reservation per application is kept (the newest), the rest become `Released`; one Waiting or Offered waitlist place per application is kept (lowest position, then lowest id), the rest become `Removed`; pipeline enrolments in grades with no sections are added to `seat_capacities.enrolled`, unless the grade has sections for that campus and year.
- `seat_capacities.enrolled` now counts pipeline enrolments for grades with no sections. A grade with sections still counts through `sections.enrolled`.

## Admissions workflow (Dec 2026)
- `reviews.due_on` (date, nullable) and `reviews.assigned_at`; index (`school_id`, `reviewer_id`). Migration `2026_12_24_100000`.
- An application can move from Enrolled to Withdrawn (migration `2026_12_24_100100` adds the row for existing schools). The move releases the section place or the seat.
- Enrolment converts the active seat reservation and increments `seat_capacities.enrolled` (or the section's `enrolled`). Withdrawal decrements it, never below 0.
- `schools.settings.registration_checklist` is a list of {key, label_en, label_ar, required, document_type_id}. Ticks are stored in `applications.checklist` by key.
- Offers keep the stored status Draft with `approved_by` set and show "Approved, ready to send".
