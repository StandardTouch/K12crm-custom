<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A ticket made from an inbox message keeps a link to that message.
        Schema::table('tickets', function (Blueprint $t) {
            $t->foreignId('source_message_id')->nullable()->constrained('messages')->nullOnDelete();
        });

        Schema::create('saved_replies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('scope', 12)->default('shared'); // shared, personal
            $t->string('title', 120);
            $t->string('shortcut', 40)->nullable();
            $t->string('category', 60)->nullable();
            $t->text('body_en');
            $t->text('body_ar')->nullable();
            $t->timestamps();
            $t->index(['school_id', 'shortcut']);
        });

        Schema::create('alumni_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('title', 160);
            $t->dateTime('starts_at');
            $t->string('venue', 200)->nullable();
            $t->text('description')->nullable();
            $t->date('rsvp_by')->nullable();
            $t->unsignedSmallInteger('leaving_from')->nullable();
            $t->unsignedSmallInteger('leaving_to')->nullable();
            $t->foreignId('tag_id')->nullable()->constrained('tags')->nullOnDelete();
            $t->dateTime('invites_sent_at')->nullable();
            $t->timestamps();
        });

        Schema::create('alumni_event_invites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('alumni_event_id')->constrained()->cascadeOnDelete();
            $t->foreignId('alumnus_id')->constrained('alumni')->cascadeOnDelete();
            $t->string('token', 64)->unique();
            $t->dateTime('invited_at')->nullable();
            $t->dateTime('opened_at')->nullable();
            $t->dateTime('registered_at')->nullable();
            $t->dateTime('declined_at')->nullable();
            $t->dateTime('attended_at')->nullable();
            $t->unsignedTinyInteger('guests')->default(0);
            $t->timestamps();
            $t->unique(['alumni_event_id', 'alumnus_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alumni_event_invites');
        Schema::dropIfExists('alumni_events');
        Schema::dropIfExists('saved_replies');
        Schema::table('tickets', function (Blueprint $t) {
            $t->dropConstrainedForeignId('source_message_id');
        });
    }
};
