<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Removes parent invite and password reset links already kept in live schools' message bodies. Data only. */
return new class extends Migration
{
    public function up(): void
    {
        $live = DB::table('schools')->where('is_demo', false)->pluck('id');

        DB::table('messages')->whereIn('school_id', $live)->where('body', 'like', '%/parent/s/%')
            ->orderBy('id')->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $body = preg_replace('#https?://[^\s"<>]+/parent/s/[^/\s]+/(?:invite|reset)/[^\s"<>]+#', '[sign-in link hidden]', $row->body);
                    if ($body !== $row->body) {
                        DB::table('messages')->where('id', $row->id)->update(['body' => $body]);
                    }
                }
            });
    }

    public function down(): void
    {
        // The links are gone on purpose.
    }
};
