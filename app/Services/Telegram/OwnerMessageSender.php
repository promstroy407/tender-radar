<?php

declare(strict_types=1);

namespace App\Services\Telegram;

/**
 * Отправляет владельцу текст и (или) файл ботом. Длинный текст — частями по 4096 знаков;
 * подпись к файлу в Telegram — не длиннее 1024, иначе текст уходит отдельным сообщением.
 */
class OwnerMessageSender
{
    public const TEXT_LIMIT = 4096;

    public const CAPTION_LIMIT = 1024;

    public function __construct(
        private readonly TelegramBotClient $bot,
        private readonly OwnerChatService $owner,
    ) {}

    /**
     * @throws OwnerChatMissingException чат владельца не привязан
     * @throws TelegramApiException
     */
    public function send(?string $text, ?string $filePath, ?string $fileName): void
    {
        $chatId = $this->owner->chatId() ?? throw new OwnerChatMissingException(
            'Чат владельца в Telegram не привязан (Настройки → Telegram).',
        );
        $text = $text !== null && trim($text) !== '' ? $text : null;

        if ($filePath === null) {
            $this->sendText($chatId, (string) $text);

            return;
        }

        $caption = null;
        if ($text !== null && mb_strlen($text) <= self::CAPTION_LIMIT) {
            $caption = $text;
        } elseif ($text !== null) {
            $this->sendText($chatId, $text);
        }

        $params = ['chat_id' => $chatId];
        if ($caption !== null) {
            $params['caption'] = $caption;
        }
        $this->bot->upload('sendDocument', $params, 'document', $filePath, $fileName ?? basename($filePath));
    }

    private function sendText(int $chatId, string $text): void
    {
        foreach (mb_str_split($text, self::TEXT_LIMIT) as $part) {
            $this->bot->call('sendMessage', [
                'chat_id' => $chatId,
                'text' => $part,
                'link_preview_options' => ['is_disabled' => true],
            ]);
        }
    }
}
