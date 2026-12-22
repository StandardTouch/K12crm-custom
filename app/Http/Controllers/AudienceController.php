<?php

namespace App\Http\Controllers;

use App\Models\Audience;
use App\Services\Audiences;
use Illuminate\Http\Request;

class AudienceController extends Controller
{
    public function store(Request $request)
    {
        $this->must('marketing.edit');
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'entity' => 'nullable|in:'.implode(',', Audiences::ENTITIES),
            'source' => 'nullable|string|max:40',
            'status' => 'nullable|string|max:40',
            'stage' => 'nullable|string|max:40',
            'outstanding' => 'nullable|boolean',
        ]);

        Audience::create([
            'name' => $data['name'],
            'entity' => $data['entity'] ?? 'inquiries',
            'filters' => Audiences::clean($data),
            'created_by' => $request->user()?->id,
        ]);

        return $this->ok(__('ui.audience.audience_saved'));
    }

    public function destroy(Audience $audience)
    {
        $this->must('marketing.edit');
        $audience->delete();

        return $this->ok(__('ui.audience.audience_removed'));
    }
}
