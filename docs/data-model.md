# Data model (mock)

Every school-owned table has `school_id` and uses the `BelongsToSchool` trait (global scope). Money is stored as integer minor units with a currency on the school. Reference numbers come from `sequences`, unique per school.

| Group | Tables | Notes |
| --- | --- | --- |
| Organisation | education_groups, schools, campuses, grades, school_user | Group → school → campus → grade. school_user.active (default true), deactivated_at and deactivated_by mark a deactivated membership. User::schools() returns active memberships only; allSchools() returns all. education_group_admins lists group administrators; schools.suspended_at / suspended_reason mark a suspended school. School has currency, VAT basis points, theme, settings (setup progress). |
| Access | users, roles, permissions, model_has_roles, role_has_permissions, staff_invitations | spatie in team mode, team = school_id. Roles per school, 10 seeded (plus Group administrator, Forms designer). staff_invitations: hashed single-use token (sha256), 7-day expiry, school_id, roles and campus_ids as JSON. `staff_invitations.link_shown` marks a link shown on a demo school's screen; an account made from it gets `users.email_unproven`, and must set a new password from an emailed link before a live school or group takes it. |
| Families | families, guardians, students | Guardians log in via the `parent` guard. Students hold encrypted national_id and passport_no. guardians.portal_invited_at and portal_activated_at track the portal invite; guardians.email is indexed. |

| Platform | platform_settings | One row per key, `value` encrypted. Key `platform_smtp` holds the super admin's SMTP server (host, port, encryption, username, password, from address and name). Not tied to a school. |
| Families | families, guardians, students | Guardians log in via the `parent` guard. Students hold encrypted national_id and passport_no. |
| Inquiries | inquiries | ref_no INQ-YY-NNNNNN. Duplicate check on phone, email, or child name + DOB. Score, source, status, lost reason. |
| Applications | applications, application_forms, application_status_histories, activities, tasks | Unique intake per school + student + year + campus. Stages and TRANSITIONS live on the Application model. History row on every stage change. |
| Documents | document_types, documents | Status Pending, Verified, Rejected, Expired. Confidential types flagged. |
| Assessments | appointments, reviews, offers | Appointments for tours, interviews, assessments, open days. Offers go Draft → Pending approval → Sent → Accepted/Declined. |
| Seats | seat_capacities, seat_reservations, waitlist_entries | Available = max − enrolled − active reservations. Reservations expire (scheduled daily). |
| Finance | fee_items, invoices, invoice_lines, payments | VAT from school basis points. Payment reference is the idempotency key. invoice_lines carry school_id (BelongsToSchool), backfilled from invoices on 2026-12-22. See "Invoice ledger" below. |
| History | status_changes | Polymorphic who/when/from/to/reason for tickets and re-enrolment records (applications keep application_status_histories). |
| Comms | messages, calls | Channels email, whatsapp, sms. Idempotency key on automated sends. |
| Automation | workflows, workflow_runs | workflow_runs idempotency key stops repeats. |
| Support | knowledge_entries | AI answers come only from these (en and ar). |
| Marketing | marketing_campaigns | Spend in minor units. |
| Integrations | integration_settings, sis_sync_logs | Driver per service: null, fake or a provider name. SIS log written on Enrolled. |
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

## Education groups and suspension (2026-12-22)

Group administrators are stored in education_group_admins (education_group_id, user_id, added_by). The list is the source of truth. It is mirrored as the per-school "Group administrator" role in every school of the group, including schools added later.

A group can only be deleted when it has no schools, because schools.education_group_id cascades on delete.

A suspended school (schools.suspended_at, suspended_reason) keeps all its data. Staff, parents and students cannot sign in, and public pages answer 404.

## Settings keys and integration drivers (school settings)

- `schools.settings.setup.localisation`: set when an administrator saves VAT, time zone and language on Settings > General.
- `schools.settings.sis.custom_fields`: extra student fields (key, label_en, label_ar, type text/date/select, options), edited on Settings > Custom fields.
- `integration_settings.driver`: `null`, `fake` (demo schools only) or a provider name. The old value `real` is retired and mapped to `null`.
- Services listed by the setup wizard and seeded for a new school: whatsapp, email, sms, telephony, payments, lead_ads, sis, erpnext, calendar. Older `llm` and `lead_sources` rows stay but nothing reads them.
- New permission `settings.admissions.manage` (School administrator, Admissions manager).

## Country packs (Dec 23, 2026)

- `inquiries.child_gender`: `male` or `female`, nullable.
- Application checklist keys are stable: `birth_certificate`, `passport`, `id_card`, `previous_report`, `transfer_certificate`, `vaccination`. The old English keys are still read.
- The parent-form field type `country` stores the ISO alpha-2 code.
- Phones are stored as E.164, normalised with the school's country.
- The data migration `2026_12_26_000002_backfill_country_pack_data` runs `country-pack:backfill --apply` once. UAE numbers starting +9665 are only logged, because that is a real Saudi prefix. After checking them, run `php artisan country-pack:backfill --apply --fix-ae-mobiles --school=<id>`.

## Messaging and notifications

- `messages.error` (nullable): why a message was not sent. Statuses: Queued, Sent, Delivered, Read, Failed, Not configured, Skipped. Index `messages_school_channel_status_idx`.
- `admission_stages.notify_parent`: whether reaching the stage emails the family.
- Migration `2026_12_27_100000_notify_parents_on_admission_approved` (data only) switches it on for "Admission Approved" rows never edited since seeding.
- Migration `2026_12_27_100100_hide_parent_sign_in_links_in_stored_messages` (data only) removes parent sign-in links from live schools' stored messages.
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

## Bilingual fields (no migration)

- application_forms.schema may hold step.title_ar, field.label_ar and field.options_ar (same order as options).
- rubrics.criteria may hold label_ar.
- sis_notice_deliveries.error now holds a code (provider_refused, send_failed, not_configured).
