<?php

namespace App\Services;

use App\Models\Campus;
use App\Models\Family;
use App\Models\Grade;
use App\Models\Inquiry;
use App\Support\Tenant;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates an inquiry from any channel (web form, manual, WhatsApp, call, lead
 * source). Checks duplicates, creates or links the family, assigns, scores,
 * acknowledges, and fires automation.
 */
class Inquiries
{
    /** @param array{silent?: bool, family_id?: int} $options silent: no acknowledgement and no workflows (connectors, imports). */
    public static function create(array $data, string $source, ?int $userId = null, array $options = []): array
    {
        $silent = (bool) ($options['silent'] ?? false);
        $schoolId = Tenant::id();
        // A sibling in the same submission only counts as a duplicate when the child matches.
        $dup = self::findDuplicate(! empty($options['family_id']) ? Arr::only($data, ['child_name', 'child_dob']) : $data);

        if ($dup) {
            Activities::log($dup, 'note', 'Possible duplicate: a new inquiry came in from '.$source.' with the same phone or child.', $userId);

            return ['inquiry' => $dup, 'duplicate' => true];
        }

        // Campus and grade must belong to this school. Anything else falls back to the default campus.
        $campusId = !empty($data['campus_id']) && DB::table('campuses')->where('school_id', $schoolId)->where('id', $data['campus_id'])->exists() ? (int) $data['campus_id'] : self::defaultCampus($schoolId);
        $gradeId = !empty($data['grade_id']) && DB::table('grades')->where('school_id', $schoolId)->where('id', $data['grade_id'])->exists() ? (int) $data['grade_id'] : null;
        $language = in_array($data['language'] ?? null, ['en', 'ar'], true) ? $data['language'] : 'en';
        $utm = Str::limit((string) ($data['utm_campaign'] ?? ''), 120, '') ?: null;

        $familyData = ['name' => $data['parent_name'], 'primary_phone' => $data['phone'] ?? null, 'primary_email' => $data['email'] ?? null, 'preferred_language' => $language];
        $family = match (true) {
            ! empty($options['family_id']) => Family::findOrFail($options['family_id']),
            ! empty($data['phone']) => Family::firstOrCreate(['primary_phone' => $data['phone']], $familyData),
            default => Family::create($familyData),
        };

        $inquiry = Inquiry::create([
            'ref_no' => Sequences::next('INQ'),
            'family_id' => $family->id,
            'campus_id' => $campusId,
            'grade_id' => $gradeId,
            'parent_name' => $data['parent_name'],
            'child_name' => $data['child_name'],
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

    public static function findDuplicate(array $data): ?Inquiry
    {
        if (empty($data['phone']) && empty($data['email']) && (empty($data['child_name']) || empty($data['child_dob']))) {
            return null;
        }
        $q = Inquiry::query();
        $q->where(function ($w) use ($data) {
            if (!empty($data['phone'])) {
                $w->orWhere('phone', $data['phone']);
            }
            if (!empty($data['email'])) {
                $w->orWhere('email', $data['email']);
            }
            if (!empty($data['child_name']) && !empty($data['child_dob'])) {
                $w->orWhere(fn ($x) => $x->where('child_name', $data['child_name'])->where('child_dob', $data['child_dob']));
            }
        });

        return $q->whereNotIn('status', ['Enrolled'])->first();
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
