<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Data\Eis\ParsedContract;
use App\Enums\HumidificationType;
use App\Services\Eis\HumidificationClassifier;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HumidificationClassifierTest extends TestCase
{
    /**
     * @return array<string, array{string, bool, HumidificationType}>
     */
    public static function subjects(): array
    {
        return [
            'поставка увлажнителей' => ['Поставка увлажнителей воздуха для детского сада', true, HumidificationType::Supply],
            'то пароувлажнителей' => ['Техническое обслуживание паровых пароувлажнителей Carel', true, HumidificationType::Service],
            'адиабатика' => ['Ремонт адиабатической системы увлажнения музея', true, HumidificationType::Service],
            'монтаж в вентиляции' => ['Монтаж системы увлажнения воздуха в приточной вентиляции', true, HumidificationType::Install],
            'медицинский кислород' => ['Поставка увлажнителей кислорода медицинских', false, HumidificationType::Supply],
            'для ИВЛ' => ['Поставка увлажнителя дыхательной смеси для аппарата ИВЛ', false, HumidificationType::Supply],
            'крем' => ['Поставка крема увлажняющего', false, HumidificationType::Supply],
            'электромонтаж' => ['Выполнение работ по замене электропроводки', false, HumidificationType::Supply],
        ];
    }

    #[DataProvider('subjects')]
    public function test_humidification_is_recognised_and_typed(string $subject, bool $ours, HumidificationType $type): void
    {
        $contract = new ParsedContract('1', null, $subject, 'Заказчик', null, 100_000, Carbon::parse('2026-11-20'), null, null, []);

        $this->assertSame($ours, (new HumidificationClassifier)->matches($contract));
        $this->assertSame($type, HumidificationType::detect($subject));
    }
}
