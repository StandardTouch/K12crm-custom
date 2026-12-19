<?php

namespace App\Http\Controllers;

use App\Services\ResponseTime;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Settings > Response times: how fast a reply is due, when a follow-up is due, and when to escalate. */
class ResponseRulesController extends Controller
{
    public function index()
    {
        $this->must('settings.view');

        return Inertia::render('Settings/ResponseRules', [
            'rules' => ResponseTime::rules(),
            'days' => ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'],
            'canEdit' => (bool) auth()->user()?->can('settings.edit'),
        ]);
    }

    public function save(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate([
            'first_reply_hours' => 'required|numeric|min:0.5|max:168',
            'follow_up_days' => 'required|integer|min:1|max:60',
            'escalate_after_hours' => 'required|numeric|min:1|max:720',
            'weekend' => 'present|array|max:6',
            'weekend.*' => 'in:sun,mon,tue,wed,thu,fri,sat',
        ]);

        $school = Tenant::school();
        $school->update(['settings' => array_replace($school->settings ?? [], ['response' => [
            'first_reply_hours' => (float) $data['first_reply_hours'],
            'follow_up_days' => (int) $data['follow_up_days'],
            'escalate_after_hours' => (float) $data['escalate_after_hours'],
            'weekend' => array_values(array_unique($data['weekend'])),
        ]])]);

        return $this->ok('Response rules saved.');
    }
}
