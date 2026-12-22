<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->boolean('email_unproven')->default(false));
        Schema::table('staff_invitations', fn (Blueprint $t) => $t->boolean('link_shown')->default(false));
        $this->flagExisting();
    }

    /**
     * Older rows do not say whether a link was shown, so every account made by a demo school invite that has
     * no live school yet is treated as unproven. The only cost is setting a password again.
     */
    public function flagExisting(): void
    {
        $ids = DB::table('staff_invitations as i')
            ->join('schools as s', 's.id', '=', 'i.school_id')
            ->join('users as u', 'u.id', '=', 'i.accepted_user_id')
            ->where('s.is_demo', true)->whereColumn('u.created_at', '>=', 'i.created_at')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('school_user as su')
                ->join('schools as live', 'live.id', '=', 'su.school_id')
                ->whereColumn('su.user_id', 'u.id')->where('live.is_demo', false))
            ->pluck('u.id');

        DB::table('users')->whereIn('id', $ids)->where('is_super_admin', false)->update(['email_unproven' => true]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('email_unproven'));
        Schema::table('staff_invitations', fn (Blueprint $t) => $t->dropColumn('link_shown'));
    }
};
