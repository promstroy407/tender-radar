<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\MountingMethod;
use App\Enums\ObjectType;
use App\Enums\StoveType;
use App\Enums\SupplyPhases;
use App\Models\DesignProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Новый проект: название, заказчик и четыре главных вопроса об объекте. */
class DesignProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', DesignProject::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'customer' => ['nullable', 'string', 'max:255'],
            'object_type' => ['required', Rule::enum(ObjectType::class)],
            'mounting' => ['required', Rule::enum(MountingMethod::class)],
            'stove' => ['required', Rule::enum(StoveType::class)],
            'phases' => ['required', 'integer', Rule::enum(SupplyPhases::class)],
            // Разрешённая мощность, кВт с одним знаком: 1–150 кВт для частного сектора.
            'allowed_power_kw' => ['required', 'numeric', 'min:1', 'max:150', 'decimal:0,1'],
            'low_current' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Назовите проект — например, «Дом Иванова, Семёновка».',
            'allowed_power_kw.required' => 'Укажите разрешённую мощность из договора с сетевой организацией.',
            'allowed_power_kw.max' => 'Больше 150 кВт — это уже не частный дом, раздел пока не для таких объектов.',
        ];
    }

    /**
     * @return array{name: string, customer: string|null, object_type: ObjectType, mounting: MountingMethod, stove: StoveType, phases: SupplyPhases, allowed_power_w: int, low_current: bool}
     */
    public function projectData(): array
    {
        $customer = trim((string) $this->validated('customer'));

        return [
            'name' => trim((string) $this->validated('name')),
            'customer' => $customer === '' ? null : $customer,
            'object_type' => ObjectType::from((string) $this->validated('object_type')),
            'mounting' => MountingMethod::from((string) $this->validated('mounting')),
            'stove' => StoveType::from((string) $this->validated('stove')),
            'phases' => SupplyPhases::from((int) $this->validated('phases')),
            // кВт → Вт без float: десятые доли через строку.
            'allowed_power_w' => $this->kilowattsToWatts((string) $this->validated('allowed_power_kw')),
            'low_current' => $this->boolean('low_current'),
        ];
    }

    private function kilowattsToWatts(string $kw): int
    {
        $parts = explode('.', str_replace(',', '.', $kw), 2);

        return (int) $parts[0] * 1000 + (int) str_pad(substr($parts[1] ?? '0', 0, 1), 1, '0') * 100;
    }
}
