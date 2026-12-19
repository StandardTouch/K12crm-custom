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
            'source' => 'nullable|string|max:40',
            'status' => 'nullable|string|max:40',
        ]);

        Audience::create([
            'name' => $data['name'],
            'entity' => 'inquiries',
            'filters' => Audiences::clean($data),
            'created_by' => $request->user()?->id,
        ]);

        return $this->ok('Audience saved.');
    }

    public function destroy(Audience $audience)
    {
        $this->must('marketing.edit');
        $audience->delete();

        return $this->ok('Audience removed.');
    }
}
