<?php

namespace App\Http\Controllers;

use App\Services\CalendarTasks;
use App\Models\CalendarBusyBlock;
use App\Models\CalendarConnection;
use App\Models\CalendarEventLink;
use App\Models\IntegrationSetting;
use App\Services\CalendarSync;
use App\Services\Calendars\CalendarApi;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Throwable;

/** Each staff member connects their own calendar. Admins enter the school's app keys once. */
class CalendarConnectionController extends Controller
{
    public function index(Request $request)
    {
        $this->must('calendar.sync');
        $user = $request->user();
        $config = CalendarApi::config();

        return Inertia::render('Calendar/Connections', [
            'providers' => collect(CalendarApi::PROVIDERS)->map(function (string $p) use ($user) {
                $conn = CalendarConnection::where('user_id', $user->id)->where('provider', $p)->first();

                return [
                    'key' => $p, 'label' => $p === 'google' ? 'Google Calendar' : 'Microsoft Outlook',
                    'configured' => CalendarApi::configured($p),
                    'connected' => (bool) $conn, 'status' => $conn?->status, 'account' => $conn?->account_email,
                    'lastSynced' => $conn?->last_synced_at?->diffForHumans(), 'lastError' => $conn?->last_error,
                ];
            })->values(),
            'canConfigure' => (bool) $user->can('settings.edit'),
            'config' => [
                'google_client_id' => (string) $config['google_client_id'],
                'has_google_secret' => (string) $config['google_client_secret'] !== '',
                'microsoft_client_id' => (string) $config['microsoft_client_id'],
                'has_microsoft_secret' => (string) $config['microsoft_client_secret'] !== '',
                'microsoft_tenant' => (string) $config['microsoft_tenant'],
            ],
            'redirects' => [
                'google' => CalendarApi::redirectUri('google'),
                'microsoft' => CalendarApi::redirectUri('microsoft'),
            ],
            'crmTasks' => CalendarTasks::enabled(),
            'canSetCrmTasks' => (bool) $user->can('settings.edit'),
        ]);
    }

    /** Whether open CRM tasks also appear on staff calendars. A school setting, so only settings editors change it. */
    public function setCrmTasks(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate(['enabled' => 'required|boolean']);
        CalendarTasks::setEnabled((bool) $data['enabled']);

        return $this->ok($data['enabled'] ? 'CRM tasks now show on staff calendars.' : 'CRM tasks are no longer on staff calendars.');
    }

    /** Admins only. Blank secrets keep the saved ones. */
    public function saveSettings(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate([
            'google_client_id' => 'nullable|string|max:255', 'google_client_secret' => 'nullable|string|max:255',
            'microsoft_client_id' => 'nullable|string|max:255', 'microsoft_client_secret' => 'nullable|string|max:255',
            'microsoft_tenant' => 'nullable|string|max:80|regex:/^[a-z0-9.\-]+$/i',
        ]);
        $current = IntegrationSetting::where('service', 'calendar')->first()?->config ?? [];
        $config = [
            'google_client_id' => trim((string) ($data['google_client_id'] ?? $current['google_client_id'] ?? '')),
            'google_client_secret' => trim((string) ($data['google_client_secret'] ?? '')) ?: ($current['google_client_secret'] ?? ''),
            'microsoft_client_id' => trim((string) ($data['microsoft_client_id'] ?? $current['microsoft_client_id'] ?? '')),
            'microsoft_client_secret' => trim((string) ($data['microsoft_client_secret'] ?? '')) ?: ($current['microsoft_client_secret'] ?? ''),
            'microsoft_tenant' => trim((string) ($data['microsoft_tenant'] ?? '')) ?: 'common',
            'webhook_secret' => $current['webhook_secret'] ?? Str::random(40),
        ];
        IntegrationSetting::updateOrCreate(['service' => 'calendar'], ['driver' => 'oauth', 'config' => $config]);

        return $this->ok('Calendar settings saved.');
    }

    public function connect(Request $request, string $provider)
    {
        $this->must('calendar.sync');
        abort_unless(in_array($provider, CalendarApi::PROVIDERS, true), 404);
        if (!CalendarApi::configured($provider)) {
            return redirect('/calendar/connections')->withErrors(['calendar' => 'The school has not set up this calendar yet. An admin enters the app keys in calendar settings.']);
        }
        $state = Str::random(40);
        $request->session()->put('calendar_oauth', ['provider' => $provider, 'state' => $state, 'user' => $request->user()->id]);

        return redirect(CalendarApi::authUrl($provider, $state));
    }

    public function callback(Request $request, string $provider)
    {
        $this->must('calendar.sync');
        $expected = $request->session()->pull('calendar_oauth');
        abort_unless($expected && $expected['provider'] === $provider && $expected['user'] === $request->user()->id
            && hash_equals((string) $expected['state'], (string) $request->query('state')), 403);

        if ($request->query('error') || !$request->query('code')) {
            return redirect('/calendar/connections')->withErrors(['calendar' => 'The calendar was not connected.']);
        }

        try {
            $tokens = CalendarApi::exchange($provider, (string) $request->query('code'));
            $conn = CalendarConnection::updateOrCreate(
                ['user_id' => $request->user()->id, 'provider' => $provider],
                [
                    'access_token' => $tokens['access_token'], 'refresh_token' => $tokens['refresh_token'] ?? null,
                    'expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)), 'calendar_id' => 'primary',
                    'cursor' => null, 'status' => 'Connected', 'last_error' => null,
                    'account_email' => CalendarApi::accountEmail($provider, $tokens['access_token']),
                ],
            );
        } catch (Throwable $e) {
            return redirect('/calendar/connections')->withErrors(['calendar' => 'The calendar could not be connected: '.Str::limit($e->getMessage(), 160)]);
        }

        $secret = (string) CalendarApi::config()['webhook_secret'];
        if ($secret !== '') {
            try {
                $sub = CalendarApi::subscribe($conn, $secret);
                $conn->update(['subscription_id' => $sub['id'], 'subscription_expires_at' => $sub['expires']]);
            } catch (Throwable $e) {
                $conn->update(['last_error' => 'Live updates are off for now; the 15-minute check still runs.']);
            }
        }

        return redirect('/calendar/connections')->with('success', ucfirst($provider).' calendar connected.');
    }

    public function disconnect(Request $request, string $provider)
    {
        $this->must('calendar.sync');
        $conn = CalendarConnection::where('user_id', $request->user()->id)->where('provider', $provider)->first();
        if ($conn) {
            CalendarEventLink::where('calendar_connection_id', $conn->id)->delete();
            CalendarBusyBlock::where('calendar_connection_id', $conn->id)->delete();
            $conn->delete();
        }

        return $this->ok('Calendar disconnected. Events already in it stay there.');
    }
}
