<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\MaterialStore;
use App\Models\Material;
use App\Services\Estimates\NumberParser;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MaterialRequest extends FormRequest
{
    public const UNITS = ['м', 'шт', 'компл', 'упак'];

    public function authorize(): bool
    {
        $material = $this->route('material');

        return $material instanceof Material && ($this->user()?->can('update', $material) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $offers = [];
        foreach (MaterialStore::cases() as $store) {
            $offers[$store->value] = [
                'url' => trim((string) $this->input('offers.'.$store->value.'.url')),
                'pack' => preg_replace('/[\s\x{00A0}]+/u', '', (string) $this->input('offers.'.$store->value.'.pack')),
            ];
        }
        $this->merge([
            'manual_price_rubles' => preg_replace('/[\s\x{00A0}]+/u', '', (string) $this->input('manual_price_rubles')),
            'offers' => $offers,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['required', Rule::in(self::UNITS)],
            'manual_price_rubles' => ['nullable', 'regex:/^\d{1,9}([.,]\d{1,2})?$/'],
        ];
        foreach (MaterialStore::cases() as $store) {
            $rules['offers.'.$store->value.'.url'] = ['nullable', 'string', 'max:500', 'url:https', $this->storeHost($store)];
            // Сколько единиц в упаковке: 100 (бухта 100 м), 1, 0,5. Пусто — 1.
            $rules['offers.'.$store->value.'.pack'] = ['nullable', 'regex:/^\d{1,6}([.,]\d{1,3})?$/', 'not_regex:/^0+([.,]0+)?$/'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = ['manual_price_rubles.regex' => 'Цена — число рублей, например 330 или 329,90.'];
        foreach (MaterialStore::cases() as $store) {
            $messages['offers.'.$store->value.'.url.url'] = $store->label().': ссылка должна начинаться с https://.';
            $messages['offers.'.$store->value.'.pack.regex'] = $store->label().': в упаковке — число, например 100 или 0,5.';
            $messages['offers.'.$store->value.'.pack.not_regex'] = $store->label().': в упаковке не может быть 0.';
        }

        return $messages;
    }

    /** @return array{name: string, unit: string, manual_price_kopecks: int|null} */
    public function materialAttributes(NumberParser $numbers): array
    {
        $price = (string) $this->input('manual_price_rubles');

        return [
            'name' => trim($this->string('name')->toString()),
            'unit' => $this->string('unit')->toString(),
            'manual_price_kopecks' => $price === '' ? null : $numbers->toKopecks($price),
        ];
    }

    /**
     * Ссылки по магазинам; пустая ссылка — убрать магазин у материала.
     *
     * @return array<string, array{url: string, pack_milli: int}>
     */
    public function offers(NumberParser $numbers): array
    {
        $result = [];
        foreach (MaterialStore::cases() as $store) {
            $pack = (string) $this->input('offers.'.$store->value.'.pack');
            $result[$store->value] = [
                'url' => (string) $this->input('offers.'.$store->value.'.url'),
                'pack_milli' => $pack === '' ? 1000 : ($numbers->toMilli($pack) ?? 1000),
            ];
        }

        return $result;
    }

    private function storeHost(MaterialStore $store): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($store): void {
            if (is_string($value) && $value !== '' && ! $store->owns($value)) {
                $fail($store->label().': ссылка должна вести на '.$store->host().'.');
            }
        };
    }
}
