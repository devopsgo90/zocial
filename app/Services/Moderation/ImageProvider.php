<?php

namespace App\Services\Moderation;

use App\Services\Moderation\Contracts\ModerationProvider;

/**
 * Local image classification.
 *
 * Owner policy (2026-12-25): content is auto-published unless it hits a
 * SENSITIVE category (sexual, gambling, violence, hate, …). Without a real
 * classifier this provider contributes NO scores — media passes on text
 * rules alone; it must not invent a manual_review hold. The strict
 * "hold all media" behaviour is an explicit owner toggle enforced by the
 * decision layer (ModerationPipeline::decide hold_all_media).
 *
 * To enable a real model: set admin.moderation.image_model_path and
 * implement score() behind the same contract; an existing path without a
 * working runtime throws, which the pipeline turns into a flagged error —
 * never into an approval.
 */
final class ImageProvider implements ModerationProvider
{
    public function name(): string
    {
        return 'local-image';
    }

    /** True only when a model file is actually configured and readable. */
    public static function classifierActive(): bool
    {
        $model = (string) config('admin.moderation.image_model_path', '');

        return $model !== '' && is_file($model);
    }

    public function supports(ModerationInput $input): bool
    {
        foreach ($input->media as $media) {
            if ($media['type'] === 'image') {
                return true;
            }
        }

        return false;
    }

    public function analyze(ModerationInput $input, ModerationSettings $settings): ModerationResult
    {
        $images = array_values(array_filter($input->media, fn (array $m): bool => $m['type'] === 'image'));

        if ($images === []) {
            return new ModerationResult([], $this->name());
        }

        $model = (string) config('admin.moderation.image_model_path', '');

        if ($model === '' || ! is_file($model)) {
            // No classifier: no media opinion at all. Auto-publish stands.
            return new ModerationResult([], $this->name());
        }

        $scores = [];

        foreach ($images as $image) {
            $score = $this->score($image['path'], $model);

            if ($score > 0.0) {
                $scores[Category::Nudity->value] = max($scores[Category::Nudity->value] ?? 0.0, $score);
            }
        }

        return new ModerationResult($scores, $this->name());
    }

    /**
     * @throws \RuntimeException when a model is configured but unusable.
     *                           Fail closed: an unknown score must not pass.
     */
    private function score(string $path, string $model): float
    {
        $runtime = (string) config('admin.moderation.image_runtime', '');

        if ($runtime === '') {
            throw new \RuntimeException('ONNX runtime is not configured; refusing to classify image.');
        }

        throw new \RuntimeException('Image classifier runtime is not implemented; refusing to classify.');
    }
}
