# Status (21 December 2026)

## Built and merged to main

- **CRM core:** inquiries, applications and the pipeline, offers, enrolment, seats and waitlist, parent portal, finance (fees, invoices, VAT, payments, refunds, credit notes, receipts, statements, reminders, bank reconciliation), inbox, automation workflows with branches and dry run, reports with scheduled CSV or PDF delivery, calendar with tours and interviews.
- **Phase 2 and 3:** silent lead intake, Meta Lead Ads webhook, and most of the remaining items. Six items were done in PR #18. Some connectors remain placeholders (see integrations.md).
- **Phase 4 (48 "Coming" items from the Alpheya feature list):** complete except the items Hamzah dropped (iSAMS, PowerSchool, giving records) and the items listed under "Known limits" below. Plan: `docs/phase4-plan.md`.
- **Phase 5 (SIS):** all of SIS-01 to SIS-42, plus A09 and A11, merged in PRs 71 to 77. 746 tests passed. Gaps list is in the Phase 5 status note (see phase-history.md).
- **Super admin area:** create school with first admin, support mode with audit log, CRM and SIS switches per school, tenant health, platform audit log with CSV export, plans and per-school usage (PRs 97 to 124). Alerts for failures and inactivity added in PR #124.

## Parent portal accounts

Admissions families get a portal login: invite at application start, with the offer, at SIS handoff and by button, plus the `portal:link-guardians` backfill (no email without `--invite`). The parent wizard allows one application per child.

## Admissions integrity (22 December)

A second child in the same family gets their own lead. Inquiry and offer status changes write history. Enrolment uses a seat in grades without sections, a family holds one seat and one waitlist place, an offer needs a second person to approve it, and an expired offer closes the application and frees the seat.

Follow-ups:

- Waitlist entries marked Offered have no reply deadline.
- The seat count is not lowered when an enrolled student later withdraws in SIS.
- A Sent offer is not marked withdrawn when staff move the application to an ended stage.

## Admissions workflow

Next-step button and stage menu, prefill from the inquiry, tours on inquiries, registration checklist per school, one Enrol action, auto-advance on payment, withdrawal after enrolment, My reviews, Approvals, paged lists, rubric row editor, bulk seat capacity.

Follow-ups:

- SIS withdrawal is not synced.
- Offer letter templates are not per school.
- `seat_capacities.enrolled` is not recounted for enrolments made before this release.

## Known limits (from the phase notes)

- Parent upload screen has no expiry field. Correction is only possible from the "Application submitted" stage.
- Preferred channel has no family-facing screen.
- Parent accounts look up email across schools, so a shared password is a risk. Needs a decision.
- PDF documents are listed in the application export, not merged.
- PWA and kiosk mode not built.
- Installments are not marked paid by payments.
- Single invoices are due 14 days after issue. There is no due-date field.
- Portal statement is PDF only.
- Phone menu is not pushed to ZIWO and is not used for inbound routing. ZIWO dial path is a placeholder.
- Audiences cover leads only.
- Excel output is CSV. There is no .xlsx writer.
- Form-builder questionnaires for rubric reviews are not built.
- Timetable grid has no phone layout.
- Portfolio is text only, no file upload.
- Government formats (Noor, Madares, KHDA, ADEK, Oman portal) come from public sources and are marked "not verified".
- Arabic wording on the SIS screens was written by the build and has not been checked by a native speaker. Hamzah said Arabic wording on new screens is fine for now.
- Super admin: health signals that need storing (sign-in times, send failures per school) are only partly available. Plan caps are not enforced. Tier names and caps are placeholders until Hamzah confirms them. Impersonation time limit and read-only support sessions are not built. Announcements to all schools are not built.

## Known bugs or checks to run first

- Parent email sends: `Messaging::send('email')` stores parent emails as Sent without calling the mailbox driver. Only autopilot uses the email channel. Fix belongs with the alerts work (plan: `docs/alerts-plan.md`).
- Live deploys: check the latest Actions run on `main` before you assume a change is live. A run can be blocked by Actions billing or minutes. Hamzah made the repo public on 20 December because Actions minutes had run out.
- Calendar sync (Google and Microsoft) has been tested only against fake HTTP. It has not been run against live accounts.
- Hermes has not been tested against a live install in the notes. Confirm before you rely on it.

## Open questions for Hamzah (as of 21 December)

These were asked earlier. Some are answered. Confirm before you build on them.

- AI WhatsApp replies for new contacts (not only known leads). Current default: known leads only.
- Vapi account for the AI phone assistant. Not yet connected.
- Unifonic WhatsApp test credentials.
- Which events go to school calendars (tours and interviews are the default).

Answered already: calendar OAuth apps belong to each school (per-school credentials). Unifonic and WhatsApp are per school, either the school's own account or one we provide.

## Next up

- Alerts: send-failure and sign-in-gap alerts to school admin and super admin, plus "not in use" after 7 days (plan in `docs/alerts-plan.md`). Individual parent-message problems do not go to the super admin.
- Email send path fix above.
- Super admin: plan tiers confirmed by Hamzah, then enforce caps.
- Live-site checks for the phase 2 super admin screens.

## Payments integrity (branch claude/payments-integrity)

- Built: payment_attempts, balance due, fake pay demo-only, HyperPay return checks against the attempt, MoneyInput for 3-decimal currencies, dashboard money with currency and decimals.
- Open: HyperPay server-to-server webhook (see integrations.md). Settings > Integrations still lets a school admin save `fake` on a live school; the resolver ignores it.
