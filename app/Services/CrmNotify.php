<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Inquiry;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\CrmNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bell notifications for CRM work. The school always comes from the record, never from Tenant,
 * because some jobs walk over every school's records.
 */
class CrmNotify
{
    public static function send(int $schoolId, iterable $userIds, string $kind, array $params, ?string $path, ?int $except = null): int
    {
        $ids = collect($userIds)->filter()->map(fn ($id) => (int) $id)->reject(fn ($id) => $id === $except)->unique();
        if ($ids->isEmpty()) {
            return 0;
        }
        $users = User::whereIn('id', $ids)->whereHas('schools', fn ($q) => $q->where('schools.id', $schoolId))->get();
        Notification::send($users, new CrmNotification($kind, $schoolId, $params, $path));

        return $users->count();
    }

    public static function managerIds(int $schoolId): Collection
    {
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($schoolId);
        try {
            if (! Role::where('name', 'Admissions manager')->where('school_id', $schoolId)->exists()) {
                return collect();
            }

            return User::role('Admissions manager')->whereHas('schools', fn ($q) => $q->where('schools.id', $schoolId))->pluck('id');
        } finally {
            $registrar->setPermissionsTeamId($previous);
        }
    }

    public static function leadAssigned(Inquiry $i, ?int $by): int
    {
        return self::send($i->school_id, [$i->assignee_id], 'lead_assigned', ['name' => $i->parent_name, 'ref' => $i->ref_no], '/inquiries/'.$i->id, $by);
    }

    public static function applicationAssigned(Application $a, ?int $by): int
    {
        return self::send($a->school_id, [$a->assignee_id], 'application_assigned', ['ref' => $a->ref_no], '/applications/'.$a->id, $by);
    }

    public static function ticketAssigned(Ticket $t, ?int $by): int
    {
        return self::send($t->school_id, [$t->assignee_id], 'ticket_assigned', ['ref' => $t->ref_no, 'subject' => $t->subject], '/support/'.$t->id, $by);
    }

    public static function parentReplied(?Model $subject, string $channel): int
    {
        if (! ($subject instanceof Inquiry || $subject instanceof Application || $subject instanceof Ticket) || ! $subject->assignee_id) {
            return 0;
        }
        $name = match (true) {
            $subject instanceof Inquiry => $subject->parent_name,
            $subject instanceof Application => $subject->family?->name ?? $subject->ref_no,
            default => $subject->ref_no,
        };

        return self::send($subject->school_id, [$subject->assignee_id], 'parent_replied', ['name' => $name, 'channel' => $channel], self::path($subject));
    }

    public static function ticketSlaBreached(Ticket $t): int
    {
        return self::send($t->school_id, self::managerIds($t->school_id)->push($t->assignee_id), 'ticket_sla', ['ref' => $t->ref_no], '/support/'.$t->id);
    }

    public static function inquiryOverdue(Inquiry $i, string $level, iterable $userIds): int
    {
        return self::send($i->school_id, $userIds, 'inquiry_overdue_'.$level, ['name' => $i->parent_name, 'ref' => $i->ref_no], '/inquiries/'.$i->id);
    }

    public static function workflowNotice(Model $subject, string $text, string $workflow): int
    {
        $ids = self::managerIds($subject->school_id)->push($subject->assignee_id ?? null);

        return self::send($subject->school_id, $ids, 'workflow', ['workflow' => $workflow, 'text' => $text], self::path($subject));
    }

    private static function path(Model $subject): ?string
    {
        return match (true) {
            $subject instanceof Inquiry => '/inquiries/'.$subject->id,
            $subject instanceof Application => '/applications/'.$subject->id,
            $subject instanceof Ticket => '/support/'.$subject->id,
            default => null,
        };
    }
}
