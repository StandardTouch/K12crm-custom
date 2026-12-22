<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Ledger columns, refund records and invoice history. Uses DB::table only: migrations run with no tenant. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->string('kind', 12)->nullable()->default('fee')->after('application_id');
        });
        DB::table('invoices')->whereIn('id', DB::table('deposits')->whereNotNull('invoice_id')->select('invoice_id'))->update(['kind' => 'deposit']);

        // The oldest invoice of each kind keeps it; later duplicates become NULL (legacy).
        foreach (['fee', 'deposit'] as $kind) {
            $duplicates = DB::table('invoices')->where('kind', $kind)
                ->selectRaw('school_id, application_id, MIN(id) as keep_id')
                ->groupBy('school_id', 'application_id')->havingRaw('COUNT(*) > 1')->get();
            foreach ($duplicates as $d) {
                DB::table('invoices')->where('school_id', $d->school_id)->where('application_id', $d->application_id)
                    ->where('kind', $kind)->where('id', '<>', $d->keep_id)->update(['kind' => null]);
            }
        }
        Schema::table('invoices', function (Blueprint $t) {
            $t->unique(['school_id', 'application_id', 'kind'], 'invoices_app_kind_unique');
        });

        Schema::table('payments', function (Blueprint $t) {
            $t->bigInteger('refunded_minor')->default(0);
            $t->string('idempotency_key', 120)->nullable();
            $t->string('gateway_payment_id', 100)->nullable();
        });
        Schema::table('payments', function (Blueprint $t) {
            $t->dropUnique('payments_reference_unique');
            $t->index(['school_id', 'reference']);
        });
        DB::table('payments')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $p) {
                DB::table('payments')->where('id', $p->id)->update(['idempotency_key' => "pay:{$p->invoice_id}:{$p->amount_minor}:{$p->reference}"]);
            }
        });
        Schema::table('payments', function (Blueprint $t) {
            $t->unique(['school_id', 'idempotency_key'], 'payments_school_idem_unique');
        });

        // applied_minor now includes VAT.
        DB::table('deposits')->where('applied_minor', '>', 0)->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $d) {
                $inv = DB::table('invoices')->where('id', $d->invoice_id)->first(['total_minor', 'subtotal_minor']);
                if ($inv && $inv->subtotal_minor > 0) {
                    DB::table('deposits')->where('id', $d->id)->update(['applied_minor' => (int) round($d->applied_minor * $inv->total_minor / $inv->subtotal_minor)]);
                }
            }
        });

        Schema::create('refunds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $t->bigInteger('amount_minor');
            $t->string('reason', 255)->default('');
            $t->string('channel', 12); // gateway|manual
            $t->string('gateway_reference', 100)->nullable();
            $t->string('idempotency_key', 120);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('refunded_at')->nullable();
            $t->timestamps();
            $t->unique(['school_id', 'idempotency_key']);
            $t->index(['school_id', 'invoice_id']);
        });
        DB::table('payments')->where('status', 'Refunded')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $p) {
                DB::table('refunds')->insert([
                    'school_id' => $p->school_id, 'invoice_id' => $p->invoice_id, 'payment_id' => $p->id,
                    'amount_minor' => $p->amount_minor, 'reason' => 'Refunded before refund records were kept',
                    'channel' => 'manual', 'idempotency_key' => 'legacy:'.$p->id, 'refunded_at' => $p->updated_at,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
        DB::table('payments')->where('status', 'Refunded')->update(['refunded_minor' => DB::raw('amount_minor')]);

        Schema::create('invoice_status_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('subject_type', 30); // invoice|payment|installment|bank_transaction
            $t->unsignedBigInteger('subject_id');
            $t->string('field', 20)->default('status'); // status|due_on|plan
            $t->string('from_value', 40)->nullable();
            $t->string('to_value', 40)->nullable();
            $t->string('reason', 255)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['school_id', 'invoice_id', 'created_at']);
            $t->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_status_histories');
        Schema::dropIfExists('refunds');
        Schema::table('payments', function (Blueprint $t) {
            $t->dropUnique('payments_school_idem_unique');
            $t->dropIndex(['school_id', 'reference']);
        });
        Schema::table('payments', function (Blueprint $t) {
            $t->dropColumn(['refunded_minor', 'idempotency_key', 'gateway_payment_id']);
            $t->unique('reference'); // can fail if duplicate references exist by now
        });
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropUnique('invoices_app_kind_unique');
        });
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropColumn('kind');
        });
        // The deposits.applied_minor conversion is not undone.
    }
};
