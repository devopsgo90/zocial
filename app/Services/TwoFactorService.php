<?php

namespace App\Services;

use App\Models\OwnerAccount;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

/**
 * ADM-04: TOTP two-factor engine for the owner account.
 *
 * The Eloquent cast encrypts two_factor_secret (and the JSON recovery-code
 * hashes) at rest, so this service only deals with plaintext in memory.
 * Recovery codes are stored bcrypt-hashed and consumed single-use
 * (OwnerAccount::useRecoveryCode).
 */
class TwoFactorService
{
    public const RECOVERY_CODE_COUNT = 8;

    /** No ambiguous glyphs (0/o/1/l/i) so codes can be read off a screen. */
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    private Google2FA $google2fa;

    public function __construct()
    {
        $this->google2fa = new Google2FA;
    }

    /** Base32 TOTP secret (~160 bits). Stored encrypted by the model cast. */
    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey();
    }

    /** otpauth:// URI the enrollment QR encodes. */
    public function otpauthUri(OwnerAccount $owner, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl((string) config('app.name'), $owner->email, $secret);
    }

    /** SVG QR rendered to a data URI (no external JS/image service). */
    public function qrDataUri(string $otpauthUri): string
    {
        $renderer = new ImageRenderer(new RendererStyle(360), new SvgImageBackEnd());
        $qrCode = Encoder::encode($otpauthUri, ErrorCorrectionLevel::M());

        return 'data:image/svg+xml;base64,'.base64_encode($renderer->render($qrCode));
    }

    /**
     * Verify a TOTP code with a ±1 interval window (30 s clock skew tolerance).
     */
    public function verifyCode(string $secret, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        return $this->google2fa->verifyKey($secret, $code, 1);
    }

    /** @return string[] plaintext recovery codes (shown exactly once) */
    public function generateRecoveryCodes(): array
    {
        $codes = [];

        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $codes[] = implode('-', str_split($this->randomCode(12), 4));
        }

        return $codes;
    }

    /** @return string[] bcrypt hashes — what gets persisted */
    public function hashRecoveryCodes(array $plainCodes): array
    {
        return array_map(fn (string $code) => Hash::make($code), array_values($plainCodes));
    }

    public function storeRecoveryCodes(OwnerAccount $owner, array $hashedCodes): void
    {
        $owner->forceFill(['two_factor_recovery_codes' => array_values($hashedCodes)])->save();
    }

    /** Single-use: the matched code is removed from the stored hashes. */
    public function verifyRecoveryCode(OwnerAccount $owner, string $code): bool
    {
        return $owner->useRecoveryCode(trim($code));
    }

    private function randomCode(int $length): string
    {
        $alphabet = self::ALPHABET;
        $max = strlen($alphabet) - 1;

        return implode('', array_map(fn () => $alphabet[random_int(0, $max)], range(1, $length)));
    }
}
