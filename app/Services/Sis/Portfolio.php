<?php

namespace App\Services\Sis;

use App\Models\Sis\PortfolioItem;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Student portfolio (SIS-34): work samples with a reflection. The student adds items in the portal; a teacher approves them.
 * Only approved items are shown to parents.
 */
class Portfolio
{
    public static function submit(Student $student, array $data): PortfolioItem
    {
        Sis::assertEnabled();
        $item = PortfolioItem::create([
            'student_id' => $student->id, 'title' => $data['title'], 'reflection' => $data['reflection'] ?? null, 'status' => 'submitted',
        ]);
        SisAudit::record('portfolio.submit', $student, null, ['item_id' => $item->id], 'portal');

        return $item;
    }

    public static function approve(PortfolioItem $item, User $by): void
    {
        if ($item->status === 'approved') {
            return;
        }
        $item->forceFill(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()])->save();
        SisAudit::record('portfolio.approve', $item->student, null, ['item_id' => $item->id], 'ui', $by);
    }

    /** @return Collection<int, PortfolioItem> */
    public static function forStudent(Student $student, bool $approvedOnly = false): Collection
    {
        return PortfolioItem::where('student_id', $student->id)->when($approvedOnly, fn ($q) => $q->where('status', 'approved'))
            ->orderByDesc('id')->limit(100)->get();
    }
}
