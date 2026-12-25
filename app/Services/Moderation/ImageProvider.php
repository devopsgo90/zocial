<?php

namespace App\Services\Moderation;

use App\Services\Moderation\Contracts\ModerationProvider;

/**
 * Local image classification.
 *
 * Spike status (TASK-226): no ONNX runtime and no NSFW model are deployed on
 * this host, and the 512 MB unit is already carrying Wazuh's JVM. Rather than
 * ship a classifier that guesses, the provider holds every image for owner
 * review (manual_review, score 1). That is decision D4(c) and is fail closed.
 *
 * To enable a real model later: set admin.moderation.image_model_path and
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
            return new ModerationResult(
                [Category::ManualReview->value => 1.0],
                $this->name(),
            );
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
