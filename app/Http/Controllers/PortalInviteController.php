<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Guardian;
use App\Models\Inquiry;
use App\Services\Activities;
use App\Services\Guardians;
use App\Services\Sis\Sis;
use App\Services\Sis\Students;
use Illuminate\Database\Eloquent\Model;

/** Staff button "Invite parent to portal". */
class PortalInviteController extends Controller
{
    public function application(Application $application)
    {
        $this->must('applications.edit');
        $g = Guardians::ensureForApplication($application);
        if (! $g) {
            return $this->refused($application->inquiry?->email ?: $application->family->primary_email, $application->family_id);
        }
        if (Sis::enabled() && filled($application->student->student_no)) {
            Students::linkGuardians($application->student);
        }

        return $this->send($g, $application);
    }

    public function inquiry(Inquiry $inquiry)
    {
        $this->must('inquiries.edit');
        $g = Guardians::ensureForInquiry($inquiry);
        if (! $g) {
            return $this->refused($inquiry->email, $inquiry->family_id);
        }

        return $this->send($g, $inquiry);
    }

    private function send(Guardian $g, Model $subject)
    {
        if ($g->portalStatus() === 'active') {
            return $this->ok(__('parent_portal.invite_not_needed'));
        }
        if (! Guardians::invite($g, 'manual:'.now()->format('Ymd'), auth()->id())) {
            return $this->ok(__('parent_portal.invite_sent_today'));
        }
        Activities::log($subject, 'system', 'Portal invitation sent to '.$g->email);

        return $this->ok(__('parent_portal.invite_sent', ['email' => $g->email]));
    }

    private function refused(?string $email, ?int $familyId)
    {
        $key = match (true) {
            blank($email) => 'invite_no_email',
            Guardians::usedByAnotherFamily($email, $familyId) => 'invite_email_in_use',
            default => 'invite_email_mismatch',
        };

        return back()->withErrors(['portal' => __('parent_portal.'.$key)]);
    }
}
