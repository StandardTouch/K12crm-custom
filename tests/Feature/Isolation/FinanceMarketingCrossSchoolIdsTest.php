<?php

use App\Models\Application;
use App\Models\Audience;
use App\Models\BankTransaction;
use App\Models\DepositRule;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\MarketingCampaign;
use App\Models\ReportSchedule;
use App\Models\SavedReport;

beforeEach(function () {
    $this->a = makeSchool('fin-mkt-a');
    $this->b = makeSchool('fin-mkt-b');
    $this->admin = staffIn($this->a, 'School administrator', 'admin@fin-mkt-a.test');
    $this->officer = staffIn($this->a, 'Admissions officer', 'officer@fin-mkt-a.test');
    $this->session = ['school_id' => $this->a->id];

    $this->bGrade = inSchool($this->b, fn () => Grade::query()->value('id'));
    $this->campaign = inSchool($this->a, fn () => MarketingCampaign::create(['name' => 'Term news', 'channel' => 'sms', 'spend_minor' => 0]));
    $this->bAudience = inSchool($this->b, fn () => Audience::create(['name' => 'Bravo list', 'entity' => 'inquiries', 'filters' => []]));
    $this->bSaved = inSchool($this->b, fn () => SavedReport::create(['name' => 'Bravo leads', 'dataset' => 'inquiries', 'definition' => ['dataset' => 'inquiries', 'columns' => ['ref_no']]]));
    $this->bInquiry = inquiryIn($this->b, ['child_name' => 'Bravo Child']);

    [$bFamily, , $bStudent] = familyIn($this->b, 'Bravo');
    $bApp = inSchool($this->b, fn () => Application::create([
        'ref_no' => 'APP-FIN-B', 'student_id' => $bStudent->id, 'family_id' => $bFamily->id,
        'campus_id' => inSchool($this->b, fn () => \App\Models\Campus::query()->value('id')), 'grade_id' => $this->bGrade,
        'academic_year' => '2027', 'stage' => 'Application Started',
    ]));
    $this->bInvoice = inSchool($this->b, fn () => Invoice::create([
        'application_id' => $bApp->id, 'number' => 'INV-FIN-B', 'currency' => 'AED', 'subtotal_minor' => 10000, 'vat_minor' => 500, 'total_minor' => 10500, 'status' => 'Unpaid',
    ]));
    $this->aTxn = inSchool($this->a, fn () => BankTransaction::create([
        'txn_date' => '2027-01-10', 'amount_minor' => 10500, 'fingerprint' => 'fin-mkt-txn-1',
    ]));
});

it('refuses another school\'s grade on a deposit rule', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/finance/deposits', ['grade_id' => $this->bGrade, 'amount' => '500', 'refundable' => '1'])
        ->assertSessionHasErrors('grade_id');

    expect(DepositRule::withoutGlobalScopes()->where('school_id', $this->a->id)->count())->toBe(0);
});

it('refuses another school\'s audience on a campaign broadcast', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/marketing/'.$this->campaign->id.'/broadcast', ['audience_id' => $this->bAudience->id, 'body' => 'Hello families'])
        ->assertSessionHasErrors('audience_id');
});

it('refuses another school\'s saved report on a report schedule', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/reports/schedules', ['saved_report_id' => $this->bSaved->id, 'frequency' => 'daily', 'recipients' => []])
        ->assertSessionHasErrors('saved_report_id');

    expect(ReportSchedule::withoutGlobalScopes()->where('school_id', $this->a->id)->count())->toBe(0);
});

it('refuses another school\'s inquiry on the AI draft reply with a 422', function () {
    // AI is off by default, and the switch is checked before the ids.
    $this->a->update(['settings' => array_replace_recursive((array) $this->a->settings, ['ai' => ['enabled' => true]])]);

    $this->actingAs($this->officer)->withSession($this->session)
        ->postJson('/ai/draft-reply', ['inquiry_id' => $this->bInquiry->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors('inquiry_id');
});

it('refuses another school\'s invoice on a bank reconciliation match', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/finance/reconciliation/'.$this->aTxn->id.'/match', ['invoice_id' => $this->bInvoice->id])
        ->assertSessionHasErrors('invoice_id');

    expect(inSchool($this->a, fn () => BankTransaction::find($this->aTxn->id))->status)->toBe('Unmatched');
});
