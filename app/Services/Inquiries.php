<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Campus;
use App\Models\Family;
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

        // Campus and grade must belong to this school. Anything else falls back to the default campus.
        $campusId = !empty($data['campus_id']) && DB::table('campuses')->where('school_id', $schoolId)->where('id', $data['campus_id'])->exists() ? (int) $data['campus_id'] : self::defaultCampus($schoolId);
        $gradeId = !empty($data['grade_id']) && DB::table('grades')->where('school_id', $schoolId)->where('id', $data['grade_id'])->exists() ? (int) $data['grade_id'] : null;
        $language = in_array($data['language'] ?? 'en', ['en', 'ar'], true) ? $data['language'] : 'en';
        $utm = Str::limit((string) ($data['utm_campaign'] ?? ''), 120, '') ?: null;

        $familyData = ['name' => $data['parent_name'], 'primary_phone' => $data['phone'] ?? null, 'primary_email' => $data['email'] ?? null, 'preferred_language' => $language];
        $family = !empty($data['phone'])
            ? Family::firstOrCreate(['primary_phone' => $data['phone']], $familyData)
            : Family::create($familyData);

        $inquiry = Inquiry::create([
            'ref_no' => Sequences::next('INQ'),
            'family_id' => $family->id,
            'campus_id' => $campusId,
            'grade_id' => $gradeId,
            'parent_name' => $data['parent_name'],
            'child_name' => $data['child_name'],
            'child_dob' => $data['child_dob'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'language' => $language,
            'source' => $source,
            'utm_campaign' => $utm,
            'message' => Str::limit($data['message'] ?? '', 990),
            'score' => self::score($data, $source),
        ]);

        $inquiry->update(['assignee_id' => Assignment::forLead($inquiry)]);
        Attribution::record($inquiry, $source, $utm);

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

    private static function acknowledgement(Inquiry $i): string
    {
        return "Dear {$i->parent_name},\n\nThank you for your interest in our school. Your reference is {$i->ref_no}. "
            ."A member of our admissions team will contact you shortly.\n\nKind regards,\nAdmissions";
    }
}
