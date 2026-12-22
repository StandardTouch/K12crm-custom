# Data model (mock)

Every school-owned table has `school_id` and uses the `BelongsToSchool` trait (global scope). Money is stored as integer minor units with a currency on the school. Reference numbers come from `sequences`, unique per school.

| Group | Tables | Notes |
| --- | --- | --- |
| Organisation | education_groups, schools, campuses, grades, school_user | Group → school → campus → grade. school_user.active (default true), deactivated_at and deactivated_by mark a deactivated membership. User::schools() returns active memberships only; allSchools() returns all. education_group_admins lists group administrators; schools.suspended_at / suspended_reason mark a suspended school. School has currency, VAT basis points, theme, settings (setup progress). |
| Access | users, roles, permissions, model_has_roles, role_has_permissions, staff_invitations | spatie in team mode, team = school_id. Roles per school, 10 seeded (plus Group administrator, Forms designer). staff_invitations: hashed single-use token (sha256), 7-day expiry, school_id, roles and campus_ids as JSON. |
| Families | families, guardians, students | Guardians log in via the `parent` guard. Students hold encrypted national_id and passport_no. |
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
