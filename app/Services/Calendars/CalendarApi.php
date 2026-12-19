<?php

namespace App\Services\Calendars;

use App\Models\CalendarConnection;
use App\Models\IntegrationSetting;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Google Calendar and Microsoft Graph over plain HTTP. Keys and secrets come from the school's calendar
 * settings and stay blank until the school registers its own apps. Nothing is called without them.
 */
class CalendarApi
{
    public const PROVIDERS = ['google', 'microsoft'];
    public const GOOGLE_API = 'https://www.googleapis.com/calendar/v3';
    public const GOOGLE_AUTH = 'https://accounts.google.com/o/oauth2/v2/auth';
    public const GOOGLE_TOKEN = 'https://oauth2.googleapis.com/token';
    public const GOOGLE_USERINFO = 'https://openidconnect.googleapis.com/v1/userinfo';
    public const GRAPH = 'https://graph.microsoft.com/v1.0';

    /** How far ahead and behind the catch-up sync looks at Google events. */
    private const PAST_DAYS = 1;
    private const FUTURE_DAYS = 120;

    public static function config(): array
    {
        $saved = IntegrationSetting::where('service', 'calendar')->first()?->config ?? [];

        return array_merge([
            'google_client_id' => '', 'google_client_secret' => '',
            'microsoft_client_id' => '', 'microsoft_client_secret' => '', 'microsoft_tenant' => 'common',
            'webhook_secret' => '',
        ], $saved);
    }

    public static function configured(string $provider): bool
    {
        $c = self::config();

        return (string) $c[$provider.'_client_id'] !== '' && (string) $c[$provider.'_client_secret'] !== '';
    }

    public static function redirectUri(string $provider): string
    {
        return url('/calendar/callback/'.$provider);
    }

    public static function authUrl(string $provider, string $state): string
    {
        $c = self::config();
        if ($provider === 'google') {
            return self::GOOGLE_AUTH.'?'.http_build_query([
                'client_id' => $c['google_client_id'], 'redirect_uri' => self::redirectUri($provider), 'response_type' => 'code',
                'scope' => 'openid email https://www.googleapis.com/auth/calendar.events',
                'access_type' => 'offline', 'prompt' => 'consent', 'state' => $state,
            ]);
        }

        return self::msAuthority($c).'/authorize?'.http_build_query([
            'client_id' => $c['microsoft_client_id'], 'redirect_uri' => self::redirectUri($provider), 'response_type' => 'code',
            'response_mode' => 'query', 'scope' => 'offline_access openid email Calendars.ReadWrite', 'state' => $state,
        ]);
    }

    /** Swaps the one-time code for tokens. */
    public static function exchange(string $provider, string $code): array
    {
        $c = self::config();
        $res = Http::asForm()->timeout(20)->post(self::tokenUrl($provider, $c), [
            'client_id' => $c[$provider.'_client_id'], 'client_secret' => $c[$provider.'_client_secret'],
            'code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => self::redirectUri($provider),
        ]);
        $res->throw();

        return $res->json();
    }

    public static function accountEmail(string $provider, string $accessToken): ?string
    {
        if ($provider === 'google') {
            return Http::withToken($accessToken)->timeout(15)->get(self::GOOGLE_USERINFO)->json('email');
        }
        $me = Http::withToken($accessToken)->timeout(15)->get(self::GRAPH.'/me')->json() ?? [];

        return $me['mail'] ?? $me['userPrincipalName'] ?? null;
    }

    /** A valid access token for the connection, refreshed when it is near expiry. */
    public static function token(CalendarConnection $conn): string
    {
        if ($conn->expires_at && $conn->expires_at->gt(now()->addMinute())) {
            return (string) $conn->access_token;
        }
        $c = self::config();
        $res = Http::asForm()->timeout(20)->post(self::tokenUrl($conn->provider, $c), [
            'client_id' => $c[$conn->provider.'_client_id'], 'client_secret' => $c[$conn->provider.'_client_secret'],
            'refresh_token' => $conn->refresh_token, 'grant_type' => 'refresh_token',
        ]);
        if ($res->failed()) {
            $conn->update(['status' => 'Needs reconnect']);
            $res->throw();
        }
        $data = $res->json();
        $conn->update([
            'access_token' => $data['access_token'],
            'expires_at' => now()->addSeconds((int) ($data['expires_in'] ?? 3600)),
            'refresh_token' => $data['refresh_token'] ?? $conn->refresh_token,
        ]);

        return (string) $data['access_token'];
    }

    /** Creates the event, or updates it when there is an external id. Returns the external id. */
    public static function save(CalendarConnection $conn, ?string $externalId, array $event): string
    {
        $api = self::api($conn);
        $body = self::body($conn->provider, $event);
        if ($conn->provider === 'google') {
            $cal = rawurlencode($conn->calendar_id ?: 'primary');
            $res = $externalId
                ? $api->patch(self::GOOGLE_API."/calendars/$cal/events/".rawurlencode($externalId), $body)
                : $api->post(self::GOOGLE_API."/calendars/$cal/events", $body);
        } else {
            $res = $externalId
                ? $api->patch(self::GRAPH.'/me/events/'.rawurlencode($externalId), $body)
                : $api->post(self::GRAPH.'/me/events', $body);
        }
        $res->throw();

        return (string) $res->json('id');
    }

    /** Deletes an external event. Already gone counts as done. */
    public static function remove(CalendarConnection $conn, string $externalId): void
    {
        $api = self::api($conn);
        $res = $conn->provider === 'google'
            ? $api->delete(self::GOOGLE_API.'/calendars/'.rawurlencode($conn->calendar_id ?: 'primary').'/events/'.rawurlencode($externalId))
            : $api->delete(self::GRAPH.'/me/events/'.rawurlencode($externalId));
        if (in_array($res->status(), [404, 410], true)) {
            return;
        }
        $res->throw();
    }

    /**
     * Events that changed since the last run, normalised. Google lists the whole window each time (with
     * deleted items). Microsoft returns only what changed, and the delta link is kept for next time.
     * Returns ['events' => [...], 'cursor' => string|null].
     */
    public static function changes(CalendarConnection $conn): array
    {
        $api = self::api($conn);
        $from = CarbonImmutable::now()->subDays(self::PAST_DAYS);
        $to = CarbonImmutable::now()->addDays(self::FUTURE_DAYS);
        $events = [];

        if ($conn->provider === 'google') {
            $cal = rawurlencode($conn->calendar_id ?: 'primary');
            $page = null;
            do {
                $res = $api->get(self::GOOGLE_API."/calendars/$cal/events", array_filter([
                    'timeMin' => $from->toRfc3339String(), 'timeMax' => $to->toRfc3339String(),
                    'singleEvents' => 'true', 'showDeleted' => 'true', 'maxResults' => 250, 'pageToken' => $page,
                ], fn ($v) => $v !== null));
                $res->throw();
                foreach ($res->json('items') ?? [] as $item) {
                    $events[] = self::normalise('google', $item);
                }
                $page = $res->json('nextPageToken');
            } while ($page);

            return ['events' => $events, 'cursor' => null];
        }

        $url = $conn->cursor ?: self::GRAPH.'/me/calendarView/delta?'.http_build_query([
            'startDateTime' => $from->toIso8601String(), 'endDateTime' => $to->toIso8601String(),
        ]);
        $delta = $conn->cursor;
        do {
            $res = $api->withHeaders(['Prefer' => 'outlook.timezone="UTC"'])->get($url);
            $res->throw();
            foreach ($res->json('value') ?? [] as $item) {
                $events[] = self::normalise('microsoft', $item);
            }
            $url = $res->json('@odata.nextLink');
            $delta = $res->json('@odata.deltaLink') ?? $delta;
        } while ($url);

        return ['events' => $events, 'cursor' => $delta];
    }

    /** Starts (or renews) push notifications. Returns the subscription id and when it expires. */
    public static function subscribe(CalendarConnection $conn, string $webhookSecret): array
    {
        $api = self::api($conn);
        if ($conn->provider === 'google') {
            $channel = (string) Str::uuid();
            $expires = now()->addDays(6);
            $res = $api->post(self::GOOGLE_API.'/calendars/'.rawurlencode($conn->calendar_id ?: 'primary').'/events/watch', [
                'id' => $channel, 'type' => 'web_hook', 'address' => self::hookUrl($conn),
                'token' => $webhookSecret, 'expiration' => $expires->getTimestampMs(),
            ]);
            $res->throw();

            return ['id' => $channel, 'expires' => $expires];
        }

        $expires = now()->addDays(2);
        if ($conn->subscription_id) {
            $res = $api->patch(self::GRAPH.'/subscriptions/'.rawurlencode($conn->subscription_id), ['expirationDateTime' => $expires->toIso8601String()]);
            $res->throw();

            return ['id' => $conn->subscription_id, 'expires' => $expires];
        }
        $res = $api->post(self::GRAPH.'/subscriptions', [
            'changeType' => 'created,updated,deleted', 'notificationUrl' => self::hookUrl($conn),
            'resource' => 'me/events', 'expirationDateTime' => $expires->toIso8601String(), 'clientState' => $webhookSecret,
        ]);
        $res->throw();

        return ['id' => (string) $res->json('id'), 'expires' => $expires];
    }

    /** Webhooks live under the school's address, like the other providers' webhooks. */
    private static function hookUrl(CalendarConnection $conn): string
    {
        $slug = $conn->school?->slug;

        return url('/s/'.$slug.'/hooks/'.($conn->provider === 'google' ? 'google-calendar' : 'microsoft-calendar'));
    }

    private static function api(CalendarConnection $conn): PendingRequest
    {
        return Http::withToken(self::token($conn))->acceptJson()->timeout(20);
    }

    private static function msAuthority(array $c): string
    {
        return 'https://login.microsoftonline.com/'.($c['microsoft_tenant'] ?: 'common').'/oauth2/v2.0';
    }

    private static function tokenUrl(string $provider, array $c): string
    {
        return $provider === 'google' ? self::GOOGLE_TOKEN : self::msAuthority($c).'/token';
    }

    private static function body(string $provider, array $event): array
    {
        $start = $event['start']->utc();
        $end = $event['end']->utc();
        if ($provider === 'google') {
            return [
                'summary' => $event['title'], 'location' => $event['location'], 'description' => $event['description'],
                'start' => ['dateTime' => $start->toIso8601String(), 'timeZone' => 'UTC'],
                'end' => ['dateTime' => $end->toIso8601String(), 'timeZone' => 'UTC'],
            ];
        }

        return [
            'subject' => $event['title'], 'location' => ['displayName' => $event['location']],
            'body' => ['contentType' => 'text', 'content' => $event['description']],
            'start' => ['dateTime' => $start->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
            'end' => ['dateTime' => $end->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
        ];
    }

    /** One shape for both providers: id, deleted, start, end, free (shown as free time). */
    private static function normalise(string $provider, array $item): array
    {
        if ($provider === 'google') {
            return [
                'id' => (string) $item['id'],
                'deleted' => ($item['status'] ?? '') === 'cancelled',
                'start' => isset($item['start']['dateTime']) ? CarbonImmutable::parse($item['start']['dateTime'])->utc() : null,
                'end' => isset($item['end']['dateTime']) ? CarbonImmutable::parse($item['end']['dateTime'])->utc() : null,
                'free' => ($item['transparency'] ?? '') === 'transparent',
            ];
        }

        return [
            'id' => (string) $item['id'],
            'deleted' => isset($item['@removed']) || (bool) ($item['isCancelled'] ?? false),
            'start' => isset($item['start']['dateTime']) ? CarbonImmutable::parse($item['start']['dateTime'], 'UTC') : null,
            'end' => isset($item['end']['dateTime']) ? CarbonImmutable::parse($item['end']['dateTime'], 'UTC') : null,
            'free' => ($item['showAs'] ?? 'busy') === 'free',
        ];
    }
}
