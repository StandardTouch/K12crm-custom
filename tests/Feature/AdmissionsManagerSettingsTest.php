<?php

use App\Support\Access;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->school = makeSchool('alpha');
    $this->manager = staffIn($this->school, 'Admissions manager');
    $this->as = fn ($user) => $this->actingAs($user)->withSession(['school_id' => $this->school->id]);
    $this->response = ['first_reply_hours' => 4, 'follow_up_days' => 2, 'escalate_after_hours' => 24, 'weekend' => ['fri']];
});

it('lets an admissions manager save distribution, away status and response rules', function () {
    $officer = staffIn($this->school, 'Admissions officer');
    ($this->as)($this->manager)->post('/settings/distribution', ['rules' => [], 'away' => [$officer->id]])->assertSessionHasNoErrors()->assertRedirect();
    expect((bool) DB::table('school_user')->where('user_id', $officer->id)->value('away_from_assignment'))->toBeTrue();

    ($this->as)($this->manager)->post('/settings/response', $this->response)->assertSessionHasNoErrors();
    expect($this->school->fresh()->setting('response.follow_up_days'))->toBe(2);
});

it('shows canEdit on the three screens', function () {
    foreach (['/settings/distribution', '/settings/response', '/settings/stages'] as $url) {
        ($this->as)($this->manager)->get($url)->assertInertia(fn ($page) => $page->where('canEdit', true));
    }
});

it('refuses an admissions officer on all three saves', function () {
    $officer = staffIn($this->school, 'Admissions officer');
    foreach (['/settings/distribution', '/settings/response', '/settings/stages'] as $url) {
        ($this->as)($officer)->post($url, [])->assertForbidden();
    }
});

it('still refuses a manager on deposits and templates', function () {
    ($this->as)($this->manager)->post('/settings/deposits', ['amount' => 1, 'refundable' => true])->assertForbidden();
    ($this->as)($this->manager)->post('/settings/templates/offer', [])->assertForbidden();
});

it('grants the permission to admissions managers and school administrators only', function () {
    $holders = collect(Access::ROLES)->filter(fn ($p) => in_array('settings.admissions.manage', Access::expand($p), true))->keys()->sort()->values()->all();
    expect($holders)->toBe(['Admissions manager', 'School administrator']);
});

it('gives existing roles the permission in the data migration', function () {
    app(PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    $role = Role::where('school_id', $this->school->id)->where('name', 'Admissions manager')->first();
    $role->revokePermissionTo('settings.admissions.manage');

    (require database_path('migrations/2026_12_25_100000_grant_settings_admissions_manage.php'))->up();

    app(PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    expect($role->fresh()->hasPermissionTo('settings.admissions.manage'))->toBeTrue();
});
