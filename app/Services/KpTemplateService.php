<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\RenderedOffer;
use App\Enums\SettingKey;
use App\Enums\WorkSection;
use App\Models\Contract;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Http\UploadedFile;

/**
 * Шаблон письма с КП: текст хранится в «Настройках», поля в фигурных скобках
 * подставляются из карточки контракта. Вложение — PDF с подробным КП.
 */
class KpTemplateService
{
    public const ATTACHMENT_PATH = 'kp/kp.pdf';

    public const ATTACHMENT_NAME = 'КП_электромонтаж.pdf';

    public const DEFAULT_DAILY_LIMIT = 10;

    public const UNSUBSCRIBE = 'Если вам это неактуально, просто ответьте «нет», и я больше не буду беспокоить.';

    /** Поля, которые можно вставить в шаблон. */
    public const FIELDS = ['{объект}', '{регион}', '{сумма}', '{разделы}', '{победитель}', '{заказчик}'];

    /** Шаблон согласован владельцем 18.12.2026: коротко и по-человечески, без рекламы. */
    private const DEFAULT_SUBJECT = '{объект} — электромонтаж';

    private const DEFAULT_BODY = <<<'TEXT'
        Здравствуйте!

        Меня зовут Александр Шатунов, я руковожу компанией «ЭлектроСтрой Марий Эл». Увидел, что вы выиграли закупку «{объект}» в регионе {регион}. Поздравляю!

        Если на этом объекте вам нужен подрядчик на {разделы}, мы готовы взяться. Работаем по всей России.

        Пришлите проект или смету, и в течение двух рабочих дней я пришлю расчёт.

        Если удобнее созвониться, мой номер ниже.

        С уважением,
        Александр Шатунов
        ЭлектроСтрой Марий Эл
        +7 937 112-48-97 · es12.ru
        TEXT;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly MoneyFormatter $money,
        private readonly FilesystemFactory $storage,
        private readonly SubjectShortener $shortener,
    ) {}

    public function subject(): string
    {
        return $this->settings->get(SettingKey::KpSubject) ?? self::DEFAULT_SUBJECT;
    }

    public function body(): string
    {
        return $this->settings->get(SettingKey::KpBody) ?? self::DEFAULT_BODY;
    }

    public function dailyLimit(): int
    {
        $value = $this->settings->get(SettingKey::KpDailyLimit);

        return $value !== null ? (int) $value : self::DEFAULT_DAILY_LIMIT;
    }

    public function save(string $subject, string $body, int $dailyLimit): void
    {
        $this->settings->put(SettingKey::KpSubject, $subject);
        $this->settings->put(SettingKey::KpBody, $this->normalizeNewlines($body));
        $this->settings->put(SettingKey::KpDailyLimit, (string) $dailyLimit);
    }

    public function render(Contract $contract): RenderedOffer
    {
        $values = [
            // Без адреса, индекса и «лота» — иначе письмо читается как рассылка (владелец 18.12.2026).
            '{объект}' => $this->shortener->shorten($contract->subject),
            '{регион}' => $contract->region->name,
            '{сумма}' => $this->money->format($contract->amount_kopecks),
            '{разделы}' => $contract->sections
                ->map(fn (WorkSection $section): string => $section->phrase())
                ->implode(', '),
            '{победитель}' => $contract->company->name,
            '{заказчик}' => $contract->customer_name,
        ];

        return new RenderedOffer(
            subject: strtr($this->subject(), $values),
            body: strtr($this->body(), $values)."\n\n".self::UNSUBSCRIBE,
        );
    }

    public function hasAttachment(): bool
    {
        return $this->storage->disk('local')->exists(self::ATTACHMENT_PATH);
    }

    public function attachmentPath(): string
    {
        return $this->storage->disk('local')->path(self::ATTACHMENT_PATH);
    }

    public function storeAttachment(UploadedFile $file): void
    {
        $this->storage->disk('local')->putFileAs('kp', $file, basename(self::ATTACHMENT_PATH));
    }

    public function deleteAttachment(): void
    {
        $this->storage->disk('local')->delete(self::ATTACHMENT_PATH);
    }

    /** Текст обещает вложение, а файла нет — письмо окажется неправдой. */
    public function promisesMissingAttachment(): bool
    {
        return ! $this->hasAttachment() && mb_stripos($this->body(), 'вложени') !== false;
    }

    private function normalizeNewlines(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }
}
