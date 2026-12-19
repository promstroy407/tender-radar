<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Data\PartnerChange;
use App\Models\Partner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/** Напоминание и заметка в карточке партнёра. */
class PartnerUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $partner = $this->route('partner');

        return $partner instanceof Partner && ($this->user()?->can('update', $partner) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $note = $this->input('note');
        $this->merge(['note' => is_string($note) && trim($note) !== '' ? trim($note) : null]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'remind_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before:2100-01-01'],
            'note' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function toChange(): PartnerChange
    {
        $remindOn = $this->validated('remind_on');
        $note = $this->validated('note');

        return new PartnerChange(
            remindOn: is_string($remindOn) ? Carbon::createFromFormat('Y-m-d', $remindOn)?->startOfDay() : null,
            note: is_string($note) ? $note : null,
        );
    }
}
