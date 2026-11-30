<?php

declare(strict_types=1);

namespace App\Services\Eis;

use App\Data\Eis\EisImportResult;
use App\Data\Eis\ParsedNotice;
use App\Enums\EisSource;
use App\Enums\ProcurementLaw;
use App\Models\PurchaseNotice;
use App\Services\PurchaseNoticeService;
use Illuminate\Support\Carbon;

/**
 * Сбор извещений о закупках 44-ФЗ (подсистема PRIZ) за регион и день: все способы
 * закупки → XML → только увлажнение воздуха → «Закупки» (решение 30.11.2026).
 * Повторный сбор ничего не дублирует: извещение обновляется по номеру закупки,
 * а более старая редакция не затирает свежую.
 */
class NoticeImporter
{
    private const SUBSYSTEM = 'PRIZ';

    /**
     * Электронные аукцион, запрос котировок, конкурс и закупка товаров по ч. 12 ст. 93 —
     * все четыре проверены на нашем токене 30.11.2026 (Москва, 27.11: 7, 4, 1 и 1 архив).
     */
    public const DOCUMENT_TYPES = ['epNotificationEF2020', 'epNotificationEZK2020', 'epNotificationEOK2020', 'epNotificationEZT2020'];

    public function __construct(
        private readonly EisClient $client,
        private readonly NoticeXmlParser $parser,
        private readonly HumidificationClassifier $humidification,
        private readonly EisArchiveReader $archives,
    ) {}

    public function importDay(string $regionCode, Carbon $date): EisImportResult
    {
        $this->client->assertConfigured();

        $archives = $files = $parsed = $matched = $saved = 0;
        $oldest = $date->copy()->startOfDay()->subDays(PurchaseNoticeService::KEEP_DAYS);

        foreach (self::DOCUMENT_TYPES as $type) {
            $urls = $this->client->docsByOrgRegion($regionCode, self::SUBSYSTEM, $type, $date->toDateString());
            $archives += count($urls);

            foreach ($urls as $url) {
                foreach ($this->archives->xmlFiles($this->client->downloadWhenReady($url)) as $xml) {
                    $files++;
                    $notice = $this->parser->parse($xml);
                    if ($notice === null) {
                        continue;
                    }
                    $parsed++;

                    if (! $this->humidification->matchesText($notice->subject, $notice->objectNames)) {
                        continue;
                    }
                    // Срок подачи прошёл больше месяца назад — такие и так удаляются каждую ночь.
                    if (($notice->submissionEndsAt ?? $notice->publishedAt)->lt($oldest)) {
                        continue;
                    }
                    $matched++;

                    if ($this->save($regionCode, $notice)) {
                        $saved++;
                    }
                }
            }
        }

        return new EisImportResult($regionCode, $date, $archives, $files, $parsed, $matched, $saved, EisSource::Notices);
    }

    /** false — в базе уже более свежая редакция. */
    private function save(string $regionCode, ParsedNotice $notice): bool
    {
        $existing = PurchaseNotice::query()
            ->where('law', ProcurementLaw::Fz44)
            ->where('purchase_number', $notice->purchaseNumber)
            ->first();

        if ($existing !== null && $existing->version_number > $notice->versionNumber) {
            return false;
        }

        $record = $existing ?? new PurchaseNotice(['law' => ProcurementLaw::Fz44, 'purchase_number' => $notice->purchaseNumber]);
        $record->fill([
            'version_number' => $notice->versionNumber,
            'region_code' => $regionCode,
            'placing_way' => $notice->placingWay !== null ? mb_substr($notice->placingWay, 0, 160) : null,
            'subject' => $notice->subject,
            'customer_name' => mb_substr($notice->customerName, 0, 255),
            'customer_inn' => $notice->customerInn,
            'max_price_kopecks' => $notice->maxPriceKopecks,
            'published_at' => $notice->publishedAt,
            'submission_ends_at' => $notice->submissionEndsAt,
            'contact_person' => $notice->contactPerson,
            'contact_email' => $notice->contactEmail !== null ? mb_substr($notice->contactEmail, 0, 255) : null,
            'contact_phone' => $notice->contactPhone,
            'delivery_place' => $notice->deliveryPlace,
        ])->save();

        return true;
    }
}
