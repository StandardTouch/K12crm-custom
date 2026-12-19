<?php

namespace App\Http\Controllers;

use App\Models\CalendarConnection;
use App\Services\CalendarSync;
use App\Services\Calendars\CalendarApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Push notifications from Google and Microsoft. Each notification names a subscription, which names the
 * school and the staff calendar. The shared secret is checked before anything runs.
 */
class CalendarWebhookController extends Controller
{
    public function google(Request $request)
    {
        $channel = (string) $request->header('X-Goog-Channel-ID');
        $conn = CalendarConnection::withoutGlobalScopes()->where('subscription_id', $channel)->first();
        if (!$conn) {
            return response('', 404);
        }
        $token = (string) $request->header('X-Goog-Channel-Token');
        $valid = $token !== '' && CalendarSync::inSchool($conn->school_id, fn () => hash_equals((string) CalendarApi::config()['webhook_secret'], $token));
        if (!$valid) {
            return response('', 403);
        }
        if ($request->header('X-Goog-Resource-State') !== 'sync') {
            CalendarSync::syncNow($conn);
        }

        return response('', 200);
    }

    public function microsoft(Request $request)
    {
        if ($token = $request->query('validationToken')) {
            return response((string) $token, 200)->header('Content-Type', 'text/plain');
        }

        $seen = [];
        foreach ($request->input('value', []) as $note) {
            $conn = CalendarConnection::withoutGlobalScopes()->where('subscription_id', $note['subscriptionId'] ?? '')->first();
            if (!$conn || isset($seen[$conn->id])) {
                continue;
            }
            $clientState = (string) ($note['clientState'] ?? '');
            $valid = $clientState !== '' && CalendarSync::inSchool($conn->school_id, fn () => hash_equals((string) CalendarApi::config()['webhook_secret'], $clientState));
            if (!$valid) {
                Log::warning('Calendar notification with a bad client state was ignored.');
                continue;
            }
            $seen[$conn->id] = true;
            CalendarSync::syncNow($conn);
        }

        return response('', 202);
    }
}
