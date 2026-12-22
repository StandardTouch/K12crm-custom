<?php

namespace App\Services\Sis;

use App\Models\School;
use App\Services\Sis\Demo\SisDemoPart;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Loads and removes SIS demo data. Parts are the classes in app/Services/Sis/Demo, run in order.
 */
class SisDemo
{
    /** Legacy CRM admissions export log (sis_sync_logs). It is not Phase 5 data, so demo removal leaves it alone. */
    private const LEGACY_TABLES = ['sis_sync_logs'];

    /** @return list<SisDemoPart> */
    public static function parts(): array
    {
        $parts = [];
        foreach (glob(app_path('Services/Sis/Demo/*.php')) ?: [] as $file) {
            $class = 'App\\Services\\Sis\\Demo\\'.basename($file, '.php');
            if (class_exists($class) && is_subclass_of($class, SisDemoPart::class)) {
                $parts[] = new $class;
            }
        }
        usort($parts, fn (SisDemoPart $a, SisDemoPart $b) => $a->order() <=> $b->order());

        return $parts;
    }

    /**
     * Adds the SIS demo data to a school. Needs SIS on for that school. Safe to run again.
     *
     * @return list<string> class names of the parts that ran
     */
    public static function load(School $school): array
    {
        Sis::assertEnabled($school);
        if (! $school->isDemo()) {
            throw new \DomainException('SIS demo data can only be loaded into a demo school.');
        }
        $ran = [];

        self::inTenant($school, function () use ($school, &$ran) {
            foreach (self::parts() as $part) {
                $part->load($school);
                $ran[] = $part::class;
            }
        });

        return $ran;
    }

    /**
     * Removes SIS demo rows of a school. Tables with an is_demo column lose their demo rows. Tables without
     * it (sis_audit_logs, campus_user) lose every row of the school, and only when the school itself is a
     * demo school. The legacy sis_sync_logs table is never touched. Works with SIS on or off.
     *
     * @return array<string, int> rows removed per table
     */
    public static function clear(School $school): array
    {
        $counts = [];
        $tables = collect(DB::select("SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'sis\\_%'"))
            ->pluck('name')
            ->reject(fn ($t) => in_array($t, self::LEGACY_TABLES, true))
            ->push('campus_user')
            ->values();

        foreach ($tables as $table) {
            if (! Schema::hasColumn($table, 'school_id')) {
                continue;
            }
            if (Schema::hasColumn($table, 'is_demo')) {
                $n = DB::table($table)->where('school_id', $school->id)->where('is_demo', true)->delete();
            } elseif ($school->is_demo) {
                $n = DB::table($table)->where('school_id', $school->id)->delete();
            } else {
                continue;
            }
            if ($n) {
                $counts[$table] = $n;
            }
        }

        return $counts;
    }

    private static function inTenant(School $school, callable $fn): void
    {
        $previous = Tenant::school();
        Tenant::set($school);
        try {
            $fn();
        } finally {
            $previous ? Tenant::set($previous) : Tenant::clear();
        }
    }
}
