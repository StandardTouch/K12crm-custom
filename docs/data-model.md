# Data model (mock)

Every school-owned table has `school_id` and uses the `BelongsToSchool` trait (global scope). Money is stored as integer minor units with a currency on the school. Reference numbers come from `sequences`, unique per school.

| Group | Tables | Notes |
| --- | --- | --- |
| Organisation | education_groups, schools, campuses, grades, school_user | Group → school → campus → grade. School has currency, VAT basis points, theme, settings (setup progress). |
| Access | users, roles, permissions, model_has_roles, role_has_permissions | spatie in team mode, team = school_id. Roles per school, 10 seeded (plus Group administrator, Forms designer). |
| Families | families, guardians, students | Guardians log in via the `parent` guard. Students hold encrypted national_id and passport_no. |
| Inquiries | inquiries | ref_no INQ-YY-NNNNNN. Duplicate check on phone, email, or child name + DOB. Score, source, status, lost reason. |
| Applications | applications, application_forms, application_status_histories, activities, tasks | Unique intake per school + student + year + campus. Stages and TRANSITIONS live on the Application model. History row on every stage change. |
| Documents | document_types, documents | Status Pending, Verified, Rejected, Expired. Confidential types flagged. |
| Assessments | appointments, reviews, offers | Appointments for tours, interviews, assessments, open days. Offers go Draft → Pending approval → Sent → Accepted/Declined. |
| Seats | seat_capacities, seat_reservations, waitlist_entries | Available = max − enrolled − active reservations. Reservations expire (scheduled daily). |
| Finance | fee_items, invoices, invoice_lines, payments | VAT from school basis points. See "Invoice ledger" below. |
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

## Messaging and notifications

- `messages.error` (nullable): why a message was not sent. Statuses: Queued, Sent, Delivered, Read, Failed, Not configured, Skipped. Index `messages_school_channel_status_idx`.
- `admission_stages.notify_parent`: whether reaching the stage emails the family.
- `campaign_broadcasts`: one row per broadcast (audience or source, body, status scheduled, sending, done or cancelled, send time, counts, who created or cancelled it).
- `sis_notices.status` can also be `queued`.

## Payment attempts (payments integrity)
- `payment_attempts`: one row per card checkout a parent opens, fake or HyperPay. Columns: `school_id` (BelongsToSchool), `invoice_id`, `driver` (fake or hyperpay), `checkout_id` (up to 100 chars; the idempotency key, and it becomes `payments.reference`), `amount_minor` (asked for at checkout, from `Finance::balanceDue`), `currency` (3 letters), `status` (Pending, Succeeded, Failed or Mismatch), `paid_minor` (the amount the gateway confirmed, nullable), `payment_id` (nullable, the payment it created), timestamps. Unique on (`driver`, `checkout_id`); index on (`invoice_id`, `status`).
- The row is the audit trail for gateway results: Pending moves to Succeeded, Failed or Mismatch. `SchoolRemoval` picks the table up because it has `school_id`.
- Migration `2026_12_23_110000_create_payment_attempts_table`. No backfill.

## Invoice ledger (branch claude/finance-ledger)
- `invoices.kind`: `fee`, `deposit` or NULL (legacy duplicate). Unique on (`school_id`, `application_id`, `kind`).
- `payments`: `refunded_minor`, `idempotency_key` (unique per school, `pay:{invoice}:{amount}:{reference}`, replacing the global unique reference), `gateway_payment_id`.
- `refunds`: one row per refund (amount, reason, channel `gateway` or `manual`, gateway reference, idempotency key, user, time).
- `invoice_status_histories`: changes to invoices, payments, instalments and bank lines (field, from, to, reason, user).
- `bank_transactions.fingerprint`: the second and later identical lines in one file add an occurrence suffix before hashing.
- `deposits.applied_minor` is gross (VAT included).
- Invoice status: Refunded if refunds exist and nothing is kept, else Paid if the balance is 0, else PartiallyRefunded if any refund, else Unpaid.

## Fees and re-enrolment (Dec 2026)

- `fee_items`: `grade_id` and `academic_year` (null = every one), `frequency` (label only), `is_mandatory`, `is_active`, `sort_order`. `taxable` is applied per line.
- `invoices`: `application_id` is now nullable; `student_id`, `family_id`, `academic_year`, `source_key` (unique per school); `kind` can also be `reenrolment`.
- `invoice_lines`: `fee_item_id`, `kind` (fee, discount, deposit_credit), `taxable`, `vat_minor` (deposit credit lines only), `discount_rule_id`, `status` (applied, pending, rejected), `decided_by`, `decided_at`, `decision_reason`. Totals use applied lines only.
- `deposits`: `application_id` is now nullable; `student_id`, `academic_year`.
- `reenrolment_cycles`: `grade_ids`, `closed_at`, `closed_by`. `reenrolment_records`: `invoice_id`, `last_reminded_at`, `answered_by`.
- `alumni`: `contact_phone`, `consent_at`, `consent_by`, `consent_source`.
- New permission `discounts.approve` (Principal, School administrator). Finance officer gets `inbox.view` and `inbox.create`. Deposit rules moved to Finance under `invoices.view` and `invoices.edit`.
