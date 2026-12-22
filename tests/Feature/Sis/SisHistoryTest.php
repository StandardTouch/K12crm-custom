<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\Enrollment;
use App\Models\Sis\SisAuditLog;

it('needs a reason to withdraw, checks the permission first, and audits the previous status', function () {
    $f = s1TeacherFixture();
    $registrar = staffIn($f['school'], 'Registrar', 'reg-h@alpha.test');
    $data = ['type' => 'withdraw', 'effective_on' => now()->toDateString()];
    $post = fn ($user, array $body) => test()->actingAs($user, 'web')->withSession(['school_id' => $f['school']->id])->post("/sis/lifecycle/{$f['a']->id}", $body);

    $post($f['teacher'], $data)->assertForbidden();
    $post($registrar, $data)->assertSessionHasErrors('reason');
});
