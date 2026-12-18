<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Короткое название закупки для письма победителю (решение владельца 18.12.2026):
 * полный предмет с адресом, индексом и «лотом» читается как рассылка робота.
 *
 * Убираем: адрес («по адресу: …» до «для нужд» или до конца), индекс, «(лот N)»,
 * «(среди СМП…)», «в 2026 году», «Электронный аукцион на …» в начале. Если осталось
 * длиннее MAX — обрезаем по границе слова и ставим «…». Незакрытые «ёлочки» закрываем.
 */
class SubjectShortener
{
    public const MAX = 110;

    private const ADDRESS = '/[,\s]*(?:расположенн\w*|находящ\w*)?\s*по\s+адрес(?:у|ам)\s*:?.*?(?=\s+для\s+нужд|$)/isu';

    private const TAILS = [
        '/\s*\((?:лот|лоты)\s*№?\s*\d+[^)]*\)/iu',
        '/\s*\(среди[^)]*\)/iu',
        '/\s+на\s+\d{4}\s+год\b/iu',
        '/\s+в\s+\d{4}\s+году\b/iu',
        '/\s*\b\d{6}\b,?/u',
    ];

    private const PREFIX = '/^(?:электронный\s+аукцион|аукцион\s+в\s+электронной\s+форме)(?:\s+среди\s+.*?)?\s+на\s+/iu';

    public function shorten(string $subject): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $subject) ?? $subject);

        $text = preg_replace(self::ADDRESS, '', $text) ?? $text;
        foreach (self::TAILS as $pattern) {
            $text = preg_replace($pattern, '', $text) ?? $text;
        }

        $withoutPrefix = preg_replace(self::PREFIX, '', $text) ?? $text;
        if ($withoutPrefix !== $text && $withoutPrefix !== '') {
            $text = mb_strtoupper(mb_substr($withoutPrefix, 0, 1)).mb_substr($withoutPrefix, 1);
        }

        $text = trim($text, " \t,.;:");

        if (mb_strlen($text) > self::MAX) {
            $cut = mb_substr($text, 0, self::MAX);
            $space = mb_strrpos($cut, ' ');
            $cut = rtrim($space !== false && $space > self::MAX / 2 ? mb_substr($cut, 0, $space) : $cut, ' ,.;:-—(«');
            // Не обрывать на союзе или предлоге: «…системы оповещения и…».
            $cut = preg_replace('/(?:\s+(?:и|или|а|в|во|на|по|для|с|со|к|о|об|от|из|при|за|под|над))+$/iu', '', $cut) ?? $cut;
            $text = rtrim($cut, ' ,.;:-—(«').'…';
        }

        return $this->closeQuotes($text === '' ? trim($subject) : $text);
    }

    private function closeQuotes(string $text): string
    {
        $open = mb_substr_count($text, '«') - mb_substr_count($text, '»');

        return $open > 0 ? $text.str_repeat('»', $open) : $text;
    }
}
