# Integrations

Every external service sits behind an interface with Fake, Real and Null drivers. A school with no keys shows "Configuration pending". The demo runs on Fake drivers, and only demo schools can choose the Fake driver.

| Area | Status | What is needed |
|---|---|---|
| Claude (AI assistant, summaries, reply drafts) | Real driver, off by default per school | `ANTHROPIC_API_KEY` on the server, school turns it on in Settings > AI |
| OpenRouter | Real driver | `OPENROUTER_API_KEY`, school chooses the model |
| Hermes (AI sales engine) | Settings screen built. Not tested against a live install in the notes. | `HERMES_BASE_URL`, `HERMES_ADMIN_KEY`, `HERMES_ROUTE_PATTERN` (default `/p/school-{id}/v1`). Leave blank to stay on the direct engine. |
| Email | Mailbox drivers for Google Workspace, Microsoft 365 and SMTP. Send path needs the fix in status.md. | School mailbox credentials per school |
| Platform email | SMTP set by the super admin, for staff invites, password links and platform notices. Blank by default. | SMTP server details, entered in Platform > Platform email |
| SMS | Unifonic test credentials | Unifonic account per school |
| WhatsApp | Meta Cloud API (first), Twilio and Unifonic drivers (Phase 4). Unifonic endpoint is marked assumed. | Meta app and number per school, or Unifonic |
| Meta Lead Ads | Webhook built (PR #14) | Meta app per school |
| Calendar | Google and Microsoft sync, per user, tours and interviews. Tested with fake HTTP only. | OAuth app per school: client keys and webhook secret in Settings |
| Voice (Vapi) | AI phone assistant with a `book_tour` tool. Payloads are marked assumed. | Vapi account. Webhook secret in the header. |
| ZIWO (IVR and click to call) | Click to call and recordings built. Dial path is a placeholder (`dial_path`). Phone menu not pushed to ZIWO. | ZIWO account and dial path |
| HyperPay (card payments) | Blank settings. | Keys (none yet) |
| ERPNext | One-way push | ERPNext instance and key |
| SIS export | CSV plus a webhook. Government formats are export only. | Nothing for CSV |
| Social media lead ads (Google and Meta) | Built in the social media add-on | Account access per school |

## Notes

- Claude calls time out after `ANTHROPIC_TIMEOUT` seconds and fall back to the knowledge base or canned text.
- A school with no spend cap of its own gets the platform default, set by `AI_DEFAULT_SPEND_CAP_USD`.
- Record text (summaries, reply drafts) goes to the AI provider only when the school ticks the option in Settings > AI. Default is off.
- AI WhatsApp replies (off by default) answer known leads only, after hours, capped at 5 a day. Hamzah has not yet decided on new contacts.
- Forecast snapshots and back-tests run from the scheduler (`forecast:snapshot` at 01:30, `forecast:backtest` at 02:00).
- Calendar sync runs every 15 minutes (`calendar:sync`). Google reads a 121-day window on each run.
- Never store a provider key in the repo. Keys go in the server `.env` or in the school's settings screen, which stores them encrypted.

## Still needed from Hamzah

- Vapi account.
- Unifonic WhatsApp test credentials.
- Hermes live install check (URL and admin key for the test site).
- Confirmation of the AI WhatsApp rule for new contacts.

## Hermes setup

The Hermes connection is edited by the super admin at `/platform/schools/{id}/hermes`. Schools see only whether it is connected.

## Null driver for email, WhatsApp and SMS

A real school with no provider (or a saved "fake" driver) uses the Null driver, and messages are stored as "Not configured". Demo schools keep the fake driver.

## Payments integrity (22 December 2026)

- HyperPay checkout creates a `payment_attempts` row. The return URL accepts only a checkout id that this server opened for that invoice (otherwise 404).
- On return the server asks HyperPay for the status and checks the amount, currency and merchant transaction id (the invoice number). A mismatch marks the attempt `Mismatch` and writes a `payments` failure event for finance to reconcile. Nothing is recorded in that case.
- The gateway amount is recorded, not the invoice total. The idempotency key is the checkout id, which is also `payments.reference`.
- Fake card payments work only in demo schools with the `fake` driver. Any other school with no HyperPay keys shows "Configuration pending" and no Pay button.
- Open: no server-to-server webhook yet. A parent who closes the browser before the return URL leaves a Pending attempt while the money may have been taken.
