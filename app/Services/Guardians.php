<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Inquiry;
use App\Models\Message;
use App\Models\School;
use App\Models\Student;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Parent portal logins that come from admissions. Every query relies on the school scope.
 */
class Guardians
{
    public const INVITE_DAYS = 7;

    public static function ensureForFamily(Family $family, ?string $name, ?string $email, ?string $phone, ?int $currentStudentId = null): ?Guardian
    {
        $email = self::normalise($email);
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        if ($existing = Guardian::where('family_id', $family->id)->where('email', $email)->first()) {
            return $existing;
        }
        if (self::usedByAnotherFamily($email, $family->id) || ! self::trusts($family, $email, $currentStudentId)) {
            return null;
        }

        $guardians = Guardian::where('family_id', $family->id)->get();
        $only = $guardians->count() === 1 ? $guardians->first() : null;
        if ($only && blank($only->email) && blank($only->password)) {
            $only->update(['email' => $email]);
            $guardian = $only;
        } else {
            $guardian = Guardian::create([
                'family_id' => $family->id, 'name' => $name ?: $family->name, 'relationship' => 'Parent',
                'phone' => $phone, 'email' => $email, 'password' => null,
                'is_primary' => ! $guardians->contains('is_primary', true),
                'can_view' => true, 'can_pay' => true, 'is_demo' => (bool) $family->is_demo,
            ]);
        }
        if (blank($family->primary_email)) {
            $family->update(['primary_email' => $email]);
        }

        return $guardian;
    }

    /**
     * Older records and staff entry can put a lead in a family by phone number alone.
     * A new email therefore gets no login when the family already holds a different one, or when it
     * holds none but already has enrolled children. Otherwise a stranger who typed a parent's phone
     * number could be invited into that family.
     */
    private static function trusts(Family $family, string $email, ?int $currentStudentId): bool
    {
        $onRecord = Guardian::where('family_id', $family->id)->pluck('email')->push($family->primary_email);
        $known = $onRecord->concat(Inquiry::where('family_id', $family->id)->pluck('email'))
            ->map(fn ($e) => self::normalise($e))->filter();
        if ($known->contains(fn ($e) => $e !== $email)) {
            return false;
        }
        if ($onRecord->filter()->isNotEmpty()) {
            return true;
        }

        return ! Student::where('family_id', $family->id)->whereNotNull('student_no')
            ->when($currentStudentId, fn ($q) => $q->where('id', '!=', $currentStudentId))->exists();
    }

    public static function usedByAnotherFamily(string $email, ?int $familyId): bool
    {
        return Guardian::where('email', self::normalise($email))
            ->when($familyId, fn ($q) => $q->where('family_id', '!=', $familyId))->exists();
    }

    /** Creates or finds the guardian only. Callers link SIS children. */
    public static function ensureForApplication(Application $app, ?Family $family = null): ?Guardian
    {
        $family ??= $app->family;
        $inq = $app->inquiry;

        return self::ensureForFamily(
            $family,
            $inq?->parent_name ?: $family->name,
            $inq?->email ?: $family->primary_email,
            $inq?->phone ?: $family->primary_phone,
            $app->student_id,
        );
    }

    public static function ensureForInquiry(Inquiry $inq): ?Guardian
    {
        if (blank($inq->email)) {
            return null;
        }
        $family = $inq->family;
        if (! $family) {
            $family = Family::create([
                'name' => $inq->parent_name, 'primary_phone' => $inq->phone, 'primary_email' => $inq->email,
                'preferred_language' => $inq->language ?: 'en', 'is_demo' => (bool) $inq->is_demo,
            ]);
            $inq->update(['family_id' => $family->id]);
        }

        return self::ensureForFamily($family, $inq->parent_name, $inq->email, $inq->phone);
    }

    /** Sends one invite per guardian per trigger. Null when nothing was sent. */
    public static function invite(Guardian $g, string $trigger, ?int $byUserId = null): ?Message
    {
        if (blank($g->email) || $g->portalStatus() === 'active') {
            return null;
        }
        $key = "portal-invite:{$g->id}:{$trigger}";
        // Checked before portal_invited_at moves: moving it without sending would kill the last link.
        if (Message::where('idempotency_key', $key)->exists()) {
            return null;
        }
        $g->forceFill(['portal_invited_at' => now()])->save();

        $school = School::findOrFail($g->school_id);
        $locale = $g->family?->preferred_language === 'ar' ? 'ar' : 'en';

        $link = self::inviteUrl($g);

        // The subject is the guardian, not the application: sending on an application closes its reply task.
        return Messaging::send(
            'email', $g, $g->email,
            __('parent_portal.invite_subject', ['school' => $school->name], $locale),
            __('parent_portal.invite_body', ['name' => $g->name, 'school' => $school->name, 'link' => $link, 'days' => self::INVITE_DAYS], $locale),
            $key, $byUserId, secrets: [$link],
        );
    }

    public static function inviteUrl(Guardian $g): string
    {
        return URL::temporarySignedRoute('parent.invite.show', now()->addDays(self::INVITE_DAYS), [
            'school' => School::findOrFail($g->school_id)->slug, 'guardian' => $g->id, 't' => $g->portal_invited_at->timestamp,
        ]);
    }

    public static function portalSummary(?Family $family): array
    {
        if (! $family) {
            return [];
        }

        return Guardian::where('family_id', $family->id)->orderBy('id')->get()->map(fn ($g) => [
            'id' => $g->id, 'name' => $g->name, 'email' => $g->email, 'status' => $g->portalStatus(),
            'invited_at' => $g->portal_invited_at?->format('d M Y H:i'),
        ])->values()->all();
    }

    private static function normalise(?string $email): string
    {
        return Str::lower(trim((string) $email));
    }
}
