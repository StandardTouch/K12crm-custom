<?php

namespace App\Services;

use App\Models\Activity;
use Illuminate\Database\Eloquent\Model;

class Activities
{
    public static function log(Model $subject, string $type, string $body, ?int $userId = null, ?string $outcome = null): Activity
    {
        return Activity::create([
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'user_id' => $userId ?? auth('web')->id(),
            'type' => $type,
            'body' => $body,
            'outcome' => $outcome,
        ]);
    }
}
