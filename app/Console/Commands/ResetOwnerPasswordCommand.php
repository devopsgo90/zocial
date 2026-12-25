<?php

namespace App\Console\Commands;

use App\Models\OwnerAccount;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * ADM-01 recovery: rotate the owner password without touching 2FA state.
 * Requires shell access on the VPS (proof of ownership) and never accepts
 * the new password through a file — it is prompted (hidden) or passed once
 * via --password for automation.
 */
class ResetOwnerPasswordCommand extends Command
{
    protected $signature = 'zocial:owner:reset-password
                            {--email= : Owner email (prompted when omitted)}
                            {--password= : New password (prompted, hidden, when omitted)}';

    protected $description = 'Reset the owner account password';

    public function handle(): int
    {
        $owner = $this->findOwner();

        if (! $owner) {
            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?: $this->secret('New password (min. 12 characters)'));
        $confirm = $this->option('password') ? $password : $this->secret('Confirm new password');

        if (mb_strlen($password) < 12 || $password !== $confirm) {
            $this->components->error('Password must be at least 12 characters and match the confirmation.');

            return self::FAILURE;
        }

        $owner->forceFill(['password' => Hash::make($password)])->save();

        $this->components->info('Owner password reset. Existing sessions remain valid — log out on the portal if that is undesired.');

        return self::SUCCESS;
    }

    private function findOwner(): ?OwnerAccount
    {
        $email = (string) ($this->option('email') ?: $this->ask('Owner email', ''));
        $owner = OwnerAccount::query()->where('email', mb_strtolower($email))->first();

        if (! $owner) {
            $this->components->error('No owner account with that email.');

            return null;
        }

        return $owner;
    }
}
