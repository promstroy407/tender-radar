<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Support\Facades\Http;
use ZipArchive;

/**
 * Подделка сервиса ЕИС в тестах: на любой запрос — одна ссылка на архив с заданными файлами.
 */
trait FakesEis
{
    /**
     * @param  array<string, string>  $files
     */
    private function fakeEis(array $files, string $serviceUrl = 'https://int.example.test/eis-integration/services/getDocsIP'): void
    {
        Http::fake([
            'https://archive.example.test/*' => Http::response($this->zip($files)),
            $serviceUrl => Http::response(
                '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>'
                .'<ns2:getDocsByOrgRegionResponse xmlns:ns2="http://zakupki.gov.ru/fz44/get-docs-ip/ws">'
                .'<dataInfo><archiveUrl>https://archive.example.test/1.zip</archiveUrl></dataInfo>'
                .'</ns2:getDocsByOrgRegionResponse></soap:Body></soap:Envelope>',
            ),
        ]);
    }

    /**
     * @param  array<string, string>  $files
     */
    private function zip(array $files): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }
}
