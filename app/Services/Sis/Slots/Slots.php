<?php

namespace App\Services\Sis\Slots;

/**
 * Finds slot classes by folder. Lanes add a class file; nothing else to register.
 * Viewer is a User (staff) or a Guardian/Student account (portals). Subject is the Student, or null on home.
 */
class Slots
{
    public const STUDENT_TABS = 'StudentTabs';
    public const HOME_WIDGETS = 'HomeWidgets';
    public const PARENT_SECTIONS = 'ParentSections';

    /** @return Slot[] visible slots, sorted */
    public static function for(string $kind, object $viewer, ?object $subject = null): array
    {
        $out = [];
        foreach (glob(__DIR__."/{$kind}/*.php") ?: [] as $file) {
            $class = __NAMESPACE__."\\{$kind}\\".basename($file, '.php');
            if (! class_exists($class) || ! is_subclass_of($class, Slot::class)) {
                continue;
            }
            $slot = app($class);
            if ($slot->visible($viewer, $subject)) {
                $out[] = $slot;
            }
        }
        usort($out, fn (Slot $a, Slot $b) => $a->order() <=> $b->order());

        return $out;
    }

    /** Header entries for the page: [{key, label, component}] */
    public static function describe(array $slots): array
    {
        return array_map(fn (Slot $s) => [
            'key' => $s->key(),
            'label' => __($s->label()),
            'component' => class_basename($s),
        ], $slots);
    }

    public static function find(array $slots, ?string $key): ?Slot
    {
        foreach ($slots as $s) {
            if ($s->key() === $key) {
                return $s;
            }
        }

        return null;
    }
}
