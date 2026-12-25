<?php

namespace App\Http\Requests\Admin;

use App\Enums\AdFormat;
use App\Enums\AdPlacement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates advertisement creation/updating (TASK-238).
 *
 * Dates are validated as dates with a conditional end >= start check; the
 * destination must be an http/https URL (no open-redirect schemes); media is
 * required on create and optional on update (replacing it is explicit).
 */
class AdvertisementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function preparesForValidation(): void
    {
        $this->merge([
            'description' => $this->input('description') === '' ? null : $this->input('description'),
            'ends_at' => $this->input('ends_at') === '' ? null : $this->input('ends_at'),
        ]);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'format' => ['required', Rule::enum(AdFormat::class)],
            'placement' => ['required', Rule::enum(AdPlacement::class)],
            'media' => [
                $this->route('advertisement') ? 'nullable' : 'required',
                'file',
                'mimes:jpg,jpeg,png,webp,mp4,webm',
                'max:51200',
            ],
            'destination_url' => ['required', 'url', 'regex:/^https?:\/\//i'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $startsAt = $this->input('starts_at');
            $endsAt = $this->input('ends_at');

            if (! $startsAt || ! $endsAt) {
                return;
            }

            $start = \Illuminate\Support\Carbon::parse($startsAt);
            $end = \Illuminate\Support\Carbon::parse($endsAt);

            if ($end->lt($start)) {
                $validator->errors()->add('ends_at', 'The end date must be on or after the start date.');
            }
        });
    }
}