<?php

use App\Services\Sis\Slots\Slots;

it('finds no slots in an empty folder and describes slots', function () {
    $user = new \App\Models\User();
    expect(Slots::for('NoSuchKind', $user))->toBe([]);
    expect(Slots::describe([]))->toBe([]);
});
