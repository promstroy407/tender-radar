<?php

declare(strict_types=1);

namespace App\Services\Eis;

use DOMDocument;
use DOMNode;
use DOMNodeList;
use DOMXPath;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Общие помощники разбора XML ЕИС: загрузка без сети и без шума libxml, выборка по
 * local-name() (пространства имён у ЕИС меняются от версии к версии), даты, ИНН.
 */
class EisXml
{
    /** null — не XML. */
    public function load(string $xml): ?DOMXPath
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $xml !== '' && $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded ? new DOMXPath($doc) : null;
    }

    public function node(DOMXPath $xpath, string $query, ?DOMNode $context = null): ?DOMNode
    {
        $list = $xpath->query($query, $context);
        $node = $list instanceof DOMNodeList ? $list->item(0) : null;

        return $node instanceof DOMNode ? $node : null;
    }

    /**
     * @return list<DOMNode>
     */
    public function nodes(DOMXPath $xpath, string $query, ?DOMNode $context = null): array
    {
        $list = $xpath->query($query, $context);
        $nodes = [];
        if ($list instanceof DOMNodeList) {
            foreach ($list as $node) {
                if ($node instanceof DOMNode) {
                    $nodes[] = $node;
                }
            }
        }

        return $nodes;
    }

    /** Текст первого найденного узла, пробелы схлопнуты; пустой — null. */
    public function first(DOMXPath $xpath, string $query, ?DOMNode $context = null): ?string
    {
        $node = $this->node($xpath, $query, $context);

        return $node !== null ? $this->text($node) : null;
    }

    public function text(DOMNode $node): ?string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');

        return $value === '' ? null : $value;
    }

    /**
     * Момент времени в часовом поясе приложения: при записи в базу смещение не сохраняется.
     * Без смещения в строке («2026-12-24T08:00:00», как в 223-ФЗ) время считается
     * по $zoneWithoutOffset. Мусор — null.
     */
    public function date(?string $value, string $zoneWithoutOffset = 'Europe/Moscow'): ?Carbon
    {
        if ($value === null) {
            return null;
        }

        try {
            return Carbon::parse($value, $zoneWithoutOffset)->setTimezone(date_default_timezone_get());
        } catch (Throwable) {
            return null;
        }
    }

    public function inn(?string $value): ?string
    {
        return $value !== null && preg_match('/^\d{10}(\d{2})?$/', $value) === 1 ? $value : null;
    }
}
