<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    public const STATUSES = ['Queued', 'Sent', 'Delivered', 'Read', 'Failed', 'Not configured', 'Skipped'];

    /** Opt-out skips are not failures. */
    public const FAILED_STATUSES = ['Failed', 'Not configured'];

    public const ERROR_KEYS = ['no_address', 'opted_out', 'not_configured'];

    public static function statusKey(string $status): string
    {
        return \Illuminate\Support\Str::snake(strtolower($status));
    }

    public static function errorKey(?string $error): ?string
    {
        return $error === null ? null : (in_array($error, self::ERROR_KEYS, true) ? $error : 'provider_error');
    }

    /** Who or what the conversation is about. Named apart from the text column `subject`. */
    public function regarding()
    {
        return $this->morphTo('regarding', 'subject_type', 'subject_id');
    }
}
