# Phase history

Short record of what each phase built. PR numbers are on `github.com/StandardTouch/K12crm-custom`.

## Mock build (16 Dec 2026)

Laravel 11, Inertia and Vue 3, MySQL 8, spatie permissions in team mode, multi-tenant by school. Inquiries, applications, forms per role, parent portal, seats, finance, inbox, automation, AI knowledge base, reports, settings, three demo schools. 27 tests at the end.

## Full build (branch `full`, 16 Dec 2026)

Fortify sign-in with two-factor, password reset and idle timeout. Database queue. FullCalendar. Demo data tools. Money per country. New school by country. Arabic pass. 45 tests.

## Phase 2 and 3 (18 to 19 Dec 2026)

Silent lead intake and Meta Lead Ads webhook (PR #14, merged to `main` as 00336db). Six items finished in PR #18. Other items from the plan were split with Phase 4 (AI call summaries, playbook editor, AI report box, HyperPay on the invoice page, Snapchat and TikTok connectors, .xlsx import). Plan: `docs/phase2-3-plan.md`.

## Phase 4 (19 Dec 2026)

Client: Alpheya Education. 48 "Coming" items from the feature list. Dropped: iSAMS, PowerSchool, giving records. Plan: `docs/phase4-plan.md`.

- P4.1 to P4.3: lookups, lists, PDF base, access log, curricula, custom roles, overdue, distribution, duplicate merge, returning families, Messenger leads, exhibition capture (PRs #19 to #35). PWA service worker not built.
- P4.4: appointment reminders (#36), deposits (#37), sections (#38), parent password recovery (#39), rubric reviews (#47).
- P4.5: credit notes (#40), receipts and statements (#41), payment reminders at 08:00 (#42), bank reconciliation at 07:30 (#43).
- P4.6: message templates (#44), click to call and recordings (#45), phone menu (#46).
- P4.7: workflow branches with dry run (#48), saved audiences (#49), attribution report (#50), group reports (#51).
- P4.8: scheduled reports, daily, weekly or monthly, CSV or PDF, signed 7-day links (#52).
- P4.9: ticket from inbox message, saved replies, alumni events with RSVP and check-in (#53).
- P4.10: calendar sync (#54). Not run against live Google or Microsoft.
- P4.11: Twilio and Unifonic WhatsApp drivers, forecast snapshot and back-test, AI WhatsApp replies (off by default), AI phone assistant with Vapi webhook (#55).

## Phase 5 (SIS, 19 to 20 Dec 2026)

Plan: `docs/sis-plan.md`. Design: `docs/sis-design.md`. Spec: the SIS feature specification (SIS-01 to SIS-42, A01 to A13). Built: all SIS-01 to SIS-42, plus A09 (enhanced comms) and A11 (academic AI assistant), in PRs 71 to 77 (76 = lanes A to E, 77 = MySQL 8 group-by fix). 746 tests. Gaps are in the Phase 5 status note (see status.md for the summary).

## Super admin (21 Dec 2026)

Review: `docs/` super admin review (copy in the project files). Built: create school (#97, #98), support mode with audit (#97), CRM on/off per school (#105, #107, #111), polish (#104), tenant health (#121), audit log filters and CSV (#122), plans and usage (#123), failure and inactivity alerts (#124).

## Social media and voice add-on

Plan: `docs/lead-intake-plan.md`. Imports and connectors create leads silently. No acknowledgement and no workflows. Two children under one guardian are never merged automatically. Paused once, then unpaused on 18 Dec with the Phase 2 and 3 build.

## AI sales engine

Plan: `docs/ai-sales-plan.md`. Built on the `ai-enabled` branch, merged later. 77 tests at the end of the first build. Channels use fake drivers until real accounts are connected.
