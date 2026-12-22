<?php

namespace App\Services\Sis;

use App\Models\Family;
use App\Models\Guardian;
use App\Models\Sis\ContactReview;
use App\Models\Sis\StudentGuardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Families and guardians per child (SIS-03). Rights live on sis_student_guardian, one row per child and guardian.
 * Students are never merged: the shared-contact review only adds guardian links, and "different people" is remembered.
 */
class Families
{
    public const RIGHTS = ['can_view', 'can_pickup', 'is_emergency', 'receives_reports', 'restricted'];

    /** Sets a guardian's rights for one child. A restriction needs a reason. */
    public static function setRights(Student $student, Guardian $guardian, array $data, User $by): StudentGuardian
    {
        Sis::assertEnabled();
        $restricted = (bool) ($data['restricted'] ?? false);
        if ($restricted && trim((string) ($data['restricted_reason'] ?? '')) === '') {
            throw new SisRuleException(__('sis_families.error_restricted_reason'));
        }

        return DB::transaction(function () use ($student, $guardian, $data, $by, $restricted) {
            $link = StudentGuardian::firstOrNew(['student_id' => $student->id, 'guardian_id' => $guardian->id]);
            $before = $link->exists ? $link->only(array_merge(self::RIGHTS, ['priority', 'restricted_reason', 'relationship'])) : null;

            $link->forceFill([
                'school_id' => $student->school_id,
                'relationship' => (string) ($data['relationship'] ?? $link->relationship ?? 'Parent'),
                'can_view' => (bool) ($data['can_view'] ?? false),
                'can_pickup' => (bool) ($data['can_pickup'] ?? false),
                'is_emergency' => (bool) ($data['is_emergency'] ?? false),
                'receives_reports' => (bool) ($data['receives_reports'] ?? false),
                'restricted' => $restricted,
                'restricted_reason' => $restricted ? trim((string) $data['restricted_reason']) : null,
                'priority' => max(1, min(9, (int) ($data['priority'] ?? 1))),
            ])->save();

            SisAudit::record('guardian.rights', $student, $before, $link->only(array_merge(self::RIGHTS, ['priority', 'restricted_reason', 'relationship'])), 'ui', $by);

            return $link;
        });
    }

    /**
     * Adds a guardian to one child. Either an existing guardian of this school (link) or a new one in the child's family.
     *
     * @param  array<string, mixed>  $data
     */
    public static function addGuardian(Student $student, array $data, User $by): StudentGuardian
    {
        Sis::assertEnabled();

        return DB::transaction(function () use ($student, $data, $by) {
            if (! empty($data['guardian_id'])) {
                $guardian = Guardian::findOrFail($data['guardian_id']);
            } else {
                $guardian = Guardian::create([
                    'family_id' => $student->family_id, 'name' => $data['name'],
                    'relationship' => $data['relationship'] ?? 'Parent', 'phone' => $data['phone'] ?? null,
                    'email' => $data['email'] ?? null, 'is_primary' => false, 'can_view' => true,
                ]);
            }

            return self::setRights($student, $guardian, $data + ['can_view' => true, 'receives_reports' => true], $by);
        });
    }

    /** The other children of the same family, for the siblings list. */
    public static function siblings(Student $student): Collection
    {
        return Student::where('family_id', $student->family_id)->where('id', '!=', $student->id)->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'student_no']);
    }

    /** Sets the family's preferred channel. Only channels with a contact detail are allowed (same rule as the parent portal). */
    public static function setChannel(Family $family, string $channel, User $by): void
    {
        Sis::assertEnabled();
        $needsPhone = in_array($channel, ['whatsapp', 'sms'], true);
        if ($needsPhone && ! $family->primary_phone) {
            throw new SisRuleException(__('sis_families.error_channel_phone'));
        }
        if (! $needsPhone && ! $family->primary_email) {
            throw new SisRuleException(__('sis_families.error_channel_email'));
        }
        $before = ['preferred_channel' => $family->preferred_channel];
        $family->update(['preferred_channel' => $channel]);
        SisAudit::record('family.channel', $family, $before, ['preferred_channel' => $channel], 'ui', $by);
    }

    /**
     * Pairs of guardians in this school who share a phone or an email but sit in different families and are not yet
     * reviewed. Each pair names the shared value (masked for phones and emails).
     *
     * @return Collection<int, array{a: array, b: array, match: string}>
     */
    public static function duplicateCandidates(int $limit = 100): Collection
    {
        // A guardian's own contact, else the family's primary contact.
        $guardians = Guardian::with('family:id,name,primary_phone,primary_email')->get();
        $groups = [];
        foreach ($guardians as $g) {
            $phone = self::normalisePhone($g->phone ?: $g->family?->primary_phone);
            $email = strtolower(trim((string) ($g->email ?: $g->family?->primary_email))) ?: null;
            if ($phone) {
                $groups['phone:'.$phone][] = $g;
            }
            if ($email) {
                $groups['email:'.$email][] = $g;
            }
        }

        $reviewed = ContactReview::get()->map(fn ($r) => self::pairKey($r->guardian_a_id, $r->guardian_b_id))->flip();
        $seen = [];
        $out = collect();
        foreach ($groups as $key => $list) {
            if (count($list) < 2) {
                continue;
            }
            foreach ($list as $i => $a) {
                foreach (array_slice($list, $i + 1) as $b) {
                    if ($a->family_id === $b->family_id) {
                        continue;
                    }
                    $pair = self::pairKey($a->id, $b->id);
                    if (isset($seen[$pair]) || isset($reviewed[$pair])) {
                        continue;
                    }
                    $seen[$pair] = true;
                    $out->push(['a' => self::guardianCard($a), 'b' => self::guardianCard($b), 'match' => str_starts_with($key, 'phone:') ? 'phone' : 'email']);
                    if ($out->count() >= $limit) {
                        return $out;
                    }
                }
            }
        }

        return $out;
    }

    /**
     * "Same person": guardian $guardian gets a link to one child of the other family ($other's family).
     * Adds a sis_student_guardian row only. No student or family is merged.
     */
    public static function markSamePerson(Guardian $guardian, Guardian $other, Student $child, User $by): void
    {
        Sis::assertEnabled();
        if ($child->family_id !== $other->family_id || $guardian->family_id === $other->family_id) {
            throw new SisRuleException(__('sis_families.error_pair'));
        }

        DB::transaction(function () use ($guardian, $other, $child, $by) {
            $link = StudentGuardian::firstOrCreate(
                ['student_id' => $child->id, 'guardian_id' => $guardian->id],
                ['school_id' => $child->school_id, 'relationship' => $guardian->relationship ?: 'Parent', 'can_view' => true,
                    'can_pickup' => false, 'is_emergency' => false, 'receives_reports' => true, 'restricted' => false, 'priority' => 2]
            );
            if ($link->wasRecentlyCreated) {
                SisAudit::record('guardian.link_duplicate', $child, null, ['guardian_id' => $guardian->id, 'same_as' => $other->id], 'ui', $by);
            }
            self::remember($guardian, $other, 'same', $by);
        });
    }

    /** "Different people": remembered, so the pair is not listed again. */
    public static function markDifferent(Guardian $a, Guardian $b, User $by): void
    {
        Sis::assertEnabled();
        self::remember($a, $b, 'different', $by);
    }

    private static function remember(Guardian $a, Guardian $b, string $decision, User $by): void
    {
        [$first, $second] = $a->id < $b->id ? [$a, $b] : [$b, $a];
        ContactReview::updateOrCreate(
            ['guardian_a_id' => $first->id, 'guardian_b_id' => $second->id],
            ['school_id' => $first->school_id, 'decision' => $decision, 'decided_by' => $by->id]
        );
    }

    public static function normalisePhone(?string $phone): ?string
    {
        $e164 = \App\Support\Phone::normalise($phone, \App\Support\Tenant::school()?->country);
        if ($e164) {
            return ltrim($e164, '+');
        }
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        $digits = preg_replace('/^00/', '', $digits) ?? '';

        return strlen($digits) >= 7 ? $digits : null;
    }

    private static function pairKey(int $a, int $b): string
    {
        return min($a, $b).':'.max($a, $b);
    }

    /** @return array<string, mixed> */
    private static function guardianCard(Guardian $g): array
    {
        $children = Student::whereIn('id', StudentGuardian::where('guardian_id', $g->id)->select('student_id'))
            ->orWhere('family_id', $g->family_id)->orderBy('first_name')->get(['id', 'first_name', 'last_name']);

        return [
            'id' => $g->id, 'name' => $g->name, 'phone' => ($phone = $g->phone ?: $g->family?->primary_phone) ? '…'.substr(preg_replace('/\D/', '', $phone), -4) : null,
            'email' => ($email = $g->email ?: $g->family?->primary_email) ? preg_replace('/^(.).*(@.*)$/', '$1***$2', $email) : null,
            'family' => $g->family?->name, 'familyId' => $g->family_id,
            'children' => $children->map(fn ($s) => ['id' => $s->id, 'name' => $s->fullName()])->values()->all(),
        ];
    }
}
