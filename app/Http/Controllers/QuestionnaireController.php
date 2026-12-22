<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Questionnaire;
use App\Models\QuestionnaireResponse;
use App\Services\Questionnaires;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The assessment questionnaire builder, and recording answers for an applicant. */
class QuestionnaireController extends Controller
{
    public function index()
    {
        $this->must('forms.view');

        return Inertia::render('Questionnaires/Index', [
            'questionnaires' => Questionnaire::orderBy('name')->get()->map(fn ($q) => [
                'id' => $q->id, 'name' => $q->name, 'status' => $q->status, 'questions' => $q->questions,
                'responses' => $q->responses()->count(),
            ]),
            'types' => Questionnaires::TYPES,
            'canEdit' => (bool) auth()->user()?->can('forms.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('forms.edit');
        $data = $request->validate([
            'id' => 'nullable|integer',
            'name' => 'required|string|max:120',
            'questions' => 'required|array|min:1|max:60',
            'questions.*.label' => 'required|string|max:300',
            'questions.*.type' => 'required|string|max:20',
            'questions.*.required' => 'nullable|boolean',
            'questions.*.options' => 'nullable|array|max:20',
            'questions.*.options.*' => 'string|max:120',
        ]);
        $questions = Questionnaires::cleanQuestions($data['questions']);

        if (! empty($data['id'])) {
            $questionnaire = Questionnaire::findOrFail($data['id']);
            // Answers already recorded depend on the questions, so editing a published one is blocked.
            if ($questionnaire->status === 'Published' && $questionnaire->responses()->exists()) {
                return back()->withErrors(['name' => __('ui.questionnaire.this_questionnaire_already_has_answers')]);
            }
            $questionnaire->update(['name' => $data['name'], 'questions' => $questions]);
        } else {
            Questionnaire::create(['name' => $data['name'], 'questions' => $questions, 'status' => 'Draft']);
        }

        return back()->with('success', __('ui.questionnaire.questionnaire_saved'));
    }

    public function publish(Questionnaire $questionnaire)
    {
        $this->must('forms.publish');
        $questionnaire->update(['status' => 'Published']);

        return back()->with('success', __('ui.questionnaire.published_staff_can_now_record'));
    }

    public function fill(Questionnaire $questionnaire, Application $application)
    {
        $this->must('reviews.create');
        $existing = QuestionnaireResponse::where('questionnaire_id', $questionnaire->id)->where('application_id', $application->id)->first();

        return Inertia::render('Questionnaires/Fill', [
            'questionnaire' => ['id' => $questionnaire->id, 'name' => $questionnaire->name, 'status' => $questionnaire->status, 'questions' => $questionnaire->questions],
            'application' => ['id' => $application->id, 'ref' => $application->ref_no, 'student' => $application->student?->fullName()],
            'answers' => $existing?->answers ?? (object) [],
        ]);
    }

    public function record(Request $request, Questionnaire $questionnaire, Application $application)
    {
        $this->must('reviews.create');
        $data = $request->validate(['answers' => 'present|array']);
        Questionnaires::record($questionnaire, $application, $data['answers'], $request->user()?->id);

        return redirect("/questionnaires/{$questionnaire->id}/applications/{$application->id}")->with('success', __('ui.questionnaire.answers_saved'));
    }
}
