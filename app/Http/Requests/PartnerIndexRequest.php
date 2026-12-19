<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\PartnerKind;
use App\Enums\PartnerStatus;
use App\Models\Partner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PartnerIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Partner::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(PartnerStatus::class)],
            'kind' => ['sometimes', 'nullable', Rule::enum(PartnerKind::class)],
            'region' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    public function status(): PartnerStatus
    {
        return $this->enum('status', PartnerStatus::class) ?? PartnerStatus::New;
    }

    public function kind(): ?PartnerKind
    {
        return $this->enum('kind', PartnerKind::class);
    }

    public function region(): ?string
    {
        $region = $this->validated('region');

        return is_string($region) && $region !== '' ? $region : null;
    }
}
