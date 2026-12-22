<?php

namespace App\Http\Controllers;

use App\Models\AdmissionStage;
use App\Models\Application;
use App\Models\StageTransition;
use App\Services\AdmissionStages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Settings > Admission stages. Labels, order, colours, which stages are active, and the allowed moves.
 * Built-in stages can be renamed and reordered but never deactivated, because seats, offers and
 * finance depend on them. A custom stage can be deactivated only when no application is in it.
 */
class AdmissionStageController extends Controller
{
    public function index()
    {
        $this->must('settings.view');
        AdmissionStages::ensure();
        $counts = Application::selectRaw('stage, count(*) as n')->groupBy('stage')->pluck('n', 'stage');

        return Inertia::render('Settings/Stages', [
            'stages' => AdmissionStages::all()->map(fn (AdmissionStage $s) => [
                'key' => $s->key, 'label_en' => $s->label_en, 'label_ar' => $s->label_ar, 'sort' => $s->sort,
                'colour' => $s->colour, 'is_system' => $s->is_system, 'ended' => $s->ended, 'active' => $s->active, 'notify_parent' => (bool) $s->notify_parent,
                'applications' => (int) ($counts[$s->key] ?? 0),
            ])->values(),
            'transitions' => AdmissionStages::transitions(),
            'canEdit' => (bool) (auth('web')->user()?->can('settings.edit') || auth('web')->user()?->can('settings.admissions.manage')),
        ]);
    }

    public function save(Request $request)
    {
        $this->mustAny(['settings.edit', 'settings.admissions.manage']);
        $data = $request->validate([
            'stages' => 'required|array|min:2|max:60',
            'stages.*.key' => 'nullable|string|max:60',
            'stages.*.label_en' => 'required|string|max:80',
            'stages.*.label_ar' => 'nullable|string|max:80',
            'stages.*.sort' => 'required|integer|min:0|max:9999',
            'stages.*.colour' => 'nullable|string|max:9',
            'stages.*.ended' => 'required|boolean',
            'stages.*.active' => 'required|boolean',
            'stages.*.notify_parent' => 'nullable|boolean',
            'transitions' => 'array|max:2000',
            'transitions.*.from' => 'required|string|max:60',
            'transitions.*.to' => 'required|string|max:60',
        ]);

        $existing = AdmissionStage::all()->keyBy('key');
        $counts = Application::selectRaw('stage, count(*) as n')->groupBy('stage')->pluck('n', 'stage');
        $keysSeen = [];
        $errors = [];

        // Work out each row's key. A new stage's key is its English label, and it must be new.
        $rows = [];
        foreach ($data['stages'] as $i => $row) {
            $key = $row['key'] ?: trim($row['label_en']);
            if ($row['key'] === null || $row['key'] === '') {
                if ($existing->has($key) || in_array($key, $keysSeen, true)) {
                    $errors["stages.$i.label_en"] = __('settings.stage_exists');
                    continue;
                }
            } elseif (! $existing->has($key)) {
                $errors["stages.$i.key"] = __('settings.stage_unknown');
                continue;
            }
            if (in_array($key, $keysSeen, true)) {
                $errors["stages.$i.key"] = __('settings.stage_twice');
                continue;
            }
            $keysSeen[] = $key;

            $current = $existing->get($key);
            if ($current) {
                if ($current->is_system && ! $row['active']) {
                    $errors["stages.$i.active"] = __('settings.stage_builtin_off');
                }
                if (! $row['active'] && ($counts[$key] ?? 0) > 0) {
                    $errors["stages.$i.active"] = __('settings.stage_in_use');
                }
            }
            $rows[] = ['key' => $key, 'row' => $row, 'current' => $current];
        }

        // Every built-in stage must still be on the screen.
        foreach ($existing as $key => $stage) {
            if ($stage->is_system && ! in_array($key, $keysSeen, true)) {
                $errors['stages'] = __('settings.stage_builtin_missing', ['key' => $key]);
            }
        }
        // Custom stages that are not on the screen are kept as they are: they can only be turned off.
        foreach ($existing as $key => $stage) {
            if (! $stage->is_system && ! in_array($key, $keysSeen, true)) {
                $errors['stages'] = __('settings.stage_custom_missing', ['key' => $key]);
            }
        }

        $validKeys = array_column($rows, 'key');
        $transitions = [];
        foreach ($data['transitions'] ?? [] as $t) {
            if (in_array($t['from'], $validKeys, true) && in_array($t['to'], $validKeys, true) && $t['from'] !== $t['to']) {
                $transitions[$t['from'].'|'.$t['to']] = [$t['from'], $t['to']];
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($rows, $transitions) {
            foreach ($rows as $item) {
                $r = $item['row'];
                $attrs = [
                    'label_en' => trim($r['label_en']), 'label_ar' => $r['label_ar'] ? trim($r['label_ar']) : null,
                    'sort' => $r['sort'], 'colour' => $r['colour'] ?: null,
                    'active' => $item['current']?->is_system ? true : (bool) $r['active'],
                    'ended' => $item['current']?->is_system ? $item['current']->ended : (bool) $r['ended'],
                    // A payload without the field keeps the saved value.
                    'notify_parent' => isset($r['notify_parent']) ? (bool) $r['notify_parent'] : (bool) ($item['current']?->notify_parent ?? false),
                ];
                if ($item['current']) {
                    $item['current']->update($attrs);
                } else {
                    AdmissionStage::create($attrs + ['key' => $item['key'], 'is_system' => false]);
                }
            }
            StageTransition::query()->delete();
            foreach ($transitions as [$from, $to]) {
                StageTransition::create(['from_key' => $from, 'to_key' => $to]);
            }
        });

        return $this->ok(__('settings.stages_saved'));
    }
}
