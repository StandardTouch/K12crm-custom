<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Models\SavedReply;
use App\Services\SavedReplies;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Saved replies: the list page, the "/" search in composers, and creating or removing replies. */
class SavedReplyController extends Controller
{
    public function index(Request $request)
    {
        $this->mustAny(['inbox.view', 'tickets.view']);
        $userId = $request->user()->id;

        return Inertia::render('SavedReplies/Index', [
            'replies' => SavedReplies::visibleTo($userId)->limit(300)->get()->map(fn (SavedReply $r) => self::row($r, $userId)),
            'canShare' => (bool) $request->user()->can('saved_replies.manage'),
        ]);
    }

    /** JSON for the composer picker: rendered text for the chosen language and family. */
    public function search(Request $request)
    {
        $this->mustAny(['inbox.view', 'tickets.view']);
        $data = $request->validate([
            'q' => 'nullable|string|max:40', 'lang' => 'nullable|in:en,ar', 'family_id' => 'nullable|integer',
        ]);
        $family = isset($data['family_id']) ? Family::find($data['family_id']) : null;
        $lang = $data['lang'] ?? 'en';

        $items = SavedReplies::visibleTo($request->user()->id, $data['q'] ?? '')->limit(SavedReplies::MAX_RESULTS)->get();

        return response()->json(['items' => $items->map(fn (SavedReply $r) => [
            'id' => $r->id, 'title' => $r->title, 'shortcut' => $r->shortcut, 'scope' => $r->scope,
            'body' => SavedReplies::render($r, $lang, $family),
        ])]);
    }

    public function store(Request $request)
    {
        $this->mustAny(['inbox.view', 'tickets.view']);
        $data = $request->validate([
            'scope' => 'required|in:shared,personal', 'title' => 'required|string|max:120',
            'shortcut' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9-]*$/i'],
            'category' => 'nullable|string|max:60', 'body_en' => 'required|string|max:4000', 'body_ar' => 'nullable|string|max:4000',
        ]);
        if ($data['scope'] === 'shared') {
            $this->must('saved_replies.manage');
        }
        SavedReplies::create($data, $request->user()->id);

        return $this->ok(__('ui.replies.saved_reply_added'));
    }

    public function destroy(Request $request, SavedReply $reply)
    {
        $this->mustAny(['inbox.view', 'tickets.view']);
        $mine = $reply->scope === 'personal' && $reply->owner_id === $request->user()->id;
        abort_unless($mine || ($reply->scope === 'shared' && $request->user()->can('saved_replies.manage')), 403);
        $reply->delete();

        return $this->ok(__('ui.replies.saved_reply_removed'));
    }

    public static function row(SavedReply $r, int $userId): array
    {
        return [
            'id' => $r->id, 'title' => $r->title, 'shortcut' => $r->shortcut, 'category' => $r->category,
            'scope' => $r->scope, 'body_en' => $r->body_en, 'body_ar' => $r->body_ar,
            'mine' => $r->owner_id === $userId,
        ];
    }
}
