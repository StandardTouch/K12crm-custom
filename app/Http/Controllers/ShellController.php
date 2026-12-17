<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\Family;
use App\Models\Student;
use Inertia\Inertia;

/** Pages in the shell state: menu and screen exist, data is seeded, the feature is Phase 2/3. */
class ShellController extends Controller
{
    public function reenrolment()
    {
        return $this->shell('Re-enrolment', 'Renewal cycle 2027-28 is open for seeded families. Parent confirmation flow comes in week 3.', [
            ['student' => 'Sara Al Harbi', 'grade' => 'Grade 2', 'status' => 'Renewal sent'],
            ['student' => 'Omar Khan', 'grade' => 'Grade 5', 'status' => 'Confirmed'],
            ['student' => 'Lina Haddad', 'grade' => 'Grade 8', 'status' => 'Not started'],
        ]);
    }

    public function support()
    {
        return $this->shell('Support tickets', 'Ticket list is seeded. SLA and satisfaction surveys come in Phase 2.', [
            ['ticket' => 'TKT-26-000045', 'subject' => 'Uniform size question', 'status' => 'Open', 'sla' => 'Due in 6h'],
            ['ticket' => 'TKT-26-000046', 'subject' => 'Document upload failing', 'status' => 'Waiting on parent', 'sla' => 'Met'],
        ]);
    }

    public function alumni()
    {
        return $this->shell('Alumni and advancement', 'Phase 3. Alumni list is seeded for layout only.', [
            ['name' => 'Yousef Malik', 'year' => '2019', 'status' => 'Contact on file'],
        ]);
    }

    public function voiceAi()
    {
        return $this->shell('AI voice assistant', 'Phase 3. These are sample transcripts only, not live calls.', [
            ['call' => 'Sample: asks about Grade 3 seats', 'outcome' => 'Tour Booked'],
            ['call' => 'Sample: asks for a callback', 'outcome' => 'Callback Requested'],
        ]);
    }

    private function shell(string $title, string $note, array $rows)
    {
        // The module exists in the product but is not switched on for this school yet. No sample data is shown.
        return Inertia::render('Errors/Locked', [
            'kind' => 'not-enabled',
            'title' => $title,
            'message' => $note,
            'roles' => [],
            'backHref' => '/',
        ]);
    }
}
