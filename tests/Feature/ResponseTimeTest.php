<?php

use App\Models\Inquiry;
use App\Models\School;
use App\Models\Task;
use App\Services\ResponseTime;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->admin = staffIn($this->alpha, 'School administrator');
    $this->officer = staffIn($this->alpha, 'Admissions officer');
    $this->manager = staffIn($this->alpha, 'Admissions manager');
    $this->session = ['school_id' => $this->alpha->id];
});

afterEach(fn () => Carbon::setTestNow());

/** Creates a lead and backdates it, so the rules see an old inquiry. */
function oldLead($school, Carbon $createdAt, array $overrides = []): Inquiry
{
    $lead = inquiryIn($school, $overrides);
    DB::table('inquiries')->where('id', $lead->id)->update(['created_at' => $createdAt, 'updated_at' => $createdAt]);

    return $lead->fresh();
}

it('counts working time without the weekend days', function () {
    // Thursday 10:00 to Sunday 10:00, with Friday and Saturday off: 14h Thursday + 10h Sunday = 24h.
    $minutes = ResponseTime::workingMinutes(Carbon::create(2026, 12, 17, 10), Carbon::create(2026, 12, 20, 10), ['fri', 'sat']);
    expect($minutes)->toBe(24 * 60);
});

it('adds working hours across the weekend', function () {
    // Thursday 22:00 plus 4 working hours: 2h on Thursday, then Friday and Saturday are skipped, so Sunday 02:00.
    $due = ResponseTime::addWorkingHours(Carbon::create(2026, 12, 17, 22), 4, ['fri', 'sat']);
    expect($due->format('Y-m-d H:i'))->toBe('2026-12-20 02:00');
});

it('flags a first reply after the working-hours window, and clears it once replied', function () {
    Tenant::set($this->alpha);
    $lead = oldLead($this->alpha, Carbon::create(2026, 12, 14, 9)); // Monday 09:00

    expect(ResponseTime::overdue($lead, Carbon::create(2026, 12, 14, 12, 59)))->toBeNull();
    expect(ResponseTime::overdue($lead, Carbon::create(2026, 12, 14, 13, 0))['level'])->toBe('first_reply');

    $lead->update(['first_response_at' => Carbon::create(2026, 12, 14, 14)]);
    expect(ResponseTime::overdue($lead->fresh(), Carbon::create(2026, 12, 20, 9)))->toBeNull();
    Tenant::clear();
});

it('never flags a closed lead', function () {
    Tenant::set($this->alpha);
    $lead = oldLead($this->alpha, Carbon::create(2026, 12, 14, 9));
    $lead->update(['status' => 'Enrolled']);
    expect(ResponseTime::overdue($lead->fresh(), Carbon::create(2026, 12, 30, 9)))->toBeNull();
    Tenant::clear();
});

it('creates one task per change of level, and escalates to the admissions manager', function () {
    Tenant::set($this->alpha);
    $lead = oldLead($this->alpha, Carbon::create(2026, 12, 14, 9), ['assignee_id' => $this->officer->id]);
    Tenant::clear();

    Carbon::setTestNow(Carbon::create(2026, 12, 14, 14));
    Artisan::call('inquiries:overdue');
    Artisan::call('inquiries:overdue'); // a second run adds nothing

    Tenant::set($this->alpha);
    expect(Task::where('subject_id', $lead->id)->count())->toBe(1);
    expect(Inquiry::find($lead->id)->overdue_level)->toBe('first_reply');
    Tenant::clear();

    // Far later with no reply: escalated, one task for the admissions manager.
    Carbon::setTestNow(Carbon::create(2026, 12, 20, 9));
    Artisan::call('inquiries:overdue');
    Tenant::set($this->alpha);
    expect(Inquiry::find($lead->id)->overdue_level)->toBe('escalated');
    $escalations = Task::where('subject_id', $lead->id)->where('title', 'like', 'Escalated%')->get();
    expect($escalations)->not->toBeEmpty();
    expect($escalations->pluck('assignee_id')->all())->each->toBe($this->manager->id);
    Tenant::clear();
});

it('leaves other schools alone when run for one school', function () {
    Tenant::set($this->bravo);
    $other = oldLead($this->bravo, Carbon::create(2026, 12, 14, 9));
    Tenant::clear();

    Carbon::setTestNow(Carbon::create(2026, 12, 14, 14));
    Artisan::call('inquiries:overdue', ['--school' => $this->alpha->id]);

    Tenant::set($this->bravo);
    expect(Inquiry::find($other->id)->overdue_level)->toBeNull();
    Tenant::clear();
});

it('shows the response time report to people who can view reports', function () {
    $this->actingAs($this->admin)->withSession($this->session)->get('/reports?report=response_time')->assertOk();
});

it('saves response rules for the school only, and not for officers', function () {
    $this->actingAs($this->officer)->withSession($this->session)->get('/settings/response')->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/response', ['first_reply_hours' => 2, 'follow_up_days' => 3, 'escalate_after_hours' => 12, 'weekend' => ['fri', 'sat']])
        ->assertRedirect();

    Tenant::set(School::find($this->alpha->id));
    expect(ResponseTime::rules()['first_reply_hours'])->toEqual(2)->and(ResponseTime::rules()['follow_up_days'])->toBe(3);
    Tenant::clear();

    Tenant::set(School::find($this->bravo->id));
    expect(ResponseTime::rules()['first_reply_hours'])->toBe(4);
    Tenant::clear();
});
