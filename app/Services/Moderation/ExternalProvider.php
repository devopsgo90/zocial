<?php

namespace App\Services\Moderation;

use App\Services\Moderation\Contracts\ModerationProvider;

/**
 * External moderation adapter (D5: built, not connected).
 *
 * Off by default and unusable without an owner-entered key plus an endpoint.
 * While disabled it returns an empty result without making any outbound call;
 * when enabled without a key the settings loader downgrades it to 'none'. If
 * it is enabled with a key but no endpoint, it throws so the item is flagged
 * rather than silently approved.
 */
final class ExternalProvider implements ModerationProvider
{
    public function name(): string
    {
        return 'external';
    }

    public function supports(ModerationInput $input): bool
    {
        return trim($input->text) !== '' || $input->hasMedia();
    }

    public function analyze(ModerationInput $input, ModerationSettings $settings): ModerationResult
    {
        if ($settings->externalProvider !== 'enabled' || $settings->externalApiKey === null) {
            return new ModerationResult([], $this->name());
        }

        $endpoint = (string) config('services.moderation_external.url', '');

        if ($endpoint === '') {
            throw new \RuntimeException('External moderation is enabled but no endpoint is configured.');
        }

        // The provider is not connected (D5). Do not invent an API contract:
        // fail closed and tell the owner exactly what is missing.
        throw new \RuntimeException('External moderation provider is not connected.');
    }
}
