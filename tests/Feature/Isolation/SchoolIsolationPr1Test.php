<?php

use App\Models\Campus;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Section;
use App\Models\StatusChange;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inquiries;
use App\Services\LeadImport;
use App\Services\StatusChanges;
use App\Services\Tickets;
use App\Support\Tenant;

// PR 1: cross-school IDs, status history, ticket assign, invoice line scope, lead import columns.

it('lists only this school\'s staff as section teachers, and refuses another school\'s teacher', function () {
    $a = makeSchool('iso-sec-a');
    $b = makeSchool('iso-sec-b');
    $admin = staffIn($a, 'School administrator', 'admin@iso-sec-a.test');
    $foreignTeacher = staffIn($b, 'Homeroom teacher', 'teacher@iso-sec-b.test');
    Tenant::set($a);
    $campus = Campus::query()->value('id');
    $grade = Grade::query()->value('id');
    Tenant::clear();

    $this->actingAs($admin)->withSession(['school_id' => $a->id])
        ->get('/seats/sections')->assertInertia(fn ($page) => $page
            ->where('teachers', fn ($t) => collect($t)->pluck('id')->doesntContain($foreignTeacher->id)));

    $this->actingAs($admin)->withSession(['school_id' => $a->id])
        ->post('/seats/sections', ['campus_id' => $campus, 'grade_id' => $grade, 'academic_year' => 2027, 'name' => 'Z', 'max_seats' => 10, 'teacher_id' => $foreignTeacher->id])
        ->assertSessionHasErrors('teacher_id');
});

it('refuses another school\'s campus on a section', function () {
    $a = makeSchool('iso-sec-c');
    $b = makeSchool('iso-sec-d');
    $admin = staffIn($a, 'School administrator', 'admin@iso-sec-c.test');
    Tenant::set($b);
    $foreignCampus = Campus::query()->value('id');
    $grade = Grade::query()->where('school_id', $b->id)->value('id');
    Tenant::clear();

    $this->actingAs($admin)->withSession(['school_id' => $a->id])
        ->post('/seats/sections', ['campus_id' => $foreignCampus, 'grade_id' => $grade, 'academic_year' => 2027, 'name' => 'Q', 'max_seats' => 10])
        ->assertSessionHasErrors('campus_id');
    expect(Section::withoutGlobalScopes()->where('school_id', $a->id)->count())->toBe(0);
});

it('keeps an inquiry\'s campus and grade inside its own school', function () {
    $a = makeSchool('iso-inq-a');
    $b = makeSchool('iso-inq-b');
    Tenant::set($b);
    $foreignGrade = Grade::query()->value('id');
    Tenant::clear();

    Tenant::set($a);
    $result = Inquiries::create(['parent_name' => 'Ali', 'child_name' => 'Sara', 'phone' => '0500000091', 'grade_id' => $foreignGrade, 'language' => 'fr', 'utm_campaign' => str_repeat('x', 300)], 'web');
    expect($result['inquiry']->grade_id)->toBeNull()
        ->and($result['inquiry']->language)->toBe('en')
        ->and(strlen((string) $result['inquiry']->utm_campaign))->toBeLessThanOrEqual(120);
    Tenant::clear();
});

it('ignores campus and grade columns in a lead import and names the grade it finds', function () {
    $a = makeSchool('iso-lead');
    Tenant::set($a);
    $grade = Grade::query()->value('name');
    $csv = "parent_name,child_name,phone,email,grade,campus_id,grade_id\nAli,Sara,0500000092,,{$grade},999,999\n";
    $path = tempnam(sys_get_temp_dir(), 'lead').'.csv';
    file_put_contents($path, $csv);
    $id = LeadImport::store($path, $a->id);
    $preview = LeadImport::preview($id, $a->id);

    expect($preview['counts']['New'])->toBe(1)
        ->and($preview['rows'][0]['data'])->not->toHaveKey('campus_id')
        ->and($preview['rows'][0]['data']['grade_id'] ?? null)->not->toBe(999);
    Tenant::clear();
});

it('rejects an unknown grade name in a lead import', function () {
    $a = makeSchool('iso-lead-bad');
    Tenant::set($a);
    $path = tempnam(sys_get_temp_dir(), 'lead').'.csv';
    file_put_contents($path, "parent_name,child_name,phone,grade\nAli,Sara,0500000093,Nonexistent grade\n");
    $preview = LeadImport::preview(LeadImport::store($path, $a->id), $a->id);

    expect($preview['counts']['Rejected'])->toBe(1);
    Tenant::clear();
});

it('records ticket status changes with who and when', function () {
    $a = makeSchool('iso-status');
    $support = staffIn($a, 'Support agent', 'support@iso-status.test');
    Tenant::set($a);
    $ticket = Tickets::open(['subject' => 'Bus', 'body' => 'Late bus'], 'portal', null);
    Tickets::staffReply($ticket, 'On it', $support->id);
    Tickets::resolve($ticket, $support->id);

    $history = StatusChanges::forDisplay($ticket);
    expect(collect($history)->pluck('to')->all())->toContain('Open', 'Waiting on parent', 'Resolved')
        ->and(collect($history)->firstWhere('to', 'Resolved')['actor'])->toBe($support->name);
    Tenant::clear();
});

it('lets only this school\'s ticket staff be assigned, and refuses another school\'s user', function () {
    $a = makeSchool('iso-assign-a');
    $b = makeSchool('iso-assign-b');
    $support = staffIn($a, 'Support agent', 'support@iso-assign-a.test');
    $foreign = staffIn($b, 'Support agent', 'support@iso-assign-b.test');
    Tenant::set($a);
    $ticket = Tickets::open(['subject' => 'Fee', 'body' => 'Question'], 'portal', null);
    Tenant::clear();

    $this->actingAs($support)->withSession(['school_id' => $a->id])
        ->post("/support/{$ticket->id}/assign", ['assignee_id' => $foreign->id])
        ->assertSessionHasErrors('assignee_id');

    $this->actingAs($support)->withSession(['school_id' => $a->id])
        ->post("/support/{$ticket->id}/assign", ['assignee_id' => $support->id])
        ->assertSessionHasNoErrors();
    Tenant::set($a);
    expect(Ticket::find($ticket->id)->assignee_id)->toBe($support->id);
    Tenant::clear();
});

it('stamps invoice lines with the invoice school', function () {
    $a = makeSchool('iso-line');
    Tenant::set($a);
    $invoice = Invoice::query()->first() ?? null;
    if (! $invoice) {
        $this->markTestSkipped('No invoice fixture in this school.');
    }
    $line = InvoiceLine::create(['invoice_id' => $invoice->id, 'description' => 'Test', 'amount_minor' => 100, 'quantity' => 1, 'total_minor' => 100]);
    expect($line->school_id)->toBe($a->id);
    Tenant::clear();
});
