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
            // Переносные бытовые — не наше: заказчик продаёт системы (решение 01.12.2026).
            'бытовые увлажнители' => ['Поставка увлажнителей воздуха для детского сада', false, HumidificationType::Supply],
            'форсуночная система' => ['Поставка форсуночной системы увлажнения высокого давления', true, HumidificationType::Supply],
            'марка' => ['Поставка пароувлажнителей Condair для бассейна', true, HumidificationType::Supply],
            'туман' => ['Техническое обслуживание системы туманообразования', true, HumidificationType::Service],
            'больница — вентиляция' => ['Монтаж системы увлажнения в медицинском центре', true, HumidificationType::Install],
            'то пароувлажнителей' => ['Техническое обслуживание паровых пароувлажнителей Carel', true, HumidificationType::Service],
            'адиабатика' => ['Ремонт адиабатической системы увлажнения музея', true, HumidificationType::Service],
            'монтаж в вентиляции' => ['Монтаж системы увлажнения воздуха в приточной вентиляции', true, HumidificationType::Install],
            'медицинский кислород' => ['Поставка увлажнителей кислорода медицинских', false, HumidificationType::Supply],
            'для ИВЛ' => ['Поставка увлажнителя дыхательной смеси для аппарата ИВЛ', false, HumidificationType::Supply],
            'крем' => ['Поставка крема увлажняющего', false, HumidificationType::Supply],
            'линия вдоха' => ['Поставка медицинских изделий (Камера увлажнения воздуха для линии вдоха)', false, HumidificationType::Supply],
            'аппарат ИВЛ' => ['Аппарат искусственной вентиляции легких педиатрический с увлажнителем', false, HumidificationType::Supply],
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

    /**
     * Сборные поставки: увлажнитель одной строкой — не наше; позиция «система» в закупке
     * вентиляции — наше. Примеры — из сбора 01.12.2026.
     */
    public function test_item_names_count_only_for_climate_subjects(): void
    {
        $classifier = new HumidificationClassifier;

        $this->assertFalse($classifier->matchesText('Поставка подарочной продукции для реализации мероприятий', ['Увлажнитель воздуха']));
        $this->assertFalse($classifier->matchesText('Поставка товаров', ['Увлажнитель воздуха ультразвуковой']));
        $this->assertFalse($classifier->matchesText('Расходные материалы для отделения кардиохирургии', ['Камера увлажнения']));
        $this->assertTrue($classifier->matchesText('Поставка оборудования для систем вентиляции', ['Пароувлажнитель Condair RS 10']));
        $this->assertFalse($classifier->matchesText('Поставка оборудования для систем вентиляции', ['Увлажнитель воздуха настольный']));
    }
}
