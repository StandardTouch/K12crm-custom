<?php

namespace App\Services\Sis;

use App\Models\Sis\SavedView;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Saved filter sets (SIS-42). A view is personal, or shared with every staff member of the school. */
class SavedViews
{
    public const SCOPES = ['students', 'registrar'];

    /** Views the user can see for a scope: their own, and the shared ones. */
    public static function visibleTo(User $user, string $scope)
    {
        Sis::assertEnabled();

        return SavedView::where('scope', $scope)
            ->where(fn (Builder $q) => $q->where('user_id', $user->id)->orWhere('shared', true))
            ->orderBy('name')->get();
    }

    public static function save(User $user, string $scope, string $name, array $filters, bool $shared): SavedView
    {
        Sis::assertEnabled();
        if (! in_array($scope, self::SCOPES, true)) {
            throw new SisRuleException(__('sis_leadership.error_scope'));
        }

        return SavedView::create([
            'user_id' => $user->id, 'scope' => $scope, 'name' => mb_substr($name, 0, 100), 'shared' => $shared,
            'filters' => collect($filters)->only(['q', 'grade', 'campus', 'section', 'status', 'action', 'from', 'to'])->all(),
        ]);
    }

    /** Only the owner deletes a view. Shared views are removed by their owner too. */
    public static function delete(SavedView $view, User $user): void
    {
        if ($view->user_id !== $user->id) {
            throw new SisRuleException(__('sis_leadership.error_not_owner'));
        }
        $view->delete();
    }
}
