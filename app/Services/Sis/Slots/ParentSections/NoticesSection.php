<?php

namespace App\Services\Sis\Slots\ParentSections;

use App\Models\Guardian;
use App\Models\Sis\NoticeDelivery;
use App\Models\Student;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\SisPolicy;

/** Parent child page section: the latest school notices for this child, with an unread mark. */
class NoticesSection implements Slot
{
    public function key(): string
    {
        return 'notices';
    }

    public function order(): int
    {
        return 30;
    }

    public function label(): string
    {
        return 'sis_notices.section_title';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof Guardian && $subject instanceof Student && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $rows = NoticeDelivery::with('notice:id,title,body_en,body_ar,sent_at')
            ->where('guardian_id', $viewer->id)->where('student_id', $subject->id)->where('channel', 'portal')
            ->whereNotNull('notice_id')->orderByDesc('id')->limit(5)->get();

        return [
            'unread' => $rows->whereNull('read_at')->count(),
            'notices' => $rows->map(fn (NoticeDelivery $d) => [
                'id' => $d->id,
                'title' => $d->notice?->title,
                'body' => $d->notice?->body_en,
                'bodyAr' => $d->notice?->body_ar,
                'postedAt' => $d->notice?->sent_at?->format('d M Y'),
                'isRead' => $d->read_at !== null,
                'readPath' => '/notices/'.$d->id.'/read',
            ])->values(),
        ];
    }
}
