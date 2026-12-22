<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Call;
use App\Models\Campus;
use App\Models\IntegrationSetting;
use App\Models\Inquiry;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * The AI phone assistant. It answers when the school is closed (the school forwards its after-hours line to the
 * assistant's number). It can book a tour, and every call keeps its transcript and summary.
 * Off unless the school picks a driver. Vapi is the first driver.
 *
 * [assumed] Vapi's webhook payload names (message.type, message.call, message.toolCalls or toolCallList,
 * message.artifact.transcript, message.summary) follow its public server-message format. They are not yet checked
 * against a live assistant.
 */
class VoiceAgent
{
    public const TOUR_MINUTES = 30;

    public static function config(): array
    {
        $saved = IntegrationSetting::where('service', 'voice_agent')->first();

        return array_merge(['api_key' => '', 'assistant_id' => '', 'phone_number' => '', 'webhook_secret' => ''], $saved?->config ?? []);
    }

    public static function driver(): string
    {
        return IntegrationSetting::where('service', 'voice_agent')->first()?->driver ?? 'null';
    }

    public static function enabled(): bool
    {
        return self::driver() === 'vapi' && (string) self::config()['webhook_secret'] !== '';
    }

    /** Handles one server message from the assistant. Returns the JSON body to send back. */
    public static function handle(array $payload): array
    {
        $message = $payload['message'] ?? [];
        $type = $message['type'] ?? '';

        return match ($type) {
            'tool-calls', 'function-call' => ['results' => self::runTools($message)],
            'end-of-call-report' => self::endOfCall($message),
            default => [],
        };
    }

    /** Runs each tool the assistant asked for. Only book_tour exists for now. */
    private static function runTools(array $message): array
    {
        $calls = $message['toolCalls'] ?? $message['toolCallList'] ?? [];
        if (!$calls && isset($message['functionCall'])) {
            $calls = [['id' => 'function-call', 'function' => $message['functionCall']]];
        }

        $results = [];
        foreach ($calls as $call) {
            $name = $call['function']['name'] ?? '';
            $args = $call['function']['arguments'] ?? [];
            $args = is_string($args) ? (json_decode($args, true) ?: []) : (array) $args;

            $result = match ($name) {
                'book_tour' => self::bookTour($message, $args),
                default => 'That is not something I can do on the phone. A member of the team will call back.',
            };
            $results[] = ['toolCallId' => $call['id'] ?? null, 'result' => $result];
        }

        return $results;
    }

    /** Books a tour on the first campus for the caller. Creates a lead for a new number. Returns a short result. */
    public static function bookTour(array $message, array $args): string
    {
        $phone = LeadIntake::normalisePhone((string) ($args['phone'] ?? $message['call']['customer']['number'] ?? '')) ?? '';
        $when = self::parseWhen((string) ($args['date'] ?? ''), (string) ($args['time'] ?? ''));
        if (!$when) {
            return 'I need a date and a time to book the tour. Could you tell me which day and time suit?';
        }

        $campus = Campus::orderBy('id')->first();
        if (!$campus) {
            return 'Tours are not set up yet. A member of the team will call back.';
        }

        $end = $when->copy()->addMinutes(self::TOUR_MINUTES);
        $clash = Appointment::where('campus_id', $campus->id)->where('status', 'Booked')
            ->where('starts_at', '<', $end)->where('ends_at', '>', $when)->exists();
        if ($clash) {
            return 'That time is already taken. Could you suggest another time?';
        }

        $lead = $phone ? Inquiry::where('phone', $phone)->latest('id')->first() : null;
        if (!$lead && $phone) {
            $lead = Inquiries::create([
                'parent_name' => (string) ($args['parent_name'] ?? 'Caller '.substr($phone, -4)),
                'child_name' => (string) ($args['child_name'] ?? \App\Models\Inquiry::UNKNOWN_CHILD),
                'phone' => $phone, 'language' => ($args['language'] ?? 'en') === 'ar' ? 'ar' : 'en',
                'message' => 'Booked a tour by phone.',
            ], 'call')['inquiry'];
        }

        $appointment = Appointment::create([
            'type' => 'tour', 'campus_id' => $campus->id,
            'subject_type' => $lead?->getMorphClass(), 'subject_id' => $lead?->id,
            'title' => 'Tour · '.($args['child_name'] ?? $lead?->child_name ?? 'Caller'),
            'starts_at' => $when, 'ends_at' => $end, 'status' => 'Booked',
        ]);
        if ($lead) {
            Activities::log($lead, 'system', 'Tour booked by the AI phone assistant for '.$when->format('d M Y H:i').'.');
        }
        self::markCall($message, 'Tour Booked', $lead);

        return 'Booked. The tour is on '.$when->format('l d F \a\t H:i').'. Reference '.$appointment->id.'.';
    }

    /** Stores the call with its transcript and summary. A call that booked a tour keeps that outcome. */
    private static function endOfCall(array $message): array
    {
        $providerId = (string) ($message['call']['id'] ?? '');
        $call = $providerId ? Call::where('provider_call_id', $providerId)->first() : null;
        $from = (string) ($message['call']['customer']['number'] ?? '');

        $attributes = [
            'transcript' => (string) ($message['artifact']['transcript'] ?? $message['transcript'] ?? ''),
            'summary' => (string) ($message['summary'] ?? $message['analysis']['summary'] ?? ''),
        ];
        if ($call) {
            $call->update($attributes);
        } else {
            Call::create($attributes + [
                'from_number' => $from ?: 'unknown', 'outcome' => 'Answered by AI', 'language' => 'en',
                'provider_call_id' => $providerId ?: null, 'handled_by_ai' => true, 'direction' => 'in',
            ]);
        }

        return [];
    }

    /** Records the call (or updates it) when a tool changes its outcome. */
    private static function markCall(array $message, string $outcome, ?Inquiry $lead): void
    {
        $providerId = (string) ($message['call']['id'] ?? '');
        $values = ['outcome' => $outcome, 'handled_by_ai' => true, 'subject_type' => $lead?->getMorphClass(), 'subject_id' => $lead?->id];
        $call = $providerId ? Call::where('provider_call_id', $providerId)->first() : null;
        if ($call) {
            $call->update($values);

            return;
        }
        Call::create($values + [
            'from_number' => (string) ($message['call']['customer']['number'] ?? '') ?: 'unknown',
            'language' => $lead?->language === 'ar' ? 'ar' : 'en', 'provider_call_id' => $providerId ?: null, 'direction' => 'in',
        ]);
    }

    private static function parseWhen(string $date, string $time): ?Carbon
    {
        if (trim($date) === '' || trim($time) === '') {
            return null;
        }
        try {
            $zone = Tenant::school()?->timezone ?? config('app.timezone');

            return Carbon::parse(trim($date.' '.$time), $zone);
        } catch (Throwable) {
            return null;
        }
    }

    public static function newSecret(): string
    {
        return Str::random(40);
    }
}
