<?php

namespace App\Services;

use App\Models\Campus;
use App\Models\School;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Notifications\StaffInviteNotification;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Staff invitations. Only the sha256 of a token is stored, each link works once and for DAYS days,
 * and accepting never changes the password of an account that already exists.
 */
class StaffInvites
{
    public const DAYS = 7;

    /**
     * The link is only for demo schools whose mail did not leave. For a live school it never goes back to the browser.
     *
     * @return array{invitation: StaffInvitation, sent: bool, link: ?string}
     */
    public static function invite(School $school, string $email, ?string $name, array $roleIds, array $campusIds, User $inviter): array
    {
        $email = Str::lower(trim($email));

        if (User::where('email', $email)->where('is_super_admin', true)->exists()) {
            throw ValidationException::withMessages(['email' => __('staff.cannotInviteSuperAdmin')]);
        }
        if ($user = User::where('email', $email)->first()) {
            $member = DB::table('school_user')->where('school_id', $school->id)->where('user_id', $user->id)->first();
            if ($member) {
                throw ValidationException::withMessages(['email' => __($member->active ? 'staff.alreadyStaff' : 'staff.isInactive')]);
            }
        }

        return self::inSchool($school, function () use ($school, $email, $name, $roleIds, $campusIds, $inviter) {
            // One live link per email: an open invite is reused.
            $inv = StaffInvitation::where('school_id', $school->id)->where('email', $email)->pending()->first() ?? new StaffInvitation;
            $inv->fill([
                'school_id' => $school->id,
                'email' => $email,
                'name' => $name,
                'roles' => array_values(array_map('intval', $roleIds)),
                'campus_ids' => array_values(array_map('intval', $campusIds)),
                'invited_by' => $inviter->id,
            ]);
            $token = self::issueToken($inv);
            $sent = self::send($inv, $token);
            Activities::log($school, 'staff', "Invite sent to {$email}", $inviter->id);

            return ['invitation' => $inv, 'sent' => $sent, 'link' => self::screenLink($inv, $school, $token, $sent)];
        });
    }

    /** @return array{invitation: StaffInvitation, sent: bool, link: ?string} */
    public static function resend(StaffInvitation $inv, User $actor): array
    {
        abort_if($inv->accepted_at || $inv->revoked_at, 404);

        // Nothing could deliver a new link, so keep the one that may already be in the person's mailbox.
        if (! $inv->school->is_demo && ! PlatformMail::canSend()) {
            return ['invitation' => $inv, 'sent' => false, 'link' => null];
        }

        return self::inSchool($inv->school, function () use ($inv, $actor) {
            $token = self::issueToken($inv); // the old link stops working
            $sent = self::send($inv, $token);
            Activities::log($inv->school, 'staff', "Invite resent to {$inv->email}", $actor->id);

            return ['invitation' => $inv, 'sent' => $sent, 'link' => self::screenLink($inv, $inv->school, $token, $sent)];
        });
    }

    public static function revoke(StaffInvitation $inv, User $actor): void
    {
        $inv->revoked_at = now();
        $inv->save();
        Activities::log($inv->school, 'staff', "Invite for {$inv->email} cancelled", $actor->id);
    }

    /** True only when the mail really left: without platform SMTP, the log or array mailer does not count. */
    public static function send(StaffInvitation $inv, string $token): bool
    {
        $link = url('/invite/'.$token);
        $mailSetUp = PlatformMail::canSend();

        try {
            Notification::route('mail', $inv->email)->notify(
                (new StaffInviteNotification($inv->school->name, $link, $inv->expires_at, $inv->inviter?->name))
                    ->locale($inv->school->default_locale ?: 'en')
            );
        } catch (\Throwable) {
            return false;
        }

        return $mailSetUp;
    }

    public static function accept(StaffInvitation $invitation, ?string $name, ?string $password): User
    {
        try {
            return DB::transaction(function () use ($invitation, $name, $password) {
                $inv = StaffInvitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
                abort_unless($inv->isUsable(), 404);

                $user = User::where('email', $inv->email)->first();
                abort_if($user?->is_super_admin, 404);
                // The invite to a live school only travels by email, so opening it proves the address.
                if ($user?->email_unproven && ! $inv->school->is_demo) {
                    abort_if(blank($password), 422);
                    $user->replaceCredentials($password);
                }
                $user ??= User::create([
                    'name' => $name ?: ($inv->name ?: $inv->email),
                    'email' => $inv->email,
                    'password' => $password, // hashed by the model cast
                    'email_unproven' => $inv->link_shown,
                ]);

                return self::inSchool($inv->school, function () use ($inv, $user) {
                    $user->allSchools()->syncWithoutDetaching([$inv->school_id => ['active' => true]]);

                    // Custom roles deleted since the invite are skipped.
                    $roles = Role::where('school_id', $inv->school_id)->whereIn('id', $inv->roles)
                        ->whereNotIn('name', ['Parent', 'Student'])->get();
                    $user->unsetRelation('roles');
                    $user->assignRole($roles);

                    foreach (Campus::whereIn('id', $inv->campus_ids ?? [])->pluck('id') as $campusId) {
                        $row = ['school_id' => $inv->school_id, 'campus_id' => $campusId, 'user_id' => $user->id];
                        if (! DB::table('campus_user')->where($row)->exists()) {
                            DB::table('campus_user')->insert($row + ['created_at' => now(), 'updated_at' => now()]);
                        }
                    }

                    $inv->update(['accepted_at' => now(), 'accepted_user_id' => $user->id]);
                    Activities::log($inv->school, 'staff', "{$inv->email} accepted the invite", $user->id);

                    return $user;
                });
            });
        } finally {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    /** Records whether the link went on screen: an account made from it has not proven its email. */
    private static function screenLink(StaffInvitation $inv, School $school, string $token, bool $sent): ?string
    {
        $shown = $school->is_demo && ! $sent;
        $inv->forceFill(['link_shown' => $shown])->save();

        return $shown ? url('/invite/'.$token) : null;
    }

    /** A new account needs a password. So does one with an unproven email that a live school now invites. */
    public static function needsPassword(StaffInvitation $inv): bool
    {
        $user = User::where('email', $inv->email)->first();

        return ! $user || ($user->email_unproven && ! $inv->school->is_demo);
    }

    private static function issueToken(StaffInvitation $inv): string
    {
        $token = Str::random(64);
        $inv->token_hash = hash('sha256', $token);
        $inv->expires_at = now()->addDays(self::DAYS);
        $inv->save();

        return $token;
    }

    /** Same pattern as SchoolSetup::create: work in that school, then put the previous one back. */
    private static function inSchool(School $school, \Closure $fn): mixed
    {
        $previous = Tenant::school();
        Tenant::set($school);
        try {
            return $fn();
        } finally {
            Tenant::set($previous);
        }
    }
}
