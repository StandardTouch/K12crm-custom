<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Inquiry;
use App\Services\Activities;
use App\Services\Ai;
use Illuminate\Http\Request;
use App\Rules\SchoolExists;

/** AI endpoints return JSON for the staff UI. Staff must review drafts; nothing is sent automatically. */
class AiController extends Controller
{
    /** Summary, reply drafts, translation and form drafts need the school's AI switch. */
    private function aiOn(): void
    {
        abort_unless(Ai::enabled(), 403, __('settings.ai_off'));
    }

    public function ask(Request $request)
    {
        $this->must('ai.use');
        $data = $request->validate(['question' => 'required|string|max:400', 'language' => 'nullable|in:en,ar']);

        return response()->json(Ai::answer($data['question'], $data['language'] ?? 'en') + ['llm' => Ai::usingLlm()]);
    }

    /** Public website widget: same knowledge base, no staff permission needed. */
    public function publicAsk(Request $request, string $school)
    {
        $data = $request->validate(['question' => 'required|string|max:400', 'language' => 'nullable|in:en,ar']);

        return response()->json(Ai::answer($data['question'], $data['language'] ?? 'en') + ['llm' => Ai::usingLlm()]);
    }

    public function summarise(Request $request)
    {
        $this->must('ai.use');
        $this->aiOn();
        $data = $request->validate(['type' => 'required|in:inquiry,application', 'id' => 'required|integer']);
        $record = $data['type'] === 'inquiry' ? Inquiry::findOrFail($data['id']) : Application::findOrFail($data['id']);

        return response()->json(['text' => Ai::summarise($record)]);
    }

    public function draftReply(Request $request)
    {
        $this->must('ai.use');
        $this->aiOn();
        $data = $request->validate(['inquiry_id' => ['required', 'integer', new SchoolExists('inquiries')]]);

        return response()->json(['text' => Ai::draftReply(Inquiry::findOrFail($data['inquiry_id']))]);
    }

    public function translate(Request $request)
    {
        $this->must('ai.use');
        $this->aiOn();
        $data = $request->validate(['text' => 'required|string|max:1000', 'to' => 'required|in:en,ar']);

        return response()->json(['text' => Ai::translate($data['text'], $data['to'])]);
    }

    public function draftForm(Request $request)
    {
        $this->must('forms.edit');
        $this->aiOn();
        $data = $request->validate(['request' => 'required|string|max:300', 'audience' => 'required|string']);

        return response()->json(Ai::draftForm($data['request'], $data['audience']));
    }
}
