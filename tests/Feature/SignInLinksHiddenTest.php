<?php

use App\Models\Guardian;
use App\Models\Message;
use App\Services\Guardians;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

function linkGuardian(string $slug, bool $demo): Guardian
{
    $school = $demo ? makeSchool($slug) : makeLiveSchool($slug);
    [$family] = familyIn($school);
    Tenant::set($school);

    return Guardian::create(['family_id' => $family->id, 'name' => 'P', 'email' => $slug.'@example.test']);
}

it('keeps no parent invite or reset link in a live school inbox', function () {
    $g = linkGuardian('livelinks', false);

    Guardians::invite($g, 'start');
    $this->post('/parent/forgot', ['email' => $g->email])->assertSessionHas('status');

    $bodies = Message::withoutGlobalScopes()->where('to_address', $g->email)->pluck('body');
    expect($bodies)->toHaveCount(2);
    foreach ($bodies as $body) {
        expect($body)->not->toContain('/parent/s/')->toContain(__('messaging.link_hidden'));
    }
});

it('keeps the link in a demo school, where nothing is mailed', function () {
    $g = linkGuardian('demolinks', true);

    expect(Guardians::invite($g, 'start')->body)->toContain('/parent/s/demolinks/invite/');
});

it('removes links already stored for live schools only', function () {
    $live = linkGuardian('oldlive', false)->school_id;
    $demo = linkGuardian('olddemo', true)->school_id;
    $body = 'Open http://crm.test/parent/s/x/invite/5?t=1&signature=abc now';
    $ids = collect([$live, $demo])->map(fn ($id) => DB::table('messages')->insertGetId([
        'school_id' => $id, 'channel' => 'email', 'direction' => 'out', 'to_address' => 'a@example.test',
        'body' => $body, 'status' => 'Sent', 'created_at' => now(), 'updated_at' => now(),
    ]));

    (require database_path('migrations/2026_12_27_100100_hide_parent_sign_in_links_in_stored_messages.php'))->up();

    expect(DB::table('messages')->where('id', $ids[0])->value('body'))->toBe('Open [sign-in link hidden] now')
        ->and(DB::table('messages')->where('id', $ids[1])->value('body'))->toBe($body);
});
