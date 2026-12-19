<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            // The sender id from a chat channel (Messenger page-scoped id). One lead per sender.
            $table->string('external_contact_id', 120)->nullable()->after('source');
            $table->index(['school_id', 'external_contact_id']);
        });
    }

    public function down(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->dropIndex(['school_id', 'external_contact_id']);
            $table->dropColumn('external_contact_id');
        });
    }
};
