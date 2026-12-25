<?php

namespace App\Console\Commands;

use App\Models\OwnerAccount;
use App\Services\AuditLogger;
use App\Services\TwoFactorService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * ADM-01/ADM-03: the ONLY way an administrator credential comes into
 * existence. Interactive by default; options exist for non-interactive
 * server provisioning (documented in docs/admin-portal.md).
 *
 *   php artisan zocial:owner:provision
 *   php artisan zocial:owner:provision --email=owner@example.com --password=*** --name="Owner"
 *   php artisan zocial:owner:reset-password --email=owner@example.com
 *   php artisan zocial:owner:reset-2fa --email=owner@example.com
 *
 * shell access to the VPS is the proof of ownership; no credential is ever
 * written to source, .env or the front-end bundles.
 */
class ProvisionOwnerCommand extends Command
{
    protected $signature = 'zocial:owner:provision
                            {--email= : Owner email (prompted when omitted)}
                            {--name= : Owner display name (prompted when omitted)}
                            {--password= : Initial password (prompted, hidden, when omitted)}
                            {--without-2fa : Do not generate a TOTP secret (owner stays 2FA-less)}';

    protected $description = 'Provision the single Zocial owner account (refuses if one exists)';

    public function handle(): int
    {
        if (OwnerAccount::provisioned()) {
            $this->components->error('An owner account already exists. Use zocial:owner:reset-password / zocial:owner:reset-2fa instead.');

            return self::FAILURE;
        }

        $email = (string) ($this->option('email') ?: $this->ask('Owner email', ''));
        $name = (string) ($this->option('name') ?: $this->ask('Owner display name', 'Zocial Owner'));
        $password = (string) ($this->option('password') ?: $this->secret('Initial password (min. 12 characters)'));
        $passwordConfirmation = $this->option('password') ? $password : $this->secret('Confirm password');

        if (! $this->isValidEmail($email)) {
            $this->components->error('That does not look like a valid email address.');

            return self::FAILURE;
        }

        // NIST SP 800-63B style: length is the primary rule; no forced
        // character classes. Blocked words and all-same passwords are rejected.
        $blocked = ['password', 'zocial', 'admin', 'owner', 'welcome', 'letmein', 'changeme'];
        $lower = mb_strtolower($password);
        $tooCommon = collect($blocked)->contains(fn (string $w) => str_contains($lower, $w));
        $allSame = count(array_unique(str_split($password))) === 1;

        if (mb_strlen($password) < 12 || $tooCommon || $allSame) {
            $this->components->error('Password must be at least 12 characters, not contain common words, and not be one repeated character.');

            return self::FAILURE;
        }

        if ($password !== $passwordConfirmation) {
            $this->components->error('Passwords do not match.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($email, $name, $password) {
            $owner = new OwnerAccount([
                'name' => $name,
                'email' => mb_strtolower($email),
                'password' => Hash::make($password),
            ]);
            $owner->id = 1; // CHECK (id = 1): exactly one owner row, by construction
            $owner->save();
        });

        AuditLogger::record('owner.provisioned', OwnerAccount::owner(), 'owner', 1, ['email' => mb_strtolower($email)]);

        if ($this->option('without-2fa')) {
            $this->line('No 2FA secret generated (--without-2fa). The owner can enroll later from the console.');

            return self::SUCCESS;
        }

        // Generate the TOTP secret now and leave it unconfirmed, so the very
        // first sign-in forces enrollment (secret + recovery codes are shown
        // once; the secret is encrypted at rest via the model cast).
        $service = app(TwoFactorService::class);
        $owner = OwnerAccount::owner();
        $owner->forceFill(['two_factor_secret' => $service->generateSecret()])->save();

        $this->components->info('Owner account provisioned: '.$email.' (TOTP secret generated, enrollment required on first sign-in).');
        $this->line('Secret (store in your password manager): '.$owner->two_factor_secret);
        $this->line('otpauth URI: '.$service->otpauthUri($owner, $owner->two_factor_secret));
        $this->line('The enrollment page will also show a QR code. Recovery codes are shown there once.');

        return self::SUCCESS;
    }

    private function isValidEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}
