<?php

namespace App\Services;

use App\Models\Campus;
use App\Models\Family;
use App\Models\Grade;
use App\Models\Inquiry;
use App\Support\Tenant;
use Illuminate\Support\Str;

/**
 * Creates an inquiry from any channel (web form, manual, WhatsApp, call, lead
 * source). Checks duplicates, creates or links the family, assigns, scores,
 * acknowledges, and fires automation.
 */
class Inquiries
{
    /** @param array{silent?: bool} $options silent: no acknowledgement and no workflows (connectors, imports). */
    public static function create(array $data, string $source, ?int $userId = null, array $options = []): array
    {
        $silent = (bool) ($options['silent'] ?? false);
        $schoolId = Tenant::id();
        $dup = self::findDuplicate($data);

        if ($dup) {
            Activities::log($dup, 'note', 'Possible duplicate: a new inquiry came in from '.$source.' with the same phone or child.', $userId);

            return ['inquiry' => $dup, 'duplicate' => true];
        }

        $familyData = ['name' => $data['parent_name'], 'primary_phone' => $data['phone'] ?? null, 'primary_email' => $data['email'] ?? null, 'preferred_language' => $data['language'] ?? 'en'];
        $family = !empty($data['phone'])
            ? Family::firstOrCreate(['primary_phone' => $data['phone']], $familyData)
            : Family::create($familyData);

        $inquiry = Inquiry::create([
            'ref_no' => Sequences::next('INQ'),
            'family_id' => $family->id,
            'campus_id' => $data['campus_id'] ?? self::defaultCampus($schoolId),
            'grade_id' => $data['grade_id'] ?? null,
            'parent_name' => $data['parent_name'],
            'child_name' => $data['child_name'],
            'child_dob' => $data['child_dob'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'language' => $data['language'] ?? 'en',
            'source' => $source,
            'utm_campaign' => $data['utm_campaign'] ?? null,
            'message' => Str::limit($data['message'] ?? '', 990),
            'score' => self::score($data, $source),
        ]);

        $inquiry->update(['assignee_id' => Assignment::next($schoolId, $inquiry->campus_id)]);

        Activities::log($inquiry, 'system', $silent
            ? 'Lead created from '.$source.' (silent: no acknowledgement, no workflows).'
            : 'Inquiry created from '.$source.' and assigned.', null);

        if (!$silent) {
            Messaging::send('email', $inquiry, $inquiry->email, 'We received your inquiry',
                self::acknowledgement($inquiry), 'ack:'.$inquiry->id, null);

            Automation::fire('inquiry.created', $inquiry);
        }

        return ['inquiry' => $inquiry, 'duplicate' => false];
    }

    public static function findDuplicate(array $data): ?Inquiry
    {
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

    public static function score(array $data, string $source): int
    {
        $score = 20;
        $score += match ($source) {
            'referral', 'walk-in' => 25,
            'open day', 'tour' => 20,
            'whatsapp' => 15,
            'website' => 10,
            default => 5,
        };
        if (!empty($data['phone'])) {
            $score += 10;
        }
        if (!empty($data['email'])) {
            $score += 5;
        }
        if (!empty($data['grade_id'])) {
            $score += 10;
        }

        return min(100, $score);
    }

    private static function defaultCampus(int $schoolId): ?int
    {
        return Campus::where('school_id', $schoolId)->orderBy('id')->value('id');
    }

    private static function acknowledgement(Inquiry $i): string
    {
        return "Dear {$i->parent_name},\n\nThank you for your interest in our school. Your reference is {$i->ref_no}. "
            ."A member of our admissions team will contact you shortly.\n\nKind regards,\nAdmissions";
    }
}
