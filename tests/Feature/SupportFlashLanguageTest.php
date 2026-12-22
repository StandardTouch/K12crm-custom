<?php

use App\Services\Tickets;

it('shows support ticket flash messages in the reader language', function (string $locale) {
    $school = makeSchool('flash'.$locale);
    $school->update(['default_locale' => $locale]);
    [$family] = familyIn($school);
    $admin = staffIn($school, 'School administrator');
    $ticket = inSchool($school, fn () => Tickets::open(['subject' => 'Fees', 'body' => 'Question'], 'portal', $family->id));
    $act = fn () => $this->actingAs($admin)->withSession(['school_id' => $school->id, 'locale' => $locale]);

    $act()->post("/support/{$ticket->id}/reply", ['body' => 'Answer'])->assertSessionHas('success', trans('support.reply_sent', [], $locale));
    $act()->post("/support/{$ticket->id}/resolve")->assertSessionHas('success', trans('support.resolved', [], $locale));
})->with(['en', 'ar']);
