<?php

namespace App\Console\Commands;

use App\Models\OwnerAccount;
use Illuminate\Console\Command;

/**
 * ADM-01/ADM-04 recovery: revoke all 2FA material so the owner must
 * re-enroll (and the server-side audit trail keeps the last known IPs).
 * Destructive for the owner's security posture on purpose — asks for
 * confirmation and requires shell access to the VPS.
 */
class ResetOwner2FaCommand extends Command
{
    protected $signature = 'zocial:owner:reset-2fa
                            {--email= : Owner email (prompted when omitted)}
                            {--force : Skip the interactive confirmation}';

    protected $description = 'Revoke owner TOTP secret and recovery codes (forces re-enrollment)';

    public function handle(): int
    {
        $email = (string) ($this->option('email') ?: $this->ask('Owner email', ''));
        $owner = OwnerAccount::query()->where('email', mb_strtolower($email))->first();

        if (! $owner) {
            $this->components->error('No owner account with that email.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Revoke 2FA for {$owner->email}? The owner must re-enroll on next login.", false)) {
            $this->line('Aborted.');

            return self::SUCCESS;
        }

        $owner->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->components->info('2FA revoked for '.$owner->email.'. Force re-enrollment on next login.');

        return self::SUCCESS;
    }
}
