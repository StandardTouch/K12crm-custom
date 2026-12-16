<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->string('colour', 12)->default('#8E3A9D');
            $t->boolean('is_factual')->default(false);
            $t->boolean('ai_can_apply')->default(false);
            $t->timestamps();
            $t->unique(['school_id', 'name']);
        });

        Schema::create('taggables', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $t->string('taggable_type');
            $t->unsignedBigInteger('taggable_id');
            $t->string('source', 20)->default('staff'); // staff, ai_approved, ai_auto
            $t->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['tag_id', 'taggable_type', 'taggable_id']);
        });

        Schema::create('tag_suggestions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $t->string('reason', 300)->nullable();
            $t->json('evidence')->nullable();
            $t->string('status', 12)->default('pending'); // pending, approved, rejected
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('lead_memories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20); // preference, objection, fact, question, commitment, next_action
            $t->string('text', 500);
            $t->json('evidence')->nullable();
            $t->string('status', 14)->default('unconfirmed'); // confirmed, unconfirmed, superseded
            $t->string('source', 10)->default('staff'); // staff, ai
            $t->unsignedBigInteger('superseded_by')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['inquiry_id', 'status']);
        });

        Schema::create('ai_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inquiry_id')->nullable()->constrained()->nullOnDelete();
            $t->string('mode', 12); // coach, assistant, autopilot
            $t->string('purpose', 40);
            $t->string('channel', 10)->nullable();
            $t->string('engine', 12)->nullable(); // direct, hermes, null
            $t->string('provider', 20)->nullable();
            $t->string('model', 80)->nullable();
            $t->json('fields_sent')->nullable();
            $t->json('input_refs')->nullable();
            $t->text('output')->nullable();
            $t->string('status', 16)->default('ok'); // ok, draft, sent, blocked, failed, cancelled
            $t->string('stop_reason', 120)->nullable();
            $t->unsignedSmallInteger('policy_version')->default(1);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['school_id', 'inquiry_id']);
        });

        Schema::create('autopilot_channels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $t->string('channel', 10); // whatsapp, email
            $t->string('contact', 120); // the guardian's number or address this activation covers
            $t->string('thread_ref', 120)->nullable();
            $t->string('sender_account', 120)->nullable();
            $t->string('state', 14)->default('Active'); // Off, Active, Paused, Needs review, Handed over, Complete
            $t->string('goal', 200)->nullable();
            $t->json('allowed_actions')->nullable();
            $t->unsignedTinyInteger('followup_limit')->default(3);
            $t->unsignedTinyInteger('followups_sent')->default(0);
            $t->timestamp('expires_at')->nullable();
            $t->foreignId('enabled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('pause_reason', 200)->nullable();
            $t->timestamps();
            $t->unique(['inquiry_id', 'channel']);
        });

        Schema::create('contact_preferences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('contact', 120);
            $t->string('channel', 10)->default('all'); // all, whatsapp, email
            $t->string('kind', 14)->default('opt_out'); // opt_out, never_eligible
            $t->string('note', 200)->nullable();
            $t->timestamps();
            $t->index(['school_id', 'contact']);
        });

        Schema::create('ai_scheduled_sends', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $t->foreignId('autopilot_channel_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('plan_step')->default(1);
            $t->text('body');
            $t->timestamp('send_at');
            $t->timestamp('valid_until');
            $t->string('status', 12)->default('Scheduled'); // Scheduled, Sent, Cancelled, Blocked
            $t->string('cancel_reason', 160)->nullable();
            $t->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'send_at']);
        });

        Schema::create('hermes_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete()->unique();
            $t->string('profile', 80);
            $t->string('status', 20)->default('Setting up'); // Setting up, Ready, Needs attention
            $t->string('endpoint')->nullable();
            $t->text('api_key')->nullable(); // stored encrypted by the model cast
            $t->timestamp('verified_at')->nullable();
            $t->string('last_error', 300)->nullable();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->timestamps();
        });

        Schema::create('lead_forecasts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $t->string('target', 40)->default('enrolled_within_days');
            $t->unsignedSmallInteger('horizon_days')->default(60);
            $t->string('tier', 12); // Hot, Warm, Cool, Cold, Unknown
            $t->decimal('probability', 5, 2)->nullable();
            $t->unsignedTinyInteger('completeness')->default(0);
            $t->json('positives')->nullable();
            $t->json('blockers')->nullable();
            $t->json('unknowns')->nullable();
            $t->string('missing_question', 300)->nullable();
            $t->string('model_version', 20)->default('rules-1');
            $t->string('outcome', 12)->nullable();
            $t->timestamp('computed_at');
            $t->timestamps();
            $t->index(['school_id', 'inquiry_id']);
        });

        Schema::create('playbooks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('stage', 30); // qualification, pre_tour, post_tour, fee_objection, offer_acceptance
            $t->string('title_en');
            $t->string('title_ar')->nullable();
            $t->text('body_en');
            $t->text('body_ar')->nullable();
            $t->string('status', 10)->default('draft'); // draft, approved
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::table('messages', function (Blueprint $t) {
            $t->string('thread_ref', 120)->nullable();
            $t->string('provider_message_id', 120)->nullable();
            $t->string('in_reply_to', 200)->nullable();
            $t->text('references')->nullable();
            $t->string('sent_by', 10)->default('staff');
            $t->unsignedBigInteger('ai_action_id')->nullable();
            $t->string('inbound_event_id', 120)->nullable();
            $t->unique(['school_id', 'provider_message_id']);
            $t->unique(['school_id', 'inbound_event_id']);
        });

        Schema::table('inquiries', function (Blueprint $t) {
            $t->timestamp('last_parent_contact_at')->nullable();
            $t->timestamp('next_task_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inquiries', fn (Blueprint $t) => $t->dropColumn(['last_parent_contact_at', 'next_task_at']));
        Schema::table('messages', function (Blueprint $t) {
            $t->dropUnique(['school_id', 'provider_message_id']);
            $t->dropUnique(['school_id', 'inbound_event_id']);
            $t->dropColumn(['thread_ref', 'provider_message_id', 'in_reply_to', 'references', 'sent_by', 'ai_action_id', 'inbound_event_id']);
        });
        foreach (['playbooks', 'lead_forecasts', 'hermes_profiles', 'ai_scheduled_sends', 'contact_preferences', 'autopilot_channels', 'ai_actions', 'lead_memories', 'tag_suggestions', 'taggables', 'tags'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
