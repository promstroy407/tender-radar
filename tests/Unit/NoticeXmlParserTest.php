<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Eis\ContractXmlParser;
use App\Services\Eis\EisXml;
use App\Services\Eis\NoticeXmlParser;
use PHPUnit\Framework\TestCase;

class NoticeXmlParserTest extends TestCase
{
    /**
     * Извещение об электронном аукционе по образцу настоящего (ЕИС, схема 16.3, 27.11.2026):
     * та же вложенность и пространства имён; организации, люди и номера вымышлены.
     */
    public static function xml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<ns3:export xmlns="http://zakupki.gov.ru/oos/types/1" xmlns:ns2="http://zakupki.gov.ru/oos/base/1" xmlns:ns4="http://zakupki.gov.ru/oos/common/1" xmlns:ns3="http://zakupki.gov.ru/oos/export/1" xmlns:ns5="http://zakupki.gov.ru/oos/EPtypes/1">
  <ns3:epNotificationEF2020 schemeVersion="16.3">
    <ns5:id>40000001</ns5:id>
    <ns5:versionNumber>2</ns5:versionNumber>
    <ns5:commonInfo>
      <ns5:purchaseNumber>0373200999926000001</ns5:purchaseNumber>
      <ns5:docNumber>№0373200999926000001</ns5:docNumber>
      <ns5:publishDTInEIS>2026-11-27T05:54:42.551+03:00</ns5:publishDTInEIS>
      <ns5:href>https://zakupki.gov.ru/epz/order/notice/ea20/view/common-info.html?regNumber=0373200999926000001</ns5:href>
      <ns5:placingWay><ns2:code>EAP20</ns2:code><ns2:name>Электронный аукцион</ns2:name></ns5:placingWay>
      <ns5:ETP><ns2:code>ETP_X</ns2:code><ns2:name>ПЛОЩАДКА</ns2:name></ns5:ETP>
      <ns5:purchaseObjectInfo>Поставка увлажнителей воздуха для детской поликлиники</ns5:purchaseObjectInfo>
    </ns5:commonInfo>
    <ns5:purchaseResponsibleInfo>
      <ns5:responsibleOrgInfo>
        <ns5:regNum>03732009999</ns5:regNum>
        <ns5:fullName>ГБУЗ «ДЕТСКАЯ ПОЛИКЛИНИКА № 1» (ВЫМЫШЛЕННЫЙ ЗАКАЗЧИК)</ns5:fullName>
        <ns5:INN>7700000001</ns5:INN>
        <ns5:KPP>770001001</ns5:KPP>
      </ns5:responsibleOrgInfo>
      <ns5:responsibleRole>CU</ns5:responsibleRole>
      <ns5:responsibleInfo>
        <ns5:contactPersonInfo><ns4:lastName>Петрова</ns4:lastName><ns4:firstName>Мария</ns4:firstName><ns4:middleName>Ивановна</ns4:middleName></ns5:contactPersonInfo>
        <ns5:contactEMail>Zakupki@Example.test</ns5:contactEMail>
        <ns5:contactPhone>8 (495) 000-00-01</ns5:contactPhone>
      </ns5:responsibleInfo>
    </ns5:purchaseResponsibleInfo>
    <ns5:notificationInfo>
      <ns5:procedureInfo>
        <ns5:collectingInfo>
          <ns5:startDT>2026-11-27T05:54:00+03:00</ns5:startDT>
          <ns5:endDT>2026-12-07T10:00:00+03:00</ns5:endDT>
        </ns5:collectingInfo>
      </ns5:procedureInfo>
      <ns5:contractConditionsInfo>
        <ns5:maxPriceInfo><ns5:maxPrice>480000.50</ns5:maxPrice><ns5:currency><ns2:code>RUB</ns2:code></ns5:currency></ns5:maxPriceInfo>
      </ns5:contractConditionsInfo>
      <ns5:customerRequirementsInfo>
        <ns5:customerRequirementInfo>
          <ns5:customer><ns2:regNum>03732009999</ns2:regNum><ns2:fullName>ГБУЗ «ДЕТСКАЯ ПОЛИКЛИНИКА № 1» (ВЫМЫШЛЕННЫЙ ЗАКАЗЧИК)</ns2:fullName></ns5:customer>
          <ns5:contractConditionsInfo>
            <ns5:deliveryPlacesInfo><ns5:byGARInfo><ns5:GARInfo><ns5:GARAddress>г. Москва, ул. Примерная, д. 1</ns5:GARAddress></ns5:GARInfo></ns5:byGARInfo></ns5:deliveryPlacesInfo>
          </ns5:contractConditionsInfo>
        </ns5:customerRequirementInfo>
      </ns5:customerRequirementsInfo>
      <ns5:purchaseObjectsInfo>
        <ns5:notDrugPurchaseObjectsInfo>
          <ns4:purchaseObject>
            <ns4:OKPD2><ns2:OKPDCode>28.25.12.190</ns2:OKPDCode><ns2:OKPDName>Оборудование для кондиционирования воздуха прочее</ns2:OKPDName></ns4:OKPD2>
            <ns4:name>Увлажнитель воздуха ультразвуковой</ns4:name>
            <ns4:price>48000.05</ns4:price>
            <ns4:quantity><ns4:value>10</ns4:value></ns4:quantity>
          </ns4:purchaseObject>
        </ns5:notDrugPurchaseObjectsInfo>
      </ns5:purchaseObjectsInfo>
    </ns5:notificationInfo>
  </ns3:epNotificationEF2020>
</ns3:export>
XML;
    }

    public function test_notice_is_parsed(): void
    {
        $notice = $this->parser()->parse(self::xml());

        $this->assertNotNull($notice);
        $this->assertSame('0373200999926000001', $notice->purchaseNumber);
        $this->assertSame(2, $notice->versionNumber);
        $this->assertSame('Поставка увлажнителей воздуха для детской поликлиники', $notice->subject);
        $this->assertSame('Электронный аукцион', $notice->placingWay);
        $this->assertSame('ГБУЗ «ДЕТСКАЯ ПОЛИКЛИНИКА № 1» (ВЫМЫШЛЕННЫЙ ЗАКАЗЧИК)', $notice->customerName);
        $this->assertSame('7700000001', $notice->customerInn);
        $this->assertSame(48_000_050, $notice->maxPriceKopecks);
        $this->assertSame('2026-11-27 02:54:42', $notice->publishedAt->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-07 07:00', $notice->submissionEndsAt?->utc()->format('Y-m-d H:i'));
        $this->assertSame('Петрова Мария Ивановна', $notice->contactPerson);
        $this->assertSame('zakupki@example.test', $notice->contactEmail);
        $this->assertSame('+74950000001', $notice->contactPhone);
        $this->assertSame('г. Москва, ул. Примерная, д. 1', $notice->deliveryPlace);
        $this->assertSame(['Увлажнитель воздуха ультразвуковой', 'Оборудование для кондиционирования воздуха прочее'], $notice->objectNames);
    }

    public function test_notice_placed_by_authorised_body_has_no_customer_inn(): void
    {
        $xml = str_replace('<ns2:regNum>03732009999</ns2:regNum>', '<ns2:regNum>03732008888</ns2:regNum>', self::xml());

        $this->assertNull($this->parser()->parse($xml)?->customerInn);
    }

    public function test_not_a_notice_gives_null(): void
    {
        $this->assertNull($this->parser()->parse(ContractXmlParserTest::xml()));
        $this->assertNull($this->parser()->parse('не XML'));
        $this->assertNull($this->parser()->parse(str_replace('<ns5:purchaseNumber>0373200999926000001</ns5:purchaseNumber>', '', self::xml())));
    }

    private function parser(): NoticeXmlParser
    {
        return new NoticeXmlParser(new ContractXmlParser, new EisXml);
    }
}
