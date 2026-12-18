<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Eis\ContractXmlParser;
use App\Services\Eis\EisXml;
use App\Services\Eis\Notice223XmlParser;
use PHPUnit\Framework\TestCase;

class Notice223XmlParserTest extends TestCase
{
    /**
     * Извещение 223-ФЗ по образцу настоящего (ЕИС, RI223, схема TFF-16.2, 16.12.2026):
     * та же вложенность и пространства имён; организации, люди и номера вымышлены.
     * Два лота, второй отменён; закупку размещает агент, заказчик — другая организация.
     */
    public static function xml(string $root = 'purchaseNotice'): string
    {
        return strtr(<<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<ROOT xmlns="http://zakupki.gov.ru/223fz/types/1" xmlns:ns2="http://zakupki.gov.ru/223fz/purchase/1">
  <header><guid>28b936b3-0000-0000-0000-000000000001</guid><createDateTime>2026-12-16T07:51:30</createDateTime></header>
  <body><item><guid>9d8cd972-0000-0000-0000-000000000001</guid>
    <ns2:ROOTData>
      <guid>9d8cd972-0000-0000-0000-000000000001</guid>
      <urlEIS>https://lk.zakupki.gov.ru/223/purchase/private/purchase/notice-info/details.html?noticeInfoId=1</urlEIS>
      <registrationNumber>32699999001</registrationNumber>
      <name>Монтаж системы увлажнения воздуха в здании музея</name>
      <customer><mainInfo>
        <fullName>ГАУК «МУЗЕЙ ПРИМЕРНЫЙ» (ВЫМЫШЛЕННЫЙ ЗАКАЗЧИК)</fullName>
        <inn>1600000001</inn><kpp>160001001</kpp>
        <region>РЕСПУБЛИКА ТАТАРСТАН (ТАТАРСТАН)</region>
      </mainInfo></customer>
      <purchaseMethodCode>443637</purchaseMethodCode>
      <purchaseCodeName>Запрос котировок в электронной форме</purchaseCodeName>
      <placer><mainInfo><fullName>АО «АГЕНТ» (ВЫМЫШЛЕННЫЙ)</fullName><inn>1600000002</inn></mainInfo></placer>
      <contact><firstName>П.</firstName><middleName>А.</middleName><lastName>Петров</lastName><phone>73430000001</phone><email>Muzei@Example.test</email></contact>
      <publicationDateTime>2026-12-16T09:51:28</publicationDateTime>
      <status>P</status>
      <version>2</version>
      <submissionCloseDateTime>2026-12-24T08:00:00</submissionCloseDateTime>
      <lots>
        <lot><guid>1</guid><ordinalNumber>1</ordinalNumber>
          <lotData>
            <subject>Монтаж системы увлажнения воздуха</subject>
            <currency><code>RUB</code></currency>
            <initialSum>257412.50</initialSum>
            <deliveryPlace><address>г. Казань, ул. Примерная, д. 1</address></deliveryPlace>
            <lotItems><lotItem><guid>a</guid><ordinalNumber>1</ordinalNumber>
              <okpd2><code>43.22.12.140</code><name>Работы по монтажу систем вентиляции и кондиционирования воздуха</name></okpd2>
              <qty>1.00000</qty><additionalInfo>Форсуночная система высокого давления</additionalInfo>
            </lotItem></lotItems>
          </lotData>
          <cancelled>false</cancelled>
        </lot>
        <lot><guid>2</guid><ordinalNumber>2</ordinalNumber>
          <lotData><subject>Отменённый лот</subject><initialSum>1000000.00</initialSum></lotData>
          <cancelled>true</cancelled>
        </lot>
      </lots>
    </ns2:ROOTData>
  </item></body>
</ROOT>
XML, ['ROOT' => $root]);
    }

    public function test_notice_is_parsed(): void
    {
        $notice = $this->parser()->parse(self::xml());

        $this->assertNotNull($notice);
        $this->assertSame('32699999001', $notice->purchaseNumber);
        $this->assertSame(2, $notice->versionNumber);
        $this->assertSame('Монтаж системы увлажнения воздуха в здании музея', $notice->subject);
        $this->assertSame('Запрос котировок в электронной форме', $notice->placingWay);
        // Заказчик, а не агент, который размещает закупку.
        $this->assertSame('ГАУК «МУЗЕЙ ПРИМЕРНЫЙ» (ВЫМЫШЛЕННЫЙ ЗАКАЗЧИК)', $notice->customerName);
        $this->assertSame('1600000001', $notice->customerInn);
        // Отменённый лот в НМЦК не входит.
        $this->assertSame(25_741_250, $notice->maxPriceKopecks);
        // Время без пояса — московское.
        $this->assertSame('2026-12-16 06:51', $notice->publishedAt->utc()->format('Y-m-d H:i'));
        $this->assertSame('2026-12-24 05:00', $notice->submissionEndsAt?->utc()->format('Y-m-d H:i'));
        $this->assertSame('Петров П. А.', $notice->contactPerson);
        $this->assertSame('muzei@example.test', $notice->contactEmail);
        $this->assertSame('+73430000001', $notice->contactPhone);
        $this->assertSame('г. Казань, ул. Примерная, д. 1', $notice->deliveryPlace);
        $this->assertContains('Форсуночная система высокого давления', $notice->objectNames);
        $this->assertContains('Работы по монтажу систем вентиляции и кондиционирования воздуха', $notice->objectNames);
    }

    public function test_procedures_for_small_business_have_the_same_structure(): void
    {
        $this->assertSame('32699999001', $this->parser()->parse(self::xml('purchaseNoticeZKESMBO'))?->purchaseNumber);
    }

    public function test_not_a_223_notice_gives_null(): void
    {
        $this->assertNull($this->parser()->parse(NoticeXmlParserTest::xml()));
        $this->assertNull($this->parser()->parse('не XML'));
        $this->assertNull($this->parser()->parse(str_replace('<registrationNumber>32699999001</registrationNumber>', '', self::xml())));
    }

    private function parser(): Notice223XmlParser
    {
        return new Notice223XmlParser(new ContractXmlParser, new EisXml);
    }
}
