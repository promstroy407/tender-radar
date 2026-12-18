<?php

declare(strict_types=1);

namespace App\Services\Eis;

use App\Data\Eis\ParsedNotice;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Разбор извещения о закупке 44-ФЗ из ЕИС (подсистема PRIZ, export/epNotification*2020:
 * аукцион, запрос котировок, конкурс). Структура у всех способов одна; пути — по local-name(),
 * пространства имён у ЕИС меняются от версии к версии.
 */
class NoticeXmlParser
{
    public function __construct(
        private readonly ContractXmlParser $contracts,
        private readonly EisXml $xml,
    ) {}

    /** null — это не извещение или в нём нет номера и даты публикации. */
    public function parse(string $xml): ?ParsedNotice
    {
        $xpath = $this->xml->load($xml);
        if ($xpath === null) {
            return null;
        }

        $notice = $this->xml->node($xpath, '//*[starts-with(local-name(), "epNotification")][*[local-name()="commonInfo"]]');
        if (! $notice instanceof DOMElement) {
            return null;
        }

        $number = $this->xml->first($xpath, './*[local-name()="commonInfo"]/*[local-name()="purchaseNumber"]', $notice);
        $published = $this->xml->date($this->xml->first($xpath, './*[local-name()="commonInfo"]/*[local-name()="publishDTInEIS"]', $notice));
        if ($number === null || $published === null) {
            return null;
        }

        $responsible = $this->xml->node($xpath, './*[local-name()="purchaseResponsibleInfo"]', $notice);
        $org = $responsible !== null ? $this->xml->node($xpath, './*[local-name()="responsibleOrgInfo"]', $responsible) : null;
        $contacts = $responsible !== null ? $this->xml->node($xpath, './*[local-name()="responsibleInfo"]', $responsible) : null;

        // Заказчик — из требований заказчика; извещение может размещать уполномоченный орган,
        // тогда его ИНН — не ИНН заказчика.
        $customer = $this->xml->node($xpath, './/*[local-name()="customerRequirementInfo"]/*[local-name()="customer"]', $notice);
        $orgRegNum = $org !== null ? $this->xml->first($xpath, './*[local-name()="regNum"]', $org) : null;
        $customerRegNum = $customer !== null ? $this->xml->first($xpath, './*[local-name()="regNum"]', $customer) : null;
        $orgIsCustomer = $customer === null || ($orgRegNum !== null && $orgRegNum === $customerRegNum);

        $price = $this->xml->first($xpath, './/*[local-name()="maxPriceInfo"]/*[local-name()="maxPrice"]', $notice);

        return new ParsedNotice(
            purchaseNumber: $number,
            versionNumber: max(1, (int) ($this->xml->first($xpath, './*[local-name()="versionNumber"]', $notice) ?? '1')),
            subject: $this->xml->first($xpath, './*[local-name()="commonInfo"]/*[local-name()="purchaseObjectInfo"]', $notice) ?? '',
            placingWay: $this->xml->first($xpath, './*[local-name()="commonInfo"]/*[local-name()="placingWay"]/*[local-name()="name"]', $notice),
            customerName: ($customer !== null ? $this->xml->first($xpath, './*[local-name()="fullName"]', $customer) : null)
                ?? ($org !== null ? $this->xml->first($xpath, './*[local-name()="fullName"]', $org) : null) ?? '',
            customerInn: $orgIsCustomer && $org !== null ? $this->xml->inn($this->xml->first($xpath, './*[local-name()="INN"]', $org)) : null,
            maxPriceKopecks: $price !== null ? $this->contracts->kopecks($price) : null,
            publishedAt: $published,
            submissionEndsAt: $this->xml->date($this->xml->first($xpath, './/*[local-name()="collectingInfo"]/*[local-name()="endDT"]', $notice)),
            contactPerson: $contacts !== null ? $this->person($xpath, $contacts) : null,
            contactEmail: $contacts !== null ? $this->contracts->email($this->xml->first($xpath, './*[local-name()="contactEMail"]', $contacts)) : null,
            contactPhone: $contacts !== null ? $this->contracts->phone($this->xml->first($xpath, './*[local-name()="contactPhone"]', $contacts)) : null,
            deliveryPlace: $this->xml->first($xpath, './/*[local-name()="deliveryPlacesInfo"]//*[local-name()="GARAddress"]', $notice)
                ?? $this->xml->first($xpath, './/*[local-name()="deliveryPlace"]', $notice),
            objectNames: $this->objectNames($xpath, $notice),
        );
    }

    /**
     * @return list<string>
     */
    private function objectNames(DOMXPath $xpath, DOMElement $notice): array
    {
        $names = [];
        foreach ($xpath->query('.//*[local-name()="purchaseObject"]', $notice) ?: [] as $object) {
            if (! $object instanceof DOMElement) {
                continue;
            }
            foreach (['./*[local-name()="name"]', './/*[local-name()="OKPDName"]', './/*[local-name()="KTRU"]/*[local-name()="name"]'] as $query) {
                $name = $this->xml->first($xpath, $query, $object);
                if ($name !== null) {
                    $names[$name] = true;
                }
            }
        }

        return array_keys($names);
    }

    private function person(DOMXPath $xpath, DOMNode $contacts): ?string
    {
        $parts = [];
        foreach (['lastName', 'firstName', 'middleName'] as $part) {
            $value = $this->xml->first($xpath, './*[local-name()="contactPersonInfo"]/*[local-name()="'.$part.'"]', $contacts);
            if ($value !== null) {
                $parts[] = $value;
            }
        }

        return $parts === [] ? null : mb_substr(implode(' ', $parts), 0, 255);
    }
}
