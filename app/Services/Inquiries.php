<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Campus;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Grade;
use App\Models\Inquiry;
use App\Models\InquiryStatusHistory;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates an inquiry from any channel (web form, manual, WhatsApp, call, lead
 * source). Checks duplicates, creates or links the family, assigns, scores,
 * acknowledges, and fires automation.
 */
class Inquiries
{
    /** Sources where the phone number comes from the carrier or from the school's own file, not from a form. */
    private const TRUSTED_PHONE_SOURCES = ['whatsapp', 'phone-call', 'import'];

    /** @param array{silent?: bool, family_id?: int} $options silent: no acknowledgement and no workflows (connectors, imports). */
    public static function create(array $data, string $source, ?int $userId = null, array $options = []): array
    {
        $silent = (bool) ($options['silent'] ?? false);
        $schoolId = Tenant::id();
        $child = self::cleanName($data['child_name'] ?? '');
        $childKnown = $child !== '' && $child !== Inquiry::UNKNOWN_CHILD;
        $dup = self::findDuplicate($data);

        if ($dup) {
            if ($dup->child_name === Inquiry::UNKNOWN_CHILD && $childKnown) {
                $dup->update([
                    'child_name' => $child,
                    'child_dob' => $dup->child_dob ?? $data['child_dob'] ?? null,
                    'grade_id' => $dup->grade_id ?? (!empty($data['grade_id']) && DB::table('grades')->where('school_id', $schoolId)->where('id', $data['grade_id'])->exists() ? (int) $data['grade_id'] : null),
                ]);
                Activities::log($dup, 'system', 'Child name added from a later '.$source.' inquiry: '.$child, $userId);
            }
            Activities::log($dup, 'note', 'Possible duplicate: a new inquiry came in from '.$source.' with the same contact and child.', $userId);

            return ['inquiry' => $dup, 'duplicate' => true];
        }

        // Campus and grade must belong to this school. Anything else falls back to the default campus.
        $campusId = !empty($data['campus_id']) && DB::table('campuses')->where('school_id', $schoolId)->where('id', $data['campus_id'])->exists() ? (int) $data['campus_id'] : self::defaultCampus($schoolId);
        $gradeId = !empty($data['grade_id']) && DB::table('grades')->where('school_id', $schoolId)->where('id', $data['grade_id'])->exists() ? (int) $data['grade_id'] : null;
        $language = in_array($data['language'] ?? null, ['en', 'ar'], true) ? $data['language'] : 'en';
        $utm = Str::limit((string) ($data['utm_campaign'] ?? ''), 120, '') ?: null;

        $familyData = ['name' => $data['parent_name'], 'primary_phone' => $data['phone'] ?? null, 'primary_email' => $data['email'] ?? null, 'preferred_language' => $language];
        // Siblings share one family: the one given by the caller, else matched on phone, then email.
        // Anyone can type a phone number into a public form, so there the email has to match as well.
        $trustPhone = $userId !== null || in_array($source, self::TRUSTED_PHONE_SOURCES, true);
        $family = match (true) {
            ! empty($options['family_id']) => Family::findOrFail($options['family_id']),
            ! empty($data['phone']) && $trustPhone => Family::firstOrCreate(['primary_phone' => $data['phone']], $familyData),
            ! empty($data['phone']) => self::familyByPhoneAndEmail($data['phone'], $data['email'] ?? null) ?? Family::create($familyData),
            ! empty($data['email']) => Family::where('primary_email', $data['email'])->first() ?? Family::create($familyData),
            default => Family::create($familyData),
        };

        $inquiry = Inquiry::create([
            'ref_no' => Sequences::next('INQ'),
            'family_id' => $family->id,
            'campus_id' => $campusId,
            'grade_id' => $gradeId,
            'parent_name' => $data['parent_name'],
            'child_name' => $child !== '' ? $child : $data['child_name'],
            'child_dob' => $data['child_dob'] ?? null,
            'child_gender' => $data['child_gender'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'language' => $language,
            'source' => $source,
            'utm_campaign' => $utm,
            'message' => Str::limit($data['message'] ?? '', 990),
            'score' => self::score($data, $source),
        ]);

        $inquiry->update(['assignee_id' => Assignment::forLead($inquiry)]);
        if ($inquiry->assignee_id) {
            CrmNotify::leadAssigned($inquiry, null);
        }
        Attribution::record($inquiry, $source, $utm);

        Activities::log($inquiry, 'system', $silent
            ? 'Lead created from '.$source.' (silent: no acknowledgement, no workflows).'
            : ($inquiry->assignee_id
                ? 'Inquiry created from '.$source.' and assigned to '.($inquiry->assignee?->name ?? '-').'.'
                : 'Inquiry created from '.$source.'. No officer was available, so it is unassigned.'), null);

        if (!$silent) {
            // Phone-only leads get no acknowledgement row, so they do not fill the failed filter.
            if ($inquiry->email) {
                $m = MessageTemplates::forRecipient('admissions.inquiry.ack', ['family.name' => $inquiry->parent_name, 'inquiry.ref' => $inquiry->ref_no, 'school.name' => Tenant::school()?->name ?? ''], $inquiry);
                Messaging::send('email', $inquiry, $inquiry->email, $m['subject'], $m['body'], 'ack:'.$inquiry->id, null, purpose: Messaging::TRANSACTIONAL);
            }

            Automation::fire('inquiry.created', $inquiry);
        }

        return ['inquiry' => $inquiry, 'duplicate' => false];
    }

    /** The family with this phone that already holds this email, on the family or on a parent login. */
    private static function familyByPhoneAndEmail(string $phone, ?string $email): ?Family
    {
        $email = Str::lower(trim((string) $email));
        if ($email === '') {
            return null;
        }

        return Family::where('primary_phone', $phone)->orderBy('id')->get()->first(
            fn (Family $f) => Str::lower(trim((string) $f->primary_email)) === $email
                || Guardian::where('family_id', $f->id)->get()->contains(fn (Guardian $g) => Str::lower(trim((string) $g->email)) === $email)
        );
    }

    /**
     * A lead is a duplicate only when the child also matches. The same phone or email with a
     * different child name (or a different date of birth) is a sibling, and gets its own lead.
     */
    public static function findDuplicate(array $data): ?Inquiry
    {
        $child = self::cleanName($data['child_name'] ?? '');
        $childKnown = $child !== '' && $child !== Inquiry::UNKNOWN_CHILD;
        $dob = $data['child_dob'] ?? null;
        $phone = $data['phone'] ?? null;
        $email = $data['email'] ?? null;
        $hasContact = !empty($phone) || !empty($email);
        $contact = function ($c) use ($phone, $email) {
            if (!empty($phone)) {
                $c->orWhere('phone', $phone);
            }
            if (!empty($email)) {
                $c->orWhere('email', $email);
            }
        };

        $q = Inquiry::query()->whereNull('merged_into_id')->whereNotIn('status', ['Enrolled', 'Lost']);

        if (!$childKnown) {
            return $hasContact ? $q->where($contact)->latest('id')->first() : null;
        }

        if (!$hasContact && !$dob) {
            return null;
        }

        $lower = mb_strtolower($child);
        // Every orWhere stays inside this closure, so the merged and status filters above still apply.
        $q->where(function ($w) use ($hasContact, $contact, $lower, $dob) {
            if ($hasContact) {
                $w->orWhere(function ($x) use ($contact, $lower, $dob) {
                    $x->where($contact)->where(fn ($n) => $n->whereRaw('LOWER(TRIM(child_name)) = ?', [$lower])
                        ->orWhere('child_name', Inquiry::UNKNOWN_CHILD));
                    if ($dob) {
                        $x->where(fn ($z) => $z->whereNull('child_dob')->orWhereDate('child_dob', $dob));
                    }
                });
            }
            if ($dob) {
                $w->orWhere(fn ($x) => $x->whereRaw('LOWER(TRIM(child_name)) = ?', [$lower])->whereDate('child_dob', $dob));
            }
        });

        return $q->latest('id')->first();
    }

    private static function cleanName(?string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $name));
    }

    /**
     * The one way to change an inquiry's status. Every route (status action, board drag,
     * first logged call, convert) comes through here, so the list, the lost-reason rule and
     * the history row apply everywhere.
     */
    public static function changeStatus(Inquiry $inquiry, string $to, ?int $userId, ?string $lostReason = null, ?string $lostNote = null, bool $requireApplication = true): Inquiry
    {
        if (!in_array($to, Inquiry::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => __('admissions.inquiry.status_invalid')]);
        }

        if ($to === $inquiry->status) {
            return $inquiry;
        }

        if ($requireApplication && in_array($to, ['Application Started', 'Enrolled'], true)
            && !Application::where('inquiry_id', $inquiry->id)->exists()) {
            throw ValidationException::withMessages(['status' => __('admissions.inquiry.convert_first', ['status' => $to])]);
        }

        if ($to === 'Lost') {
            if (blank($lostReason) || !Lookups::allows('lost_reason', $lostReason)) {
                throw ValidationException::withMessages(['lost_reason' => __('admissions.inquiry.lost_reason_required')]);
            }
            if ($lostReason === 'other' && blank($lostNote)) {
                throw ValidationException::withMessages(['lost_note' => __('admissions.inquiry.lost_note_required')]);
            }
        }

        return DB::transaction(function () use ($inquiry, $to, $userId, $lostReason, $lostNote) {
            $from = $inquiry->status;
            $reason = $to === 'Lost' ? $lostReason : null;
            $note = $reason === 'other' ? $lostNote : null;

            $inquiry->update(['status' => $to, 'lost_reason' => $reason, 'lost_note' => $note]);

            $label = $reason ? (collect(Lookups::options('lost_reason'))->firstWhere('key', $reason)['label_en'] ?? $reason) : null;
            $text = $label ? $label.($note ? ' ('.$note.')' : '') : null;

            InquiryStatusHistory::create([
                'inquiry_id' => $inquiry->id,
                'user_id' => $userId,
                'from_status' => $from,
                'to_status' => $to,
                'reason' => $text ? mb_substr($text, 0, 255) : null,
            ]);
            Activities::log($inquiry, 'system', "Status changed from {$from} to {$to}".($text ? ': '.$text : ''), $userId);

            return $inquiry;
        });
    }

    /** Scores come from the school's rules (see LeadScoring). */
    public static function score(array $data, string $source): int
    {
        return LeadScoring::score($data, $source);
    }

    private static function defaultCampus(int $schoolId): ?int
    {
        return Campus::where('school_id', $schoolId)->orderBy('id')->value('id');
    }
}
