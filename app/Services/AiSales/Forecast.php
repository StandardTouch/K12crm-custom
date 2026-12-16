<?php

namespace App\Services\AiSales;

use App\Models\Inquiry;
use App\Models\LeadForecast;
use App\Models\LeadMemory;
use App\Models\Message;
use App\Support\Tenant;

/**
 * Rules-based forecast v1. It never shows a probability: that needs history we have not validated yet
 * (see the forecast:backtest command). It shows a tier, how complete the evidence is, the signals, the blockers,
 * what is unknown, and the single question whose answer would change the tier most.
 */
class Forecast
{
    public static function horizon(): int
    {
        return (int) (Tenant::school()?->setting('ai.forecast_days', 60) ?? 60);
    }

    public static function compute(Inquiry $lead): LeadForecast
    {
        $positives = $blockers = $unknowns = [];
        $score = 0;
        $known = 0;
        $checks = 6;

        if ($lead->grade_id) { $known++; } else { $unknowns[] = 'grade'; }
        if ($lead->child_dob) { $known++; } else { $unknowns[] = 'child_dob'; }

        $tour = $lead->activities()->where('body', 'like', '%tour%')->exists() || $lead->status === 'Tour Booked';
        if ($tour) { $score += 3; $positives[] = 'tour'; $known++; } else { $unknowns[] = 'tour'; }

        $replied = Message::where('subject_type', $lead->getMorphClass())->where('subject_id', $lead->id)->where('direction', 'in')->exists();
        if ($replied) { $score += 2; $positives[] = 'parent_replied'; $known++; } else { $unknowns[] = 'parent_engagement'; }

        $objections = LeadMemory::where('inquiry_id', $lead->id)->where('kind', 'objection')->where('status', '!=', 'superseded')->count();
        if ($objections) { $score -= $objections; $blockers[] = 'open_objection'; }
        $known++; // objections are known either way

        $deadline = LeadMemory::where('inquiry_id', $lead->id)->where('kind', 'fact')->where('text', 'like', '%start%')->exists();
        if ($deadline) { $score += 2; $positives[] = 'start_date'; $known++; } else { $unknowns[] = 'start_date'; }

        $idleDays = $lead->last_parent_contact_at ? (int) $lead->last_parent_contact_at->diffInDays(now()) : (int) $lead->created_at->diffInDays(now());
        if ($idleDays > 14) { $score -= 2; $blockers[] = 'gone_quiet'; }
        if ($lead->status === 'Lost') { $blockers[] = 'lost'; }

        $completeness = (int) round($known / $checks * 100);
        $tier = match (true) {
            $lead->status === 'Lost' => 'Cold',
            $completeness < 40 => 'Unknown',
            $score >= 5 => 'Hot',
            $score >= 2 => 'Warm',
            $score >= 0 => 'Cool',
            default => 'Cold',
        };

        $questions = [
            'start_date' => 'When does the family want their child to start?',
            'tour' => 'Would they like to visit the school for a tour?',
            'grade' => 'Which grade is the child applying for?',
            'child_dob' => "What is the child's date of birth?",
            'parent_engagement' => 'Has the parent replied since the first contact?',
        ];
        $ask = collect(array_keys($questions))->first(fn ($k) => in_array($k, $unknowns, true));

        return LeadForecast::create([
            'inquiry_id' => $lead->id, 'horizon_days' => self::horizon(), 'tier' => $tier, 'probability' => null,
            'completeness' => $completeness, 'positives' => $positives, 'blockers' => $blockers, 'unknowns' => $unknowns,
            'missing_question' => $ask ? $questions[$ask] : null, 'computed_at' => now(),
        ]);
    }

    public static function latest(Inquiry $lead): LeadForecast
    {
        $f = LeadForecast::where('inquiry_id', $lead->id)->latest('computed_at')->first();

        return $f && $f->computed_at->gt(now()->subHours(6)) ? $f : self::compute($lead);
    }
}
