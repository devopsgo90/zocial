<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PostMediumResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'url' => route('media.show', $this->file_path),
            'thumb_url' => $this->thumbnail_path ? route('media.show', $this->thumbnail_path) : null,
            // TASK-157: {width: url} map for <img srcSet> (photos only).
            'variants' => collect($this->file_type === 'photo' ? (array) $this->variants : [])
                ->mapWithKeys(fn (?string $path, string $w) => $path ? [$w => route('media.show', $path)] : [])
                ->all(),
            'type' => $this->file_type,
            'width' => $this->width,
            'height' => $this->height,
            'duration_seconds' => $this->duration_seconds,
        ];
    }
}
