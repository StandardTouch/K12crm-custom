<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Mail;

/**
 * The super admin's own SMTP server, for staff invites, staff password links and platform notices.
 * Stored as one encrypted row in platform_settings. School messaging to parents never uses it.
 * Nothing is cached: every send reads the row again, so queue workers pick up a change at once.
 */
class PlatformMail
{
    public const KEY = 'platform_smtp';

    public const MAILER = 'platform_smtp';

    public const PORTS = [25, 465, 587, 2525];

    public const ENCRYPTIONS = ['tls', 'ssl', 'none'];

    /** Includes the password, so never hand this to a page. */
    public static function settings(): array
    {
        return PlatformSetting::where('key', self::KEY)->first()?->value ?? [];
    }

    public static function configured(): bool
    {
        $s = self::settings();

        return filled($s['host'] ?? null) && filled($s['port'] ?? null) && filled($s['from_address'] ?? null);
    }

    /** True when a mail can really leave: these settings, or a real mailer set on the server. */
    public static function canSend(): bool
    {
        return self::configured() || ! in_array(config('mail.default'), ['log', 'array'], true);
    }

    public static function save(array $data, int $userId): void
    {
        $row = PlatformSetting::firstOrNew(['key' => self::KEY]);
        $row->value = $data;
        $row->updated_by = $userId;
        $row->save();
    }

    public static function clear(): void
    {
        PlatformSetting::where('key', self::KEY)->delete();
    }

    /** Sends this message through the platform server, if one is set up. Otherwise it is left as it was. */
    public static function apply(MailMessage $message): MailMessage
    {
        if (! self::configured()) {
            return $message;
        }
        $s = self::settings();

        config(['mail.mailers.'.self::MAILER => [
            'transport' => 'smtp',
            'scheme' => $s['encryption'] === 'ssl' ? 'smtps' : 'smtp',
            'host' => $s['host'],
            'port' => (int) $s['port'],
            'username' => $s['username'] ?? null,
            'password' => $s['password'] ?? null,
            'require_tls' => $s['encryption'] === 'tls',
            'auto_tls' => $s['encryption'] !== 'none',
            'timeout' => 15,
        ]]);
        Mail::purge(self::MAILER); // a long-running worker would otherwise keep the old connection

        return $message->mailer(self::MAILER)->from($s['from_address'], $s['from_name'] ?? null);
    }
}
