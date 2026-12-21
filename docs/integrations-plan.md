# Integrations hub: plan

Owner: Hamzah (2026-12-21). Scope: one Integrations tab at super admin level (platform) and one at school level, for third-party connectors.

## Providers
Hermes (AI sales engine), OpenRouter, Claude (Anthropic API), Zoho, ERPNext, SMS providers (Unifonic, generic), SMTP (and Google/Microsoft mailboxes), WhatsApp APIs (Meta Cloud, Unifonic, Twilio), plus calendar (Google/Microsoft), telephony (ZIWO, Vapi), payments (HyperPay), lead ads and the SIS webhook.

## Model
- Catalogue (app/Services/Integrations/Catalogue.php): one list of providers with group, name, where it is configured, and a status (connected, partly set up, not set up, not built yet). Status comes from the settings that already exist, so nothing moves yet.
- Platform defaults: a platform_settings table holds shared values set by super admin. Secrets are encrypted. Each school can override a value (the same pattern Hermes uses for its Cloudflare fields).
- School view: each provider's status, where it is set up, and (later) its own keys and a test button.
- Platform view: the status of every provider for every school, with a link to the school.

## Pieces (one PR each, merged to main as each is done)
1. Catalogue, school Integrations page (status and links), platform Integrations page (status across schools). No new secrets. (this PR)
2. platform_settings table, platform defaults form (encrypted), school override, test-connection buttons for OpenRouter, Anthropic, Hermes, ERPNext, SMTP.
3. New connectors: Zoho (OAuth, token refresh), generic SMS (HTTP send with a configurable URL template), Claude key per school.

## Decisions taken without asking (to confirm at the end)
- Keys stay encrypted with Laravel's Crypt, as they are now.
- A school override wins over the platform default, and an empty override falls back to the default.
- Test buttons only make read-only calls (for example, listing models or checking a token), so no messages are sent and no money is spent.
