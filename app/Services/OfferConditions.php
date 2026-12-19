<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Offer;
use App\Models\OfferCondition;
use Illuminate\Validation\ValidationException;

/**
 * Conditions on an offer (for example: a birth certificate, a medical check, a fee deposit). The
 * application cannot move to Enrolled until every condition is met or a manager waives it with a
 * reason. Both are logged.
 */
class OfferConditions
{
    /** The conditions still open on an application's offers. @return list<OfferCondition> */
    public static function unmet(Application $application): array
    {
        return OfferCondition::whereIn('offer_id', $application->offers()->pluck('id'))
            ->whereNull('met_at')->whereNull('override_reason')->get()->all();
    }

    /** Stops an enrolment while conditions are open. Called from the pipeline before the move. */
    public static function guardEnrolment(Application $application): void
    {
        $open = self::unmet($application);
        if ($open) {
            throw ValidationException::withMessages([
                'stage' => 'Enrolment is blocked until these conditions are met: '.implode('; ', array_map(fn ($c) => $c->text_en, $open)),
            ]);
        }
    }

    public static function markMet(OfferCondition $condition, ?int $userId, ?int $documentId = null): OfferCondition
    {
        $condition->update(['met_at' => now(), 'met_by' => $userId, 'evidence_document_id' => $documentId]);
        Activities::log($condition->offer->application, 'system', 'Offer condition met: '.$condition->text_en, $userId);

        return $condition;
    }

    public static function waive(OfferCondition $condition, string $reason, ?int $userId): OfferCondition
    {
        $condition->update(['override_reason' => $reason, 'overridden_by' => $userId]);
        Activities::log($condition->offer->application, 'system', 'Offer condition waived: '.$condition->text_en.'. Reason: '.$reason, $userId);

        return $condition;
    }

    public static function add(Offer $offer, string $textEn, ?string $textAr, ?string $dueOn, ?int $userId): OfferCondition
    {
        $condition = OfferCondition::create(['offer_id' => $offer->id, 'text_en' => $textEn, 'text_ar' => $textAr, 'due_on' => $dueOn]);
        Activities::log($offer->application, 'system', 'Offer condition added: '.$textEn, $userId);

        return $condition;
    }
}
