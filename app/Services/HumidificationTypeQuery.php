<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\HumidificationType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Отбор закупок по увлажнению по типу — по словам предмета, как HumidificationType::detect():
 * обслуживание раньше монтажа, поставка — всё остальное. Общий для контрактов и извещений.
 */
class HumidificationTypeQuery
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public function apply(Builder $query, HumidificationType $type, string $column = 'subject'): void
    {
        $service = HumidificationType::SERVICE_WORDS;
        $install = HumidificationType::INSTALL_WORDS;

        if ($type === HumidificationType::Service) {
            $this->any($query, $column, $service);

            return;
        }

        foreach ($service as $word) {
            $query->where($column, 'not ilike', '%'.$word.'%');
        }

        if ($type === HumidificationType::Install) {
            $this->any($query, $column, $install);

            return;
        }

        foreach ($install as $word) {
            $query->where($column, 'not ilike', '%'.$word.'%');
        }
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $words
     */
    private function any(Builder $query, string $column, array $words): void
    {
        $query->where(function (Builder $any) use ($column, $words): void {
            foreach ($words as $word) {
                $any->orWhere($column, 'ilike', '%'.$word.'%');
            }
        });
    }
}
