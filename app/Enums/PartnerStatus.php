<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Этап работы с партнёром (решение владельца 19.12.2026): сначала вопрос
 * «можно прислать подробности?», предложение — только тем, кто согласился.
 */
enum PartnerStatus: string
{
    case New = 'new';
    case Asked = 'asked';
    case Agreed = 'agreed';
    case OfferSent = 'offer_sent';
    case Negotiation = 'negotiation';
    case Agreement = 'agreement';
    case Refused = 'refused';
    case NoContact = 'no_contact';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Новый',
            self::Asked => 'Спросили',
            self::Agreed => 'Согласились',
            self::OfferSent => 'Предложение отправлено',
            self::Negotiation => 'Переговоры',
            self::Agreement => 'Соглашение',
            self::Refused => 'Отказ',
            self::NoContact => 'Нет связи',
        };
    }

    /** По подписи из таблицы базы; «Не писали» и «Написали» — старые подписи таблицы Claude. */
    public static function fromLabel(string $label): ?self
    {
        $label = mb_strtolower(trim($label));

        return match ($label) {
            'не писали' => self::New,
            'написали' => self::OfferSent,
            'ответили' => self::Negotiation,
            'партнёр', 'партнер' => self::Agreement,
            default => array_values(array_filter(self::cases(), fn (self $case): bool => mb_strtolower($case->label()) === $label))[0] ?? null,
        };
    }

    /** Первое касание: с этого этапа считается, что партнёру уже писали. */
    public function isContacted(): bool
    {
        return $this !== self::New;
    }
}
