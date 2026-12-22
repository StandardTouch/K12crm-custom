<?php

namespace App\Console\Commands;

use App\Models\Application;
use App\Models\Guardian;
use App\Models\School;
use App\Services\AdmissionStages;
use App\Services\Guardians;
use App\Services\Sis\Sis;
use App\Services\Sis\Students;
use App\Support\Tenant;
use Illuminate\Console\Command;
use Spatie\Permission\PermissionRegistrar;

/** Backfills portal guardians for families that came through admissions. Safe to run again. */
class PortalLinkGuardians extends Command
{
    protected $signature = 'portal:link-guardians {--school=} {--invite}';

    protected $description = 'Create parent portal guardians for admissions families and link handed-off students';

    public function handle(): int
    {
        $created = $linked = $invited = 0;
        $schools = $this->option('school') ? School::where('slug', $this->option('school'))->get() : School::all();

        foreach ($schools as $school) {
            Tenant::set($school);
            app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);
            $sis = Sis::enabled($school);

            Application::with(['family', 'inquiry', 'student'])->orderBy('id')->get()->each(function (Application $app) use ($sis, &$created, &$linked, &$invited) {
                $before = Guardian::where('family_id', $app->family_id)->count();
                $g = Guardians::ensureForApplication($app);
                if ($g && Guardian::where('family_id', $app->family_id)->count() > $before) {
                    $created++;
                }
                if ($sis && filled($app->student->student_no)) {
                    Students::linkGuardians($app->student);
                    $linked++;
                }
                if ($g && $this->option('invite') && $app->stage !== 'Enrolled'
                    && ! in_array($app->stage, AdmissionStages::endKeys(), true)
                    && Guardians::invite($g, 'backfill')) {
                    $invited++;
                }
            });
        }
        Tenant::clear();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->info("created {$created} / linked {$linked} / invited {$invited}");

        return self::SUCCESS;
    }
}
