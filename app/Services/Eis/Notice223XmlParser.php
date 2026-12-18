<?php

declare(strict_types=1);

namespace App\Services\Eis;

use App\Data\Eis\ParsedNotice;
use DOMNode;
use DOMXPath;

/**
 * Разбор извещения о закупке 223-ФЗ из ЕИС (подсистема RI223: purchaseNotice и процедуры
 * для МСП purchaseNotice{AE,ZKE,ZPE,KE}SMBO — структура одна, данные в purchaseNotice*Data).
 * Проверено на образцах 18.12.2026 (Татарстан, Москва).
 *
 * Отличия от 44-ФЗ: даты без часового пояса — по Москве; НМЦК — по лотам (берём сумму);
 * заказчик — customer, а размещать может агент (placer); контакт — без «contactPersonInfo».
 */
class Notice223XmlParser
{
    private const DATA = '//*[starts-with(local-name(), "purchaseNotice")]'
        .'[substring(local-name(), string-length(local-name()) - 3) = "Data"][*[local-name()="registrationNumber"]]';

    public function __construct(
        private readonly ContractXmlParser $contracts,
        private readonly EisXml $xml,
    ) {}

    /** null — это не извещение 223-ФЗ или в нём нет номера и даты публикации. */
    public function parse(string $xml): ?ParsedNotice
    {
        $xpath = $this->xml->load($xml);
        if ($xpath === null) {
            return null;
        }

        $notice = $this->xml->node($xpath, self::DATA);
        if ($notice === null) {
            return null;
        }

        $number = $this->xml->first($xpath, './*[local-name()="registrationNumber"]', $notice);
        $published = $this->xml->date($this->xml->first($xpath, './*[local-name()="publicationDateTime"]', $notice));
        if ($number === null || $published === null) {
            return null;
        }

        $customer = $this->xml->node($xpath, './*[local-name()="customer"]/*[local-name()="mainInfo"]', $notice);
        $contact = $this->xml->node($xpath, './*[local-name()="contact"]', $notice);

        return new ParsedNotice(
            purchaseNumber: $number,
            versionNumber: max(1, (int) ($this->xml->first($xpath, './*[local-name()="version"]', $notice) ?? '1')),
            subject: $this->xml->first($xpath, './*[local-name()="name"]', $notice) ?? '',
            placingWay: $this->xml->first($xpath, './*[local-name()="purchaseCodeName"]', $notice),
            customerName: ($customer !== null ? $this->xml->first($xpath, './*[local-name()="fullName"]', $customer) : null) ?? '',
            customerInn: $customer !== null ? $this->xml->inn($this->xml->first($xpath, './*[local-name()="inn"]', $customer)) : null,
            maxPriceKopecks: $this->maxPrice($xpath, $notice),
            publishedAt: $published,
            submissionEndsAt: $this->xml->date($this->xml->first($xpath, './*[local-name()="submissionCloseDateTime"]', $notice)),
            contactPerson: $contact !== null ? $this->person($xpath, $contact) : null,
            contactEmail: $contact !== null ? $this->contracts->email($this->xml->first($xpath, './*[local-name()="email"]', $contact)) : null,
            contactPhone: $contact !== null ? $this->contracts->phone($this->xml->first($xpath, './*[local-name()="phone"]', $contact)) : null,
            deliveryPlace: $this->xml->first($xpath, './/*[local-name()="lotData"]/*[local-name()="deliveryPlace"]/*[local-name()="address"]', $notice),
            objectNames: $this->objectNames($xpath, $notice),
        );
    }

    /** Сумма начальных цен лотов, без отменённых. Ни у одного лота нет цены — null. */
    private function maxPrice(DOMXPath $xpath, DOMNode $notice): ?int
    {
        $total = null;
        foreach ($this->xml->nodes($xpath, './*[local-name()="lots"]/*[local-name()="lot"][not(*[local-name()="cancelled"]="true")]', $notice) as $lot) {
            $sum = $this->xml->first($xpath, './*[local-name()="lotData"]/*[local-name()="initialSum"]', $lot);
            $kopecks = $sum !== null ? $this->contracts->kopecks($sum) : null;
            if ($kopecks !== null) {
                $total = ($total ?? 0) + $kopecks;
            }
        }

        return $total;
    }

    /**
     * Предметы лотов и позиции (ОКПД2 и уточнение) — для отбора по профилю.
     *
     * @return list<string>
     */
    private function objectNames(DOMXPath $xpath, DOMNode $notice): array
    {
        $names = [];
        $queries = [
            './/*[local-name()="lotData"]/*[local-name()="subject"]',
            './/*[local-name()="lotItem"]/*[local-name()="okpd2"]/*[local-name()="name"]',
            './/*[local-name()="lotItem"]/*[local-name()="additionalInfo"]',
        ];
        foreach ($queries as $query) {
            foreach ($this->xml->nodes($xpath, $query, $notice) as $node) {
                $name = $this->xml->text($node);
                if ($name !== null) {
                    $names[$name] = true;
                }
            }
        }

        return array_map('strval', array_keys($names));
    }

    private function person(DOMXPath $xpath, DOMNode $contact): ?string
    {
        $parts = [];
        foreach (['lastName', 'firstName', 'middleName'] as $part) {
            $value = $this->xml->first($xpath, './*[local-name()="'.$part.'"]', $contact);
            if ($value !== null) {
                $parts[] = $value;
            }
        }

        return $parts === [] ? null : mb_substr(implode(' ', $parts), 0, 255);
    }
}
