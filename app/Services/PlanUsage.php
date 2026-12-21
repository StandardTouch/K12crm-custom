<?php

namespace App\Services;

use App\Models\School;
use Illuminate\Support\Facades\DB;

/** Usage this month against the school's plan caps. Shown to the super admin; caps are not enforced yet. */
class PlanUsage
{
    /** @return array{seats: array, messages: array, ai_calls: array, plan: ?string} */
    public static function forSchool(School $school): array
    {
        $plan = $school->plan_id ? DB::table('plans')->where('id', $school->plan_id)->first() : null;
        $start = now()->startOfMonth();

        $seats = DB::table('school_user')->where('school_id', $school->id)->count();
        $messages = DB::table('messages')->where('school_id', $school->id)->where('created_at', '>=', $start)->count();
        $ai = DB::table('ai_actions')->where('school_id', $school->id)->where('created_at', '>=', $start)->count();

        return [
            'plan' => $plan?->name,
            'seats' => ['used' => $seats, 'cap' => $plan?->seat_cap],
            'messages' => ['used' => $messages, 'cap' => $plan?->monthly_message_cap],
            'ai_calls' => ['used' => $ai, 'cap' => $plan?->ai_call_cap],
        ];
    }
}
