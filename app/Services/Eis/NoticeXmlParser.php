<?php

declare(strict_types=1);

namespace App\Services\Eis;

use App\Data\Eis\ParsedNotice;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMNodeList;
use DOMXPath;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Разбор извещения о закупке 44-ФЗ из ЕИС (подсистема PRIZ, export/epNotification*2020:
 * аукцион, запрос котировок, конкурс). Структура у всех способов одна; пути — по local-name(),
 * пространства имён у ЕИС меняются от версии к версии.
 */
class NoticeXmlParser
{
    public function __construct(
        private readonly ContractXmlParser $contracts,
    ) {}

    /** null — это не извещение или в нём нет номера и даты публикации. */
    public function parse(string $xml): ?ParsedNotice
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $xml !== '' && $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded) {
            return null;
        }

        $xpath = new DOMXPath($doc);
        $notice = $this->node($xpath, '//*[starts-with(local-name(), "epNotification")][*[local-name()="commonInfo"]]', $doc);
        if (! $notice instanceof DOMElement) {
            return null;
        }

        $number = $this->first($xpath, './*[local-name()="commonInfo"]/*[local-name()="purchaseNumber"]', $notice);
        $published = $this->date($this->first($xpath, './*[local-name()="commonInfo"]/*[local-name()="publishDTInEIS"]', $notice));
        if ($number === null || $published === null) {
            return null;
        }

        $responsible = $this->node($xpath, './*[local-name()="purchaseResponsibleInfo"]', $notice);
        $org = $responsible !== null ? $this->node($xpath, './*[local-name()="responsibleOrgInfo"]', $responsible) : null;
        $contacts = $responsible !== null ? $this->node($xpath, './*[local-name()="responsibleInfo"]', $responsible) : null;

        // Заказчик — из требований заказчика; извещение может размещать уполномоченный орган,
        // тогда его ИНН — не ИНН заказчика.
        $customer = $this->node($xpath, './/*[local-name()="customerRequirementInfo"]/*[local-name()="customer"]', $notice);
        $orgRegNum = $org !== null ? $this->first($xpath, './*[local-name()="regNum"]', $org) : null;
        $customerRegNum = $customer !== null ? $this->first($xpath, './*[local-name()="regNum"]', $customer) : null;
        $orgIsCustomer = $customer === null || ($orgRegNum !== null && $orgRegNum === $customerRegNum);

        $price = $this->first($xpath, './/*[local-name()="maxPriceInfo"]/*[local-name()="maxPrice"]', $notice);

        return new ParsedNotice(
            purchaseNumber: $number,
            versionNumber: max(1, (int) ($this->first($xpath, './*[local-name()="versionNumber"]', $notice) ?? '1')),
            subject: $this->first($xpath, './*[local-name()="commonInfo"]/*[local-name()="purchaseObjectInfo"]', $notice) ?? '',
            placingWay: $this->first($xpath, './*[local-name()="commonInfo"]/*[local-name()="placingWay"]/*[local-name()="name"]', $notice),
            customerName: ($customer !== null ? $this->first($xpath, './*[local-name()="fullName"]', $customer) : null)
                ?? ($org !== null ? $this->first($xpath, './*[local-name()="fullName"]', $org) : null) ?? '',
            customerInn: $orgIsCustomer && $org !== null ? $this->inn($this->first($xpath, './*[local-name()="INN"]', $org)) : null,
            maxPriceKopecks: $price !== null ? $this->contracts->kopecks($price) : null,
            publishedAt: $published,
            submissionEndsAt: $this->date($this->first($xpath, './/*[local-name()="collectingInfo"]/*[local-name()="endDT"]', $notice)),
            contactPerson: $contacts !== null ? $this->person($xpath, $contacts) : null,
            contactEmail: $contacts !== null ? $this->contracts->email($this->first($xpath, './*[local-name()="contactEMail"]', $contacts)) : null,
            contactPhone: $contacts !== null ? $this->contracts->phone($this->first($xpath, './*[local-name()="contactPhone"]', $contacts)) : null,
            deliveryPlace: $this->first($xpath, './/*[local-name()="deliveryPlacesInfo"]//*[local-name()="GARAddress"]', $notice)
                ?? $this->first($xpath, './/*[local-name()="deliveryPlace"]', $notice),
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
                $name = $this->first($xpath, $query, $object);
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
            $value = $this->first($xpath, './*[local-name()="contactPersonInfo"]/*[local-name()="'.$part.'"]', $contacts);
            if ($value !== null) {
                $parts[] = $value;
            }
        }

        return $parts === [] ? null : mb_substr(implode(' ', $parts), 0, 255);
    }

    private function inn(?string $value): ?string
    {
        return $value !== null && preg_match('/^\d{10}(\d{2})?$/', $value) === 1 ? $value : null;
    }

    /**
     * «2026-12-07T10:00:00+03:00» → тот же момент в часовом поясе приложения: при записи
     * в базу смещение не сохраняется, без перевода срок подачи уехал бы на 3 часа.
     */
    private function date(?string $value): ?Carbon
    {
        if ($value === null) {
            return null;
        }

        try {
            return Carbon::parse($value)->setTimezone(date_default_timezone_get());
        } catch (Throwable) {
            return null;
        }
    }

    private function node(DOMXPath $xpath, string $query, DOMNode $context): ?DOMNode
    {
        $list = $xpath->query($query, $context);
        $node = $list instanceof DOMNodeList ? $list->item(0) : null;

        return $node instanceof DOMNode ? $node : null;
    }

    private function first(DOMXPath $xpath, string $query, DOMNode $context): ?string
    {
        $node = $this->node($xpath, $query, $context);
        $value = $node !== null ? trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '') : '';

        return $value === '' ? null : $value;
    }
}
