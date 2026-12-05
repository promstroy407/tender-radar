<?php

declare(strict_types=1);

namespace App\Services\Design\Calculation;

/**
 * Итог расчёта проекта: ввод, группы, фазы, щит и ведомости работ и материалов.
 * Ничего не хранится — считается заново по расстановке при каждом открытии.
 */
final readonly class ProjectCalculation
{
    /**
     * @param  list<GroupResult>  $groups
     * @param  array<string, float>  $phaseLoadsKw  L1/L2/L3 => кВт (только для трёхфазного ввода)
     * @param  list<WorkLine>  $works
     * @param  list<MaterialLine>  $materials  без светильников — их выбирает заказчик
     * @param  list<string>  $problems  что мешает расчёту (нет щита, нет масштаба…)
     * @param  list<string>  $assumptions  принятые допущения — показываем рядом с итогом
     * @param  string  $panelSizeLabel  «24 модуля», «36 модулей» — для текстов
     */
    public function __construct(
        public float $installedKw,
        public float $designKw,
        public float $designCos,
        public string $designNorm,
        public float $designCurrentA,
        public float $allowedKw,
        public string $inputBreaker,
        public int $inputBreakerA,
        public string $inputCable,
        public float $inputDropPercent,
        public array $groups,
        public array $phaseLoadsKw,
        public int $panelModules,
        public int $panelSize,
        public string $panelSizeLabel,
        public array $works,
        public array $materials,
        public array $problems,
        public array $assumptions,
    ) {}

    public function hasProblems(): bool
    {
        return $this->problems !== [];
    }

    /** Есть ли красные строки: группы с предупреждениями или расчётная мощность выше разрешённой. */
    public function hasWarnings(): bool
    {
        foreach ($this->groups as $group) {
            if (! $group->ok()) {
                return true;
            }
        }

        return $this->designKw > $this->allowedKw;
    }
}
