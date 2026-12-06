<?php

declare(strict_types=1);

namespace App\Services\Design\Calculation;

/** Рассчитанная группа щита: нагрузка, аппарат, кабель, длина и потеря напряжения. */
final readonly class GroupResult
{
    /**
     * @param  array<string, int>  $devices  подпись вида устройства => сколько
     * @param  list<string>  $warnings
     * @param  array<int, list<list<array{0: int, 1: int}>>>  $routes  трасса по этажам: id этажа => линии (ломаные от щита, стояка или устройства группы), пиксели плана
     * @param  list<int>  $manualRouteFloors  этажи, где трассу провели вручную
     */
    public function __construct(
        public int $number,
        public string $title,
        public GroupKind $kind,
        public bool $auto,
        public array $devices,
        public float $powerKw,
        public float $currentA,
        public bool $threePhase,
        public string $breaker,
        public int $breakerA,
        public float $sectionMm2,
        public string $cable,
        public float $lengthM,
        public float $hiddenLengthM,
        public float $dropPercent,
        public float $totalDropPercent,
        public ?string $phase,
        public array $warnings,
        public array $routes = [],
        public array $manualRouteFloors = [],
    ) {}

    public function withPhase(string $phase): self
    {
        return new self(
            $this->number, $this->title, $this->kind, $this->auto, $this->devices, $this->powerKw, $this->currentA,
            $this->threePhase, $this->breaker, $this->breakerA, $this->sectionMm2, $this->cable, $this->lengthM,
            $this->hiddenLengthM, $this->dropPercent, $this->totalDropPercent, $phase, $this->warnings, $this->routes, $this->manualRouteFloors,
        );
    }

    public function ok(): bool
    {
        return $this->warnings === [];
    }

    /** Сколько модулей DIN-рейки занимает аппарат группы. */
    public function modules(): int
    {
        if ($this->threePhase) {
            return $this->kind->needsRcd() ? 4 : 3;
        }

        return $this->kind->needsRcd() ? 2 : 1;
    }
}
