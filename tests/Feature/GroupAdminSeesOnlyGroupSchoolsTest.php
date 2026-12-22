<?php

use App\Models\EducationGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    Notification::fake();
    Queue::fake();
    $this->super = User::create(['name' => 'Operator', 'email' => 'ga@standardtouch.test', 'password' => 'x', 'is_super_admin' => true]);
    $this->groupA = EducationGroup::create(['name' => 'A', 'is_demo' => false]);
    $this->groupB = EducationGroup::create(['name' => 'B', 'is_demo' => false]);
    foreach (['a1' => $this->groupA, 'a2' => $this->groupA, 'b1' => $this->groupB] as $slug => $group) {
        $this->{$slug} = makeSchool("ga-$slug");
        $this->{$slug}->update(['education_group_id' => $group->id, 'is_demo' => false]);
    }
    $this->assign = fn (string $email, array $extra = []) => $this->actingAs($this->super)
        ->post("/platform/groups/{$this->groupA->id}/admins", ['name' => 'Boss', 'email' => $email] + $extra);
});

function gaHas(User $user, $school, string $role = 'Group administrator'): bool
{
    app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);
    $result = $user->fresh()->hasRole($role);
    app(PermissionRegistrar::class)->setPermissionsTeamId(null);

    return $result;
}

it('gives the role in every school of that group only', function () {
    ($this->assign)('boss@ga.test')->assertSessionHasNoErrors()->assertSessionMissing('inviteLink');
    $boss = User::where('email', 'boss@ga.test')->sole();

    expect($boss->schools()->pluck('schools.id')->sort()->values()->all())->toBe([$this->a1->id, $this->a2->id])
        ->and(gaHas($boss, $this->a1))->toBeTrue()
        ->and(gaHas($boss, $this->a2))->toBeTrue()
        ->and(gaHas($boss, $this->b1))->toBeFalse()
        ->and(DB::table('education_group_admins')->where('user_id', $boss->id)->count())->toBe(1);
});

it('shows only the group on /group and refuses other groups', function () {
    ($this->assign)('boss@ga.test');
    $this->app['auth']->forgetGuards();
    $this->actingAs(User::where('email', 'boss@ga.test')->sole());

    $this->get('/s/ga-a1/group')->assertOk()->assertInertia(fn ($p) => $p->where('rows', fn ($rows) => collect($rows)->pluck('school_id')->sort()->values()->all() === [$this->a1->id, $this->a2->id]));
    $this->post("/switch-school/{$this->b1->id}")->assertNotFound();
    $this->get('/s/ga-b1/group')->assertNotFound();
    $this->get('/s/ga-b1/')->assertNotFound();
});

it('picks up new and moved schools, and keeps other roles on removal', function () {
    $teacher = staffIn($this->a1, 'Teacher', 'boss@ga.test');
    ($this->assign)('boss@ga.test');

    $this->post('/platform/schools', [
        'name' => 'A Three', 'education_group_id' => $this->groupA->id, 'country_choice' => 'AE', 'city' => 'Dubai',
        'admin_name' => 'X', 'admin_email' => 'x@ga.test',
    ])->assertSessionHasNoErrors();
    $a3 = App\Models\School::where('name', 'A Three')->sole();
    expect(gaHas($teacher, $a3))->toBeTrue();

    $this->patch("/platform/schools/{$this->a2->id}", ['name' => 'Moved', 'city' => 'Dubai', 'education_group_id' => $this->groupB->id])->assertSessionHasNoErrors();
    expect($teacher->schools()->where('schools.id', $this->a2->id)->exists())->toBeFalse()
        ->and(gaHas($teacher, $this->a2))->toBeFalse();

    $this->post("/platform/groups/{$this->groupA->id}/admins/{$teacher->id}/remove")->assertSessionHasNoErrors();
    expect($teacher->schools()->pluck('schools.id')->all())->toBe([$this->a1->id])
        ->and(gaHas($teacher, $this->a1))->toBeFalse()
        ->and(gaHas($teacher, $this->a1, 'Teacher'))->toBeTrue();
});

it('needs confirmation for someone from another group, and refuses a super admin', function () {
    $other = staffIn($this->b1, 'Teacher', 'other@ga.test');

    ($this->assign)('other@ga.test')->assertSessionHasErrors('email')->assertSessionHas('existingAdmin');
    expect(gaHas($other, $this->a1))->toBeFalse();
    ($this->assign)('other@ga.test', ['confirm_existing' => 1])->assertSessionHasNoErrors();
    expect(gaHas($other, $this->a1))->toBeTrue();

    ($this->assign)('ga@standardtouch.test')->assertSessionHasErrors('email');
});
