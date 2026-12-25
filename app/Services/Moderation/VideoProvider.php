<?php

namespace App\Services\Moderation;

use App\Services\Moderation\Contracts\ModerationProvider;

/**
 * Video moderation: extract capped frames, run the image classifier on each,
 * and keep the highest score. Temp frames are removed in every path. An
 * unreadable video throws → flagged (fail closed); video audio is not
 * analyzed (plan B.5 honest limits).
 */
final class VideoProvider implements ModerationProvider
{
    public function __construct(
        private readonly ImageProvider $images,
        private readonly VideoFrameSampler $sampler,
    ) {}

    public function name(): string
    {
        return 'local-video';
    }

    public function supports(ModerationInput $input): bool
    {
        foreach ($input->media as $media) {
            if ($media['type'] === 'video') {
                return true;
            }
        }

        return false;
    }

    public function analyze(ModerationInput $input, ModerationSettings $settings): ModerationResult
    {
        $videos = array_values(array_filter($input->media, fn (array $m): bool => $m['type'] === 'video'));

        if ($videos === []) {
            return new ModerationResult([], $this->name());
        }

        $scores = [];

        foreach ($videos as $video) {
            $frames = $this->sampler->frames(
                $video['path'],
                $settings->videoFrameInterval,
                $settings->videoMaxFrames,
            );

            try {
                foreach ($frames as $frame) {
                    $result = $this->images->analyze(
                        new ModerationInput(media: [['path' => $frame, 'type' => 'image']]),
                        $settings,
                    );

                    if ($result->failed) {
                        throw new \RuntimeException('Frame classification failed: '.$result->error);
                    }

                    foreach ($result->scores as $category => $score) {
                        $scores[$category] = max($scores[$category] ?? 0.0, (float) $score);
                    }
                }
            } finally {
                $this->sampler->cleanup($frames);
            }
        }

        return new ModerationResult($scores, $this->name());
    }
}
