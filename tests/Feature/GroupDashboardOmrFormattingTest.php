<?php

use App\Models\Payment;
use App\Services\Finance;
use App\Services\GroupDashboard;
use App\Models\School;

it('formats outstanding with three decimals for OMR', function () {
    $omr = payInvoiceFor('grp-omr', 'OMR', 12345);
    payInvoiceFor('grp-aed', 'AED', 10500);
    $groupId = School::withoutGlobalScopes()->where('slug', 'grp-omr')->value('education_group_id');

    $rows = GroupDashboard::forGroup($groupId, 2027);

    expect($rows->pluck('outstanding_display')->sort()->values()->all())->toBe(['AED 105.00', 'OMR 12.345']);
});

it('group page does not divide by 100', function () {
    expect(file_get_contents(resource_path('js/Pages/Group/Index.vue')))->not->toContain('/ 100');
});

it('school dashboard shows fees collected with currency and decimals', function () {
    [$school] = payInvoiceFor('grp-dash', 'OMR', 12345);
    $admin = staffIn($school, 'School administrator');

    $this->actingAs($admin)->withSession(['school_id' => $school->id])->get('/')
        ->assertInertia(fn ($page) => $page->where('kpis.collected_display', 'OMR 0.000'));

    inSchool($school, fn () => Finance::recordPayment(\App\Models\Invoice::where('school_id', $school->id)->firstOrFail(), 12345, 'bank_transfer', 'BT-OMR'));

    $this->actingAs($admin)->withSession(['school_id' => $school->id])->get('/')
        ->assertInertia(fn ($page) => $page->where('kpis.collected_display', 'OMR 12.345'));
});
