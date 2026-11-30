<?php

declare(strict_types=1);

namespace App\Services\Eis;

use App\Data\Eis\ParsedContract;

/**
 * Закупка про увлажнение воздуха: увлажнители, пароувлажнители, адиабатические
 * системы, увлажнение в вентиляции — поставка, монтаж, обслуживание (решение 30.11.2026).
 * Медицинские «увлажнители кислорода» для ИВЛ и СИПАП, косметика и салфетки — не наше.
 */
class HumidificationClassifier
{
    private const OURS = '/увлажнени\w*\s+воздух|увлажнител|пароувлажн|адиабатическ|систем\w*\s+увлажнен|увлажнен\w*\s+(?:в\s+)?(?:систем|вентиляц|приточн)/u';

    private const NOT_OURS = '/кислород|\bивл\b|сипап|cpap|дыхательн|наркозн|респиратор|инкубатор|кувез|крем|салфет|косметич|почв|бетон/u';

    public function matches(ParsedContract $contract): bool
    {
        $texts = [mb_strtolower($contract->subject)];
        foreach ($contract->products as $product) {
            $texts[] = mb_strtolower($product->name);
        }
        $text = implode("\n", $texts);

        return preg_match(self::OURS, $text) === 1 && preg_match(self::NOT_OURS, $text) !== 1;
    }
}
