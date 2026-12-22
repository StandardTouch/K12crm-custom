<?php

namespace App\Http\Controllers;

use App\Models\Offer;
use App\Models\OfferCondition;
use App\Services\OfferConditions;
use Illuminate\Http\Request;

class OfferConditionController extends Controller
{
    public function store(Request $request, Offer $offer)
    {
        $this->must('offers.create');
        $data = $request->validate([
            'text_en' => 'required|string|max:500', 'text_ar' => 'nullable|string|max:500', 'due_on' => 'nullable|date|after:today',
        ]);
        OfferConditions::add($offer, $data['text_en'], $data['text_ar'] ?? null, $data['due_on'] ?? null, $request->user()->id);

        return $this->ok(__('ui.offer_condition.condition_added_to_the_offer'));
    }

    public function met(Request $request, OfferCondition $condition)
    {
        $this->must('applications.edit');
        $data = $request->validate(['document_id' => 'nullable|integer']);
        $docId = $data['document_id'] ?? null;
        if ($docId && ! $condition->offer->application->documents()->whereKey($docId)->exists()) {
            abort(404);
        }
        OfferConditions::markMet($condition, $request->user()->id, $docId);

        return $this->ok(__('ui.offer_condition.condition_marked_as_met'));
    }

    /** Waiving a condition is a decision, so it needs approval rights and a reason. */
    public function waive(Request $request, OfferCondition $condition)
    {
        $this->must('offers.approve');
        $data = $request->validate(['reason' => 'required|string|min:5|max:300']);
        OfferConditions::waive($condition, $data['reason'], $request->user()->id);

        return $this->ok(__('ui.offer_condition.condition_waived_the_reason_is'));
    }
}
