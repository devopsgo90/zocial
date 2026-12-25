<?php

namespace App\Services\Moderation\Contracts;

use App\Services\Moderation\ModerationInput;
use App\Services\Moderation\ModerationResult;
use App\Services\Moderation\ModerationSettings;

interface ModerationProvider
{
    public function name(): string;

    /** Whether this provider can contribute to this input at all. */
    public function supports(ModerationInput $input): bool;

    /**
     * @throws \Throwable when the provider cannot run; the pipeline converts
     *                    that into a failed result (fail closed).
     */
    public function analyze(ModerationInput $input, ModerationSettings $settings): ModerationResult;
}
