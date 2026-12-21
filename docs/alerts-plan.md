# Failure and inactivity alerts: implementation plan

Asked by Hamzah on 21 Dec 2026: when email, SMS or WhatsApp sends fail, when a school stops using the system for a few days, or when AI stops working (low credit or any other reason), tell the school's administrators and the super admin.

Planned on Opus, built on Haiku, shipped as one PR.

## 1. What exists today (checked in code)

| Area | Today | Gap |
|---|---|---|
| WhatsApp and SMS | `Messaging::send` calls the school's channel driver and sets `messages.status` to `Failed` when the driver returns `ok=false`. | The driver's error text is thrown away. Autopilot sends also go through drivers but log nothing per failure. |
| Email to parents | `Messaging::send('email', ...)` stores the message as `Sent` and **never calls the mailbox driver**. Only autopilot uses the mailbox driver. | Staff and workflow emails to parents are recorded but not actually sent. An email failure can never happen, so it can never be alerted. |
| System email (password reset, SIS notices) | Laravel mail. Default mailer is `log`. | If the live `.env` still says `log`, no alert email would reach anyone. |
| Staff sign-in | Fortify login. A `Login` event listener sets the first school. | No `last_login_at` on users, so inactivity cannot be measured. |
| AI | `Ai::complete` returns null on any failure and `report()`s exceptions. `AiGateway` writes `ai_actions` with status `failed` and a generic stop reason. | The HTTP status (401 bad key, 402 no credit, 429 rate limit, 5xx provider down) is not kept. No credit balance check. |
| Notifications | A `notifications` table exists (added for SIS). `RegisterOverdue` uses database + mail. | No bell or list anywhere in the app, so database notifications are never seen. |

## 2. What gets built

### 2.1 Record failures (new table `failure_events`)

- Columns: `id`, `school_id`, `kind` (email, sms, whatsapp, ai, hermes), `error` (short text), `context` (json: message id, provider, HTTP status), `created_at`.
- Written by:
  - `Messaging::send` for WhatsApp and SMS when the driver returns `ok=false` (error text kept), and also stored on `messages.error`.
  - `Messaging::send` for email, once email is routed through the school's mailbox driver (see 2.2).
  - Autopilot sends that fail.
  - `Ai::complete` on a non-2xx answer or exception, keeping the HTTP status and a reason: `no_credit` (402, or a credit message), `bad_key` (401/403), `rate_limited` (429), `provider_down` (5xx or timeout), `other`. Spend cap reached is recorded as `spend_cap`.
- Old events are pruned after 30 days by the daily job.

### 2.2 Make parent email real

- `Messaging::send('email', ...)` sends through `Channels::for('email')` when the school has a mailbox set up (Google, Microsoft or SMTP). With no mailbox (fake driver), it stays as it is today, so demo schools keep working.
- Failure sets `messages.status = Failed`, keeps the error, and writes a failure event.

### 2.3 Record staff sign-in

- New `users.last_login_at`, set in the existing `Login` listener for the `web` guard.
- Super admin sign-ins and support-mode visits do **not** count as school activity.

### 2.4 The alert check (`alerts:check`, every 15 minutes)

For each school (CRM or SIS on), it opens or keeps one open alert per problem:

| Alert | Opens when (defaults) | Closes when |
|---|---|---|
| Email failing | 3 or more email failures in the last hour | No email failure for 2 hours and at least one email sent OK |
| SMS failing | same rule for SMS | same |
| WhatsApp failing | same rule for WhatsApp | same |
| AI not working | AI is switched on and 3 AI calls in a row failed, or any `no_credit` / `bad_key` failure | Next successful AI call |
| AI credit low | Daily OpenRouter key check: remaining credit below USD 5 (only when the school uses OpenRouter) | Credit back above the threshold |
| Hermes not answering | AI is on, Hermes profile `Ready`, and 3 Hermes calls in a row failed | Next successful Hermes call |
| School not in use | No staff sign-in at the school for 3 days | Any staff sign-in |

A new table `system_alerts` stores open and closed alerts: `school_id`, `type`, `status` (open, closed), `opened_at`, `closed_at`, `last_seen_at`, `details` json. One open alert per school and type, so nobody is spammed.

### 2.5 Who is told, and how

- On open: every user with the School administrator role at that school, and every super admin.
- Channels: in-app notification (database) and email (Laravel mail). No WhatsApp or SMS to admins, since those channels might be the broken ones.
- On close: an in-app "resolved" note only, no email.
- The super admin gets a once-a-day summary email at 08:00 (Asia/Riyadh) listing all open alerts, in addition to the instant email when an alert opens.

### 2.6 Where it shows in the app

- A bell in the header with the unread count, and a list page `/notifications` (mark read, mark all read). Works for staff and the super admin. This also makes the SIS "register overdue" notices visible for the first time.
- Platform > Schools: the tenant health table uses open alerts. Any open failure or AI alert sets the school to "attention"; "school not in use" sets "watch".
- School side: a strip at the top of the dashboard for School administrators while an alert is open, linking to the right settings page (mailbox, SMS, WhatsApp, AI).

### 2.7 Settings

- Platform settings (super admin): thresholds (failures per hour, idle days, credit threshold) and the alert email address for the super admin (defaults to each super admin user's own email).
- No per-school settings in this pass.

## 3. Files touched (expected)

- Migrations: `failure_events`, `system_alerts`, `users.last_login_at`, `messages.error`.
- `app/Services/Messaging.php`, `app/Services/AiSales/Autopilot.php`, `app/Services/Ai.php`, `app/Services/AiSales/HermesEngine.php`.
- New: `app/Services/Alerts/FailureLog.php`, `app/Services/Alerts/AlertCheck.php`, `app/Services/Alerts/OpenRouterCredit.php`, `app/Notifications/SystemAlert.php`, `app/Console/Commands/CheckAlerts.php`, `app/Http/Controllers/NotificationsController.php`.
- `app/Providers/AppServiceProvider.php` (login time), `app/Services/TenantHealth.php`, `routes/console.php`, `routes/web.php`.
- Vue: `AppLayout.vue` (bell), `Pages/Notifications/Index.vue`, dashboard alert strip, platform settings fields. EN and AR strings.
- Tests: failure logging, open/close rules, one alert per problem, who gets notified, login time, bell list.

## 4. Questions for Hamzah (defaults used until answered)

1. "School not in use": 3 days with no staff sign-in at the school as a whole. Default: yes, any staff member signing in counts, weekends included.
2. Failure rule: 3 failures in an hour before an alert. Default: yes. The alternative is alerting on the very first failure.
3. Who at the school: School administrator role only. Default: yes.
4. Super admin email: which address gets super admin alerts? Default: the super admin user's own email, but super@standardtouch.demo is not a real inbox.
5. Live mail: is real mail set up on the live site? If the mailer is still `log`, alert emails go nowhere and only the bell works.
6. Parent emails are not actually sent today (2.2). Default: fix it in this PR, since an email failure alert means nothing otherwise.
7. AI credit warning at USD 5 left on OpenRouter. Default: yes.
