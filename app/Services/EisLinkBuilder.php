<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ProcurementLaw;

/**
 * Ссылка на контракт в ЕИС. Вычисляется из номера реестровой записи и закона,
 * поэтому в базе не хранится.
 */
class EisLinkBuilder
{
    private const BASE = 'https://zakupki.gov.ru/epz';

    public function contractUrl(ProcurementLaw $law, string $registryNumber): string
    {
        $section = match ($law) {
            ProcurementLaw::Fz44 => 'contract',
            ProcurementLaw::Fz223 => 'contractfz223',
        };

        return self::BASE.'/'.$section.'/search/results.html?'.http_build_query([
            'searchString' => $registryNumber,
        ]);
    }

    /** Закупка (извещение) 44-ФЗ в ЕИС — поиском по номеру: адрес карточки зависит от способа. */
    public function noticeUrl(string $purchaseNumber): string
    {
        return self::BASE.'/order/extendedsearch/results.html?'.http_build_query([
            'searchString' => $purchaseNumber,
        ]);
    }
}
