<?php

namespace App\Http\Controllers;

use App\Models\MessageTemplate;
use App\Services\MessageTemplates;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class MessageTemplateController extends Controller
{
    public function index()
    {
        $this->must('settings.view');
        MessageTemplates::ensureDefaults();

        $rows = MessageTemplate::all()->groupBy('key');

        return Inertia::render('Settings/Templates', [
            'templates' => collect(MessageTemplates::DEFAULTS)->map(function ($def, $key) use ($rows) {
                $languages = [];
                foreach (['en', 'ar'] as $lang) {
                    $row = $rows[$key]?->firstWhere('language', $lang);
                    $languages[$lang] = $row ? [
                        'subject' => (string) $row->subject, 'body' => $row->body, 'wa_status' => $row->wa_status, 'exists' => true,
                    ] : ['subject' => '', 'body' => '', 'wa_status' => 'Not submitted', 'exists' => false];
                }

                return ['key' => $key, 'label' => $def['label'], 'languages' => $languages];
            })->values(),
            'fields' => collect(MessageTemplates::FIELDS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'samples' => MessageTemplates::sample(),
            'waStatuses' => MessageTemplates::WA_STATUSES,
            'canEdit' => (bool) auth('web')->user()?->can('settings.edit'),
        ]);
    }

    public function save(Request $request, string $key)
    {
        $this->must('settings.edit');
        $def = $this->definition($key);

        $data = $request->validate([
            'languages' => 'required|array',
            'languages.en.subject' => 'nullable|string|max:200',
            'languages.en.body' => 'required|string|max:4000',
            'languages.ar.subject' => 'nullable|string|max:200',
            'languages.ar.body' => 'nullable|string|max:4000',
        ]);

        MessageTemplates::ensureDefaults();

        foreach (array_keys($def['languages']) as $lang) {
            $text = $data['languages'][$lang] ?? null;
            if (! $text || trim((string) ($text['body'] ?? '')) === '') {
                continue;
            }

            $unknown = MessageTemplates::unknownFields((string) ($text['subject'] ?? ''), $text['body']);
            if ($unknown) {
                throw ValidationException::withMessages([
                    "languages.$lang.body" => __('settings.unknown_merge_field', ['fields' => implode(', ', array_map(fn ($f) => '{{'.$f.'}}', $unknown))]),
                ]);
            }

            MessageTemplate::updateOrCreate(
                ['key' => $key, 'language' => $lang],
                ['subject' => $text['subject'] ?: null, 'body' => $text['body']],
            );
        }

        return back()->with('success', __('settings.template_saved'));
    }

    public function whatsapp(Request $request, string $key)
    {
        $this->must('settings.edit');
        $this->definition($key);
        MessageTemplates::ensureDefaults();

        $data = $request->validate([
            'language' => 'required|in:en,ar',
            'status' => 'required|in:'.implode(',', MessageTemplates::WA_STATUSES),
        ]);

        MessageTemplate::where('key', $key)->where('language', $data['language'])
            ->update(['wa_status' => $data['status']]);

        return back()->with('success', __('settings.wa_status_updated'));
    }

    private function definition(string $key): array
    {
        abort_unless(isset(MessageTemplates::DEFAULTS[$key]), 404);

        return MessageTemplates::DEFAULTS[$key];
    }
}
