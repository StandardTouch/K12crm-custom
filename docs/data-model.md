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

