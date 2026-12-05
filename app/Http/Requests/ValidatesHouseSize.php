<?php

declare(strict_types=1);

namespace App\Http\Requests;

/** Длина и ширина дома в мм: общие правила для рамки на плане и этажа без плана. */
trait ValidatesHouseSize
{
    /**
     * @return array<string, list<string>>
     */
    protected function houseSizeRules(): array
    {
        return [
            'length_mm' => ['required', 'integer', 'min:1000', 'max:100000'],
            'width_mm' => ['required', 'integer', 'min:1000', 'max:100000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function houseSizeMessages(): array
    {
        return [
            'length_mm.required' => 'Впишите длину дома в мм.',
            'width_mm.required' => 'Впишите ширину дома в мм.',
            'length_mm.min' => 'Длина — в миллиметрах, от 1000 (1 м). Например, 10250.',
            'width_mm.min' => 'Ширина — в миллиметрах, от 1000 (1 м). Например, 7740.',
            'length_mm.max' => 'Длина — не больше 100 000 мм (100 м).',
            'width_mm.max' => 'Ширина — не больше 100 000 мм (100 м).',
            'length_mm.integer' => 'Длина — целое число миллиметров.',
            'width_mm.integer' => 'Ширина — целое число миллиметров.',
        ];
    }

    public function lengthMm(): int
    {
        return (int) $this->validated('length_mm');
    }

    public function widthMm(): int
    {
        return (int) $this->validated('width_mm');
    }
}
