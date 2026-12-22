<?php

use App\Models\ApplicationStatusHistory;
use App\Models\Invoice;
use App\Models\Message;
use App\Services\Finance;

beforeEach(function () {
    $this->school = makeSchool('advance');
    $this->app1 = applicationIn($this->school, 'Payment Pending');
    $this->invoice = inSchool($this->school, fn () => Invoice::create(['application_id' => $this->app1->id, 'number' => 'INV-A1', 'currency' => 'AED', 'subtotal_minor' => 1000, 'vat_minor' => 0, 'total_minor' => 1000, 'status' => 'Unpaid']));
});

it('moves to Registration Pending only when everything is paid, and only once', function () {
    inSchool($this->school, function () {
        Finance::recordPayment($this->invoice, 400, 'cash', 'R1');
        expect($this->app1->fresh()->stage)->toBe('Payment Pending');
        Finance::recordPayment($this->invoice, 600, 'cash', 'R2');
        Finance::recordPayment($this->invoice, 600, 'cash', 'R2');
        expect($this->app1->fresh()->stage)->toBe('Registration Pending')
            ->and(ApplicationStatusHistory::count())->toBe(1)
            ->and(ApplicationStatusHistory::first()->user_id)->toBeNull()
            ->and(Message::where('idempotency_key', 'like', 'stage:%')->count())->toBe(1);
    });
});

it('waits while another invoice is unpaid', function () {
    inSchool($this->school, function () {
        Invoice::create(['application_id' => $this->app1->id, 'kind' => null, 'number' => 'INV-A2', 'currency' => 'AED', 'subtotal_minor' => 5, 'vat_minor' => 0, 'total_minor' => 5, 'status' => 'Unpaid']);
        Finance::recordPayment($this->invoice, 1000, 'cash', 'R1');
        expect($this->app1->fresh()->stage)->toBe('Payment Pending');
    });
});
