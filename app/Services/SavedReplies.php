<?php

namespace App\Services;

use App\Models\Family;
use App\Models\SavedReply;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Saved replies for the inbox and the ticket composer. Shared replies are for everyone in the school;
 * personal ones are only for the person who wrote them. Typing "/" in a composer searches by shortcut or title.
 * Merge fields ({{family.name}}, {{school.name}}) are filled from the family the conversation is with.
 */
class SavedReplies
{
    public const MAX_RESULTS = 12;

    /** Replies this user can see, filtered by a search term (shortcut prefix or title text). */
    public static function visibleTo(?int $userId, string $q = ''): Builder
    {
        $query = SavedReply::query()
            ->where(fn (Builder $w) => $w->where('scope', 'shared')->orWhere('owner_id', $userId))
            ->orderBy('shortcut')->orderBy('title');

        $q = trim($q, " \t/");
        if ($q !== '') {
            $query->where(fn (Builder $w) => $w->where('shortcut', 'like', $q.'%')->orWhere('title', 'like', '%'.$q.'%'));
        }

        return $query;
    }

    /** Merge field values for one conversation. */
    public static function values(?Family $family): array
    {
        return [
            'family.name' => $family?->name ?? '',
            'school.name' => Tenant::school()?->name ?? '',
        ];
    }

    /** The text in the chosen language, with merge fields filled. Arabic falls back to English when no Arabic text is saved. */
    public static function render(SavedReply $reply, string $language, ?Family $family): string
    {
        $body = $language === 'ar' && $reply->body_ar ? $reply->body_ar : $reply->body_en;

        return MessageTemplates::fill($body, self::values($family));
    }

    public static function create(array $data, int $userId): SavedReply
    {
        $scope = $data['scope'] === 'personal' ? 'personal' : 'shared';
        self::assertShortcutFree($data['shortcut'] ?? null, $scope, $userId);

        return SavedReply::create([
            'scope' => $scope,
            'owner_id' => $scope === 'personal' ? $userId : null,
            'title' => $data['title'],
            'shortcut' => $data['shortcut'] ? strtolower($data['shortcut']) : null,
            'category' => $data['category'] ?? null,
            'body_en' => $data['body_en'],
            'body_ar' => $data['body_ar'] ?? null,
        ]);
    }

    /** Two shared replies cannot share a shortcut. A person's own personal replies cannot either. */
    private static function assertShortcutFree(?string $shortcut, string $scope, int $userId): void
    {
        if (!$shortcut) {
            return;
        }
        $taken = SavedReply::where('shortcut', strtolower($shortcut))
            ->where('scope', $scope)
            ->when($scope === 'personal', fn (Builder $q) => $q->where('owner_id', $userId))
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages(['shortcut' => __('ui.replies.that_shortcut_is_already_used')]);
        }
    }
}
