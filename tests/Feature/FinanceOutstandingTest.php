<?php

use App\Models\Invoice;
use App\Services\CreditNotes;
use App\Services\Finance;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->f = ledgerFixture('outstanding', 0));
afterEach(fn () => Tenant::clear());

function seedInvoices(object $f, int $count, string $status = 'Unpaid'): void
{
    inSchool($f->school, function () use ($f, $count, $status) {
        for ($n = 0; $n < $count; $n++) {
            Invoice::create(['application_id' => $f->app->id, 'kind' => null, 'number' => 'INV-'.$status.'-'.random_int(1, 9999999), 'currency' => 'AED',
                'subtotal_minor' => 10000, 'vat_minor' => 0, 'total_minor' => 10000, 'status' => $status]);
        }
    });
}

function financePage(object $t, string $query = '')
{
    return $t->actingAs($t->f->admin)->withSession($t->f->session)->get('/finance'.$query);
}

it('sums open balances only', function () {
    seedInvoices($this->f, 2);
    seedInvoices($this->f, 1, 'Paid');
    seedInvoices($this->f, 1, 'Refunded');
    inSchool($this->f->school, function () {
        $invoice = Invoice::where('status', 'Unpaid')->first();
        Finance::recordPayment($invoice, 3000, 'cash', 'o-1');
        CreditNotes::issue($invoice, 'Goodwill', [['description' => 'x', 'amount_minor' => 1000]], null);
    });

    financePage($this)->assertInertia(fn ($p) => $p->where('totals.outstanding', 'AED 159.50'));
});

it('loads with a constant number of queries', function () {
    $count = function () {
        DB::enableQueryLog();
        DB::flushQueryLog();
        financePage($this)->assertOk();

        return count(DB::getQueryLog());
    };
    seedInvoices($this->f, 3);
    $count(); // warm up permission caches
    $three = $count();
    seedInvoices($this->f, 9);

    expect($count())->toBe($three);
});

it('pages invoices and filters by status', function () {
    seedInvoices($this->f, 55);
    seedInvoices($this->f, 5, 'Paid');

    financePage($this)->assertInertia(fn ($p) => $p->has('invoices.data', 50)->whereNot('invoices.next_page_url', null));
    financePage($this, '?status=Paid')->assertInertia(fn ($p) => $p->has('invoices.data', 5));
});
