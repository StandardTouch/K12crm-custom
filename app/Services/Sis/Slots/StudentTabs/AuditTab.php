<?php

namespace App\Services\Sis\Slots\StudentTabs;

use App\Models\Student;
use App\Models\User;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\StudentProfile;

/** The audit trail of one student: who changed what, and when (sis_audit.view only). */
class AuditTab implements Slot
{
    public function key(): string
    {
        return 'audit';
    }

    public function order(): int
    {
        return 90;
    }

    public function label(): string
    {
        return 'sis_students.tab_audit';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof User && $subject instanceof Student
            && $viewer->can('sis_audit.view') && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $rows = StudentProfile::auditTrail($subject);
        $users = User::whereIn('id', $rows->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        return [
            'rows' => $rows->map(fn ($r) => [
                'id' => $r->id,
                'at' => $r->created_at?->format('Y-m-d H:i'),
                'actor' => $r->user_id ? ($users[$r->user_id] ?? '#'.$r->user_id) : __('sis_students.audit_system'),
                'source' => $r->source,
                'action' => $r->action,
                'before' => $r->before,
                'after' => $r->after,
            ])->values(),
        ];
    }
}
