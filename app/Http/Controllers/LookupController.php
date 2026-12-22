<?php

namespace App\Http\Controllers;

use App\Models\LookupValue;
use App\Services\Lookups;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Settings > Lists: each school edits its own choice lists (lost reasons first). */
class LookupController extends Controller
{
    /** Lists a school can edit. Add a list here and in Lookups::DEFAULTS. */
    public const EDITABLE = [
        'lost_reason' => 'Reasons a lead is lost',
    ];

    public function index()
    {
        $this->must('settings.view');

        return Inertia::render('Settings/Lists', [
            'lists' => collect(self::EDITABLE)->map(fn ($title, $key) => [
                'key' => $key,
                'title' => __('settings.list_titles.'.$key),
                'items' => collect(Lookups::options($key, onlyActive: false))->map(fn ($o) => [
                    'key' => $o['key'], 'label_en' => $o['label_en'], 'label_ar' => $o['label_ar'], 'is_active' => $o['is_active'],
                ])->values(),
            ])->values(),
            'canEdit' => (bool) auth()->user()?->can('settings.edit'),
        ]);
    }

    public function save(Request $request, string $list)
    {
        $this->must('settings.edit');
        abort_unless(array_key_exists($list, self::EDITABLE), 404);

        $data = $request->validate([
            'items' => 'required|array|min:1|max:50',
            'items.*.key' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/'],
            'items.*.label_en' => 'required|string|max:120',
            'items.*.label_ar' => 'nullable|string|max:120',
            'items.*.is_active' => 'boolean',
        ]);

        $keys = collect($data['items'])->pluck('key');
        abort_if($keys->count() !== $keys->unique()->count(), 422, __('settings.list_keys_unique'));
        abort_unless(collect($data['items'])->contains('is_active', true), 422, __('settings.list_keep_active'));

        $school = Tenant::school();
        DB::transaction(function () use ($list, $data, $school) {
            LookupValue::where('list', $list)->delete();
            foreach (array_values($data['items']) as $i => $item) {
                LookupValue::create([
                    'school_id' => $school->id,
                    'list' => $list,
                    'key' => $item['key'],
                    'label_en' => $item['label_en'],
                    'label_ar' => $item['label_ar'] ?? null,
                    'sort_order' => $i,
                    'is_active' => (bool) ($item['is_active'] ?? true),
                ]);
            }
        });

        return $this->ok(__('settings.list_saved'));
    }
}
