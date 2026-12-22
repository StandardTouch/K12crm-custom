<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('error', 255)->nullable()->after('status');
            $table->index(['school_id', 'channel', 'status'], 'messages_school_channel_status_idx');
        });

        $this->markUnsent();
    }

    /**
     * Messages in real schools that were marked sent but never left the server. A fake_ provider id
     * proves it. With no id, only a school with no real driver for the channel is marked, because
     * Microsoft returns no id on a real send.
     */
    public function markUnsent(): void
    {
        foreach (['email', 'whatsapp', 'sms'] as $channel) {
            $ids = DB::table('messages')
                ->join('schools', 'schools.id', '=', 'messages.school_id')
                ->where('schools.is_demo', false)
                ->where('messages.direction', 'out')
                ->where('messages.channel', $channel)
                ->whereIn('messages.status', ['Sent', 'Delivered', 'Read'])
                ->where(function ($q) use ($channel) {
                        $q->whereRaw("messages.provider_message_id like 'fake!_%' escape '!'")
                        ->orWhere(function ($q2) use ($channel) {
                            $q2->whereNull('messages.provider_message_id')
                                ->whereNotExists(function ($s) use ($channel) {
                                    $s->select(DB::raw(1))->from('integration_settings')
                                        ->whereColumn('integration_settings.school_id', 'messages.school_id')
                                        ->where('integration_settings.service', $channel)
                                        ->whereNotIn('integration_settings.driver', ['fake', 'null', 'real']);
                                });
                        });
                })
                ->pluck('messages.id');

            foreach ($ids->chunk(500) as $chunk) {
                DB::table('messages')->whereIn('id', $chunk->all())
                    ->update(['status' => 'Not configured', 'error' => 'not_configured']);
            }
        }
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('messages_school_channel_status_idx');
            $table->dropColumn('error');
        });
    }
};
