<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\JournalEntry;
use App\Services\Sis\Journal;
use App\Services\Sis\SisPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Parent side of the engagement features: journal photos, for approved entries of a child this guardian may see. */
class ParentEngagementController extends Controller
{
    public function journalPhoto(Request $request, JournalEntry $entry)
    {
        $guardian = $request->user('parent');
        abort_unless($guardian, 403);
        abort_unless($entry->status === 'approved' && $entry->photo_path, 404);
        abort_unless(SisPolicy::canSeeStudent($guardian, $entry->student), 404);
        abort_unless(Journal::photoLinkValid($entry, $request->query('e'), $request->query('s')), 403);

        return Storage::disk('local')->response($entry->photo_path, null, ['Cache-Control' => 'private, max-age=300']);
    }
}
