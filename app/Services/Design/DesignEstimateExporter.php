<?php

declare(strict_types=1);

namespace App\Services\Design;

use App\Models\DesignProject;
use App\Models\Estimate;
use App\Models\User;
use App\Services\Design\Calculation\ProjectCalculation;
use App\Services\Estimates\EstimateService;
use Illuminate\Database\ConnectionInterface;

/**
 * Передаёт ведомость объёмов проекта в «Калькулятор»: новый расчёт, строки
 * работ сами находят цены в прайсе по ключевым словам (как ручные строки).
 */
class DesignEstimateExporter
{
    /** Регион ставок ГЭСН по умолчанию — Марий Эл; в калькуляторе его можно сменить. */
    private const REGION = '12';

    public function __construct(
        private readonly EstimateService $estimates,
        private readonly ConnectionInterface $db,
    ) {}

    public function export(DesignProject $project, ProjectCalculation $calculation, User $user): Estimate
    {
        $estimate = $this->db->transaction(function () use ($project, $calculation, $user): Estimate {
            $estimate = $this->estimates->createCalculation('Проект: '.$project->name, self::REGION, $user);
            foreach ($calculation->works as $line) {
                $this->estimates->addManualLine($estimate, $line->name, $line->unit, $line->quantityMilli, null);
            }
            $project->update(['estimate_id' => $estimate->id]);

            return $estimate;
        });
        if (! $estimate instanceof Estimate) {
            throw new \LogicException('Расчёт калькулятора не создан.');
        }

        return $estimate;
    }
}
