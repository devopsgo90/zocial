<?php

namespace App\Services\Moderation;

/**
 * Everything one moderation pass needs. Text and metadata are handled in the
 * request; media paths are resolved by the job/queue worker so no file bytes
 * cross the web process.
 *
 * @param  array<int, array{path: string, type: 'image'|'video'}>  $media
 */
final class ModerationInput
{
    /**
     * @param  array<int, array{path: string, type: 'image'|'video'}>  $media
     * @param  array<int, string>  $urls
     */
    public function __construct(
        public string $text = '',
        public array $media = [],
        public array $urls = [],
        public int $linkCount = 0,
        public int $mentionCount = 0,
        public bool $isDuplicate = false,
    ) {}

    public function hasMedia(): bool
    {
        return $this->media !== [];
    }

    public static function forText(string $text): self
    {
        return new self(text: $text);
    }

    /**
     * @param  array<int, array{path: string, type: 'image'|'video'}>  $media
     */
    public static function forContent(string $text, array $media): self
    {
        return new self(text: $text, media: $media);
    }
}
