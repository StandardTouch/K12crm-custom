<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Offer;
use App\Models\Review;
use App\Services\AdmissionStages;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** "My reviews" for reviewers and the approvals inbox for principals. The school scope limits both. */
class AdmissionQueueController extends Controller
{
    public function myReviews(Request $request)
    {
        $this->must('reviews.create');

        $reviews = Review::with('application.student', 'application.grade')
            ->where('reviewer_id', $request->user()->id)
            ->orderByRaw('recommendation is not null')->orderBy('due_on')->orderBy('id')
            ->paginate(30)->withQueryString()
            ->through(fn (Review $v) => [
                'id' => $v->id, 'application_id' => $v->application_id, 'ref' => $v->application->ref_no,
                'student' => $v->application->student->fullName(), 'grade' => $v->application->grade?->name,
                'stage' => $v->application->stage, 'due' => $v->due_on?->format('d M Y'),
                'overdue' => $v->due_on && $v->due_on->isPast() && ! $v->due_on->isToday() && $v->recommendation === null,
                'done' => $v->recommendation !== null,
            ]);

        return Inertia::render('Admissions/MyReviews', ['reviews' => $reviews, 'stageLabels' => AdmissionStages::labels()]);
    }

    public function approvals(Request $request)
    {
        $this->mustAny(['offers.approve', 'applications.approve']);
        $user = $request->user();

        $offers = $user->can('offers.approve')
            ? Offer::with('application.student', 'application.grade')->where('status', 'Pending approval')->oldest()->limit(100)->get()
                ->map(fn (Offer $o) => [
                    'id' => $o->id, 'application_id' => $o->application_id, 'ref' => $o->application->ref_no,
                    'student' => $o->application->student->fullName(), 'grade' => $o->application->grade?->name,
                    'drafted' => $o->created_at->diffForHumans(),
                    'drafted_by_me' => $o->drafted_by !== null && (int) $o->drafted_by === (int) $user->id,
                ])
            : [];

        $decisions = $user->can('applications.approve')
            ? Application::with('student', 'grade')->where('stage', 'Under Review')
                ->withCount(['reviews as reviews_done' => fn ($q) => $q->whereNotNull('recommendation'), 'reviews'])
                ->oldest('updated_at')->limit(100)->get()
                ->map(fn (Application $a) => [
                    'id' => $a->id, 'ref' => $a->ref_no, 'student' => $a->student->fullName(), 'grade' => $a->grade?->name,
                    'reviews_done' => $a->reviews_done, 'reviews_count' => $a->reviews_count,
                ])
            : [];

        return Inertia::render('Admissions/Approvals', ['offers' => $offers, 'decisions' => $decisions]);
    }
}
