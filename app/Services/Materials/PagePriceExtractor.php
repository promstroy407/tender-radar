<?php

declare(strict_types=1);

namespace App\Services\Materials;

use App\Services\Estimates\NumberParser;

/**
 * Цена товара со страницы магазина. Берём только машинную разметку для поисковиков —
 * она устойчивее вёрстки: JSON-LD (schema.org Offer), затем itemprop="price",
 * затем Open Graph product:price:amount.
 */
class PagePriceExtractor
{
    public function __construct(private readonly NumberParser $numbers) {}

    /** Цена в копейках; null — на странице её нет. */
    public function extract(string $html): ?int
    {
        return $this->fromJsonLd($html) ?? $this->fromMeta($html);
    }

    private function fromJsonLd(string $html): ?int
    {
        if (preg_match_all('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $blocks) === false) {
            return null;
        }

        foreach ($blocks[1] as $json) {
            $data = json_decode(html_entity_decode(trim($json)), true);
            if (is_array($data)) {
                $price = $this->offerPrice($data);
                if ($price !== null) {
                    return $price;
                }
            }
        }

        return null;
    }

    /**
     * Ищет в дереве JSON-LD предложение (Offer/AggregateOffer) с ценой в рублях.
     *
     * @param  array<mixed>  $node
     */
    private function offerPrice(array $node): ?int
    {
        $type = $node['@type'] ?? null;
        $isOffer = in_array($type, ['Offer', 'AggregateOffer'], true);
        $currency = $node['priceCurrency'] ?? 'RUB';
        if ($isOffer && in_array($currency, ['RUB', 'RUR'], true)) {
            foreach (['price', 'lowPrice'] as $key) {
                $price = $this->kopecks($node[$key] ?? null);
                if ($price !== null) {
                    return $price;
                }
            }
        }

        foreach ($node as $child) {
            if (is_array($child)) {
                $price = $this->offerPrice($child);
                if ($price !== null) {
                    return $price;
                }
            }
        }

        return null;
    }

    private function fromMeta(string $html): ?int
    {
        $patterns = [
            '#<meta[^>]+itemprop=["\']price["\'][^>]+content=["\']([^"\']+)["\']#i',
            '#<meta[^>]+content=["\']([^"\']+)["\'][^>]+itemprop=["\']price["\']#i',
            '#<meta[^>]+property=["\']product:price:amount["\'][^>]+content=["\']([^"\']+)["\']#i',
            '#<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']product:price:amount["\']#i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $html, $match) === 1) {
                $price = $this->kopecks($match[1]);
                if ($price !== null) {
                    return $price;
                }
            }
        }

        return null;
    }

    private function kopecks(mixed $value): ?int
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }
        $kopecks = $this->numbers->toKopecks($value);

        // Ноль и пустышки («от 0 рублей») — это не цена.
        return $kopecks !== null && $kopecks > 0 ? $kopecks : null;
    }
}
