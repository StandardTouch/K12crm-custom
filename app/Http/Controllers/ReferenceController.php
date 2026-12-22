<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Services\References;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Staff side: ask a referee for a confidential reference. */
class ReferenceController extends Controller
{
    public function send(Request $request, Application $application)
    {
        $this->must('applications.edit');
        $data = $request->validate([
            'referee_name' => 'required|string|max:120',
            'referee_email' => 'required|email|max:190',
        ]);

        References::send($application, $data['referee_name'], $data['referee_email'], $request->user()->id);

        return $this->ok(__('ui.references.reference_request_sent_to', ['name' => $data['referee_name']]));
    }
}
