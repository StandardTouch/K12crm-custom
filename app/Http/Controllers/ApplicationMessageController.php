<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Message;
use App\Services\Messaging;
use Illuminate\Http\Request;

/** Staff replies to the family from the application page. */
class ApplicationMessageController extends Controller
{
    public function store(Request $request, Application $application)
    {
        $this->must('inbox.create');
        $data = $request->validate(['body' => 'required|string|max:1000']);
        $to = Message::where('subject_type', $application->getMorphClass())->where('subject_id', $application->id)
            ->where('direction', 'in')->where('channel', 'email')->latest('id')->value('to_address')
            ?: $application->family->primary_email;
        if (blank($to)) {
            return back()->withErrors(['reply' => __('parent_portal.invite_no_email')]);
        }
        $locale = $application->family->preferred_language === 'ar' ? 'ar' : 'en';
        Messaging::send('email', $application, $to, __('parent_portal.reply_subject', ['ref' => $application->ref_no], $locale), $data['body'], null, auth()->id());

        return $this->ok(__('parent_portal.reply_sent'));
    }
}
