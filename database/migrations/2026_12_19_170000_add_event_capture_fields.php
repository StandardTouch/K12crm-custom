<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketing_campaigns', function (Blueprint $t) {
            $t->string('type', 12)->default('campaign')->after('name');
            $t->string('event_code', 40)->nullable()->after('type');
            $t->date('event_date')->nullable()->after('event_code');
            $t->string('pin_hash')->nullable()->after('event_date');
            $t->timestamp('closed_at')->nullable()->after('pin_hash');
            $t->unique(['school_id', 'event_code']);
        });

        Schema::table('inquiries', function (Blueprint $t) {
            // The device's own id for a lead captured offline. A resend with the same id creates nothing new.
            $t->string('client_ref', 64)->nullable()->after('source');
            $t->index(['school_id', 'client_ref']);
        });
    }

    public function down(): void
    {
        Schema::table('inquiries', function (Blueprint $t) {
            $t->dropIndex(['school_id', 'client_ref']);
            $t->dropColumn('client_ref');
        });
        Schema::table('marketing_campaigns', function (Blueprint $t) {
            $t->dropUnique(['school_id', 'event_code']);
            $t->dropColumn(['type', 'event_code', 'event_date', 'pin_hash', 'closed_at']);
        });
    }
};
