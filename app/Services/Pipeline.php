<?php

namespace App\Services;

use App\Models\Application;
use App\Models\ApplicationStatusHistory;
use App\Models\Message;
use App\Support\Tenant;
use App\Services\Sis\Handoffs;
use App\Services\Sis\Sis;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Moves an application to a new stage. Checks the allowed transitions and the
 * approve permission, writes a history row, notifies the parent, and fires automation.
 */
class Pipeline
{
    public static function move(Application $app, string $to, ?int $userId, ?string $reason = null, bool $system = false): Application
    {
        $from = $app->stage;

        if ($from === $to) {
            return $app;
        }

        if (!$app->canMoveTo($to)) {
            throw ValidationException::withMessages([
                'stage' => "Move from {$from} to {$to} is not allowed.",
            ]);
        }

        if ($to === 'Enrolled') {
            OfferConditions::guardEnrolment($app);
            Sections::place($app);
        }

        $needsApproval = in_array($to, ['Admission Approved', 'Rejected', 'Waitlisted'], true);
        if ($needsApproval && !$system && !auth('web')->user()?->can('applications.approve')) {
            throw new AuthorizationException('You need the approve permission for this decision.');
        }

        $app->update(['stage' => $to, 'decision_reason' => in_array($to, ['Rejected', 'Waitlisted', 'Withdrawn'], true) ? $reason : $app->decision_reason]);

        $history = ApplicationStatusHistory::create([
            'application_id' => $app->id,
            'user_id' => $userId,
            'from_stage' => $from,
            'to_stage' => $to,
            'reason' => $reason,
        ]);

        Activities::log($app, 'system', "Stage changed from {$from} to {$to}".($reason ? ": {$reason}" : ''), $userId);

        self::notifyParent($app, $to, $history->id, $userId);

        Automation::fire('application.stage_changed', $app, ['event' => $to]);

        // Phase 5 (SIS): an enrolled application joins the handoff queue. With SIS off nothing here runs.
        if ($to === 'Enrolled' && Sis::enabled()) {
            Handoffs::queue($app->refresh());
        }

        return $app->refresh();
    }

    /**
     * Emails the family when the stage is one the school marks as parent-facing. The key uses the
     * history row, so a repeat move sends again and a retry of the same move does not.
     */
    public static function notifyParent(Application $app, string $to, int $historyId, ?int $userId): ?Message
    {
        $stage = AdmissionStages::all()->firstWhere('key', $to);
        $family = $app->family;
        if (! $stage?->notify_parent || ! $family?->primary_email) {
            return null;
        }
        $lang = MessageTemplates::languageOf($family);
        $template = match ($to) {
            'Rejected' => 'admissions.decision.rejected',
            'Waitlisted' => 'admissions.decision.waitlisted',
            default => 'admissions.stage.update',
        };
        $m = MessageTemplates::render($template, [
            'family.name' => $family->name, 'student.name' => $app->student?->fullName() ?? '', 'application.ref' => $app->ref_no,
            'stage.name' => ($lang === 'ar' && $stage->label_ar) ? $stage->label_ar : $stage->label_en,
            'school.name' => Tenant::school()?->name ?? '',
        ], [$lang]);

        return Messaging::send('email', $app, $family->primary_email, $m['subject'], $m['body'], 'stage:'.$app->id.':'.$historyId, $userId, purpose: Messaging::TRANSACTIONAL);
    }
}
