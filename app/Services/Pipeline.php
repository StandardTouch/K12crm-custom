<?php

namespace App\Services;

use App\Models\Application;
use App\Models\ApplicationStatusHistory;
use App\Services\Sis\Handoffs;
use App\Services\Sis\Sis;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves an application to a new stage. Checks the allowed transitions and the
 * approve permission, writes a history row, notifies the parent, and fires automation.
 */
class Pipeline
{
    /** Stages that are an admission decision and need the approve permission. */
    public const APPROVAL_STAGES = ['Admission Approved', 'Rejected', 'Waitlisted'];

    /**
     * @param array{quiet?: bool, section_id?: ?int} $options quiet: no parent email. section_id: chosen section for Enrolled.
     */
    public static function move(Application $app, string $to, ?int $userId, ?string $reason = null, bool $system = false, array $options = []): Application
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

        $needsApproval = in_array($to, self::APPROVAL_STAGES, true);
        if ($needsApproval && !$system && !auth('web')->user()?->can('applications.approve')) {
            throw new AuthorizationException('You need the approve permission for this decision.');
        }

        $withdrawsEnrolled = $from === 'Enrolled' && $to === 'Withdrawn';
        if ($withdrawsEnrolled) {
            if (!$system && !auth('web')->user()?->can('applications.approve')) {
                throw new AuthorizationException(__('admissions_flow.withdraw_permission'));
            }
            if (mb_strlen(trim((string) $reason)) < 10) {
                throw ValidationException::withMessages(['reason' => __('admissions_flow.withdraw_reason')]);
            }
        }

        // One transaction, so a refused seat or section leaves the stage and the history untouched.
        $freed = DB::transaction(function () use ($app, $from, $to, $userId, $reason, $options, $withdrawsEnrolled) {
            $section = null;
            $freed = null;
            if ($to === 'Enrolled') {
                OfferConditions::guardEnrolment($app);
                $section = Sections::place($app, $options['section_id'] ?? null);
                Seats::consumeOnEnrol($app, $section !== null);
            }
            if ($withdrawsEnrolled) {
                $freed = Seats::releaseEnrolment($app);
            }

            $app->update(['stage' => $to, 'decision_reason' => in_array($to, ['Rejected', 'Waitlisted', 'Withdrawn'], true) ? $reason : $app->decision_reason]);

            ApplicationStatusHistory::create([
                'application_id' => $app->id,
                'user_id' => $userId,
                'from_stage' => $from,
                'to_stage' => $to,
                'reason' => $reason,
            ]);
            Activities::log($app, 'system', "Stage changed from {$from} to {$to}".($reason ? ": {$reason}" : ''), $userId);

            return $freed;
        });

        if ($freed) {
            Seats::notifyWaitlistIfSeatFree($freed->fresh());
        }
        if (in_array($to, Application::END_STATUSES, true)) {
            Seats::releaseFor($app, 'Released', $to !== 'Waitlisted');
        }

        if (empty($options['quiet'])) {
            Messaging::send('email', $app, $app->family->primary_email, 'Application update: '.$to,
                "Your application {$app->ref_no} is now at stage: {$to}.", 'stage:'.$app->id.':'.$to, $userId);
        }

        Automation::fire('application.stage_changed', $app, ['event' => $to]);

        // Phase 5 (SIS): an enrolled application joins the handoff queue. With SIS off nothing here runs.
        if ($to === 'Enrolled' && Sis::enabled()) {
            Handoffs::queue($app->refresh());
        }

        return $app->refresh();
    }
}
