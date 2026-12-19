<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\PartnerStatus;
use App\Models\Partner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Смена этапа кнопкой в карточке партнёра. */
class PartnerStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $partner = $this->route('partner');

        return $partner instanceof Partner && ($this->user()?->can('update', $partner) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(PartnerStatus::class)],
        ];
    }

    public function status(): PartnerStatus
    {
        return $this->enum('status', PartnerStatus::class) ?? PartnerStatus::New;
    }
}
