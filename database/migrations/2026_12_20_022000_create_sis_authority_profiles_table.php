<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): which government authority a campus reports to, and the format version it uses. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_authority_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained()->cascadeOnDelete();
            $table->char('country', 2);
            $table->string('authority', 20); // noor, madares, khda, adek_esis, oman_portal, other
            $table->string('format_version', 40)->default('unverified');
            $table->date('effective_from');
            $table->json('settings')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_authority_profiles');
    }
};
