<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Data\PurchaseNoticeSearch;
use App\Enums\HumidificationType;
use App\Enums\NoticeStatus;
use App\Models\PurchaseNotice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PurchaseNoticeIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', PurchaseNotice::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(NoticeStatus::class)],
            'hum' => ['sometimes', 'nullable', Rule::enum(HumidificationType::class)],
            'region' => ['sometimes', 'nullable', 'string', 'size:2', Rule::exists('regions', 'code')],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function toSearch(): PurchaseNoticeSearch
    {
        $region = $this->validated('region');

        return new PurchaseNoticeSearch(
            status: $this->enum('status', NoticeStatus::class) ?? NoticeStatus::Open,
            humidificationType: $this->enum('hum', HumidificationType::class),
            regionCode: is_string($region) && $region !== '' ? $region : null,
        );
    }
}
