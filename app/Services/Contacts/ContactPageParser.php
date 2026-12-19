<?php

declare(strict_types=1);

namespace App\Services\Contacts;

use App\Services\MessengerLinkBuilder;
use DOMDocument;
use DOMElement;

/**
 * Контакты со страницы сайта победителя: ссылки ВК, Telegram, WhatsApp, телефон (tel:)
 * и форма заявки. Только то, что сайт сам показывает посетителям.
 */
class ContactPageParser
{
    /** Ссылки ВК, которые не страница компании: «поделиться», виджеты, приложения. */
    private const VK_SKIP = '/^(share\.php|widget|js|app\d|images|login|feed|away\.php|video_ext\.php)/i';

    private const TG_SKIP = '/^(share|joinchat|s|iv|addstickers)$/i';

    public function __construct(
        private readonly MessengerLinkBuilder $phones,
    ) {}

    /**
     * @return array{vk: ?string, telegram: ?string, whatsapp: ?string, phone: ?string, form: bool, contact_links: list<string>}
     */
    public function parse(string $html, string $pageUrl): array
    {
        $result = ['vk' => null, 'telegram' => null, 'whatsapp' => null, 'phone' => null, 'form' => false, 'contact_links' => []];

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach ($dom->getElementsByTagName('a') as $a) {
            $href = trim($a->getAttribute('href'));
            $text = mb_strtolower(trim($a->textContent));

            if ($result['vk'] === null && preg_match('#^https?://(?:m\.)?vk\.(?:com|ru)/([A-Za-z0-9_.]{2,64})/?$#i', $href, $m) === 1
                && preg_match(self::VK_SKIP, $m[1]) !== 1) {
                $result['vk'] = 'https://vk.com/'.$m[1];
            } elseif ($result['telegram'] === null && preg_match('#^(?:https?://)?(?:t\.me|telegram\.me)/([A-Za-z0-9_]{4,64})/?$#i', $href, $m) === 1
                && preg_match(self::TG_SKIP, $m[1]) !== 1) {
                $result['telegram'] = 'https://t.me/'.$m[1];
            } elseif ($result['whatsapp'] === null && preg_match('#(?:wa\.me/|whatsapp\.com/send/?\?phone=|whatsapp://send\?phone=)\+?(\d{10,15})#i', $href, $m) === 1) {
                $result['whatsapp'] = $this->phones->normalizePhone($m[1]);
            } elseif ($result['phone'] === null && str_starts_with(mb_strtolower($href), 'tel:')) {
                $raw = trim(rawurldecode(substr($href, 4)));
                $result['phone'] = $this->phones->normalizePhone($raw) !== null ? mb_substr($raw, 0, 30) : null;
            }

            if (count($result['contact_links']) < 2 && ($this->looksLikeContacts($href) || str_contains($text, 'контакт'))) {
                $absolute = $this->absolute($href, $pageUrl);
                if ($absolute !== null && ! in_array($absolute, $result['contact_links'], true)) {
                    $result['contact_links'][] = $absolute;
                }
            }
        }

        foreach ($dom->getElementsByTagName('form') as $form) {
            if ($this->isRequestForm($form)) {
                $result['form'] = true;
                break;
            }
        }

        return $result;
    }

    /** Форма заявки: есть поле для телефона, почты или сообщения, и это не поиск и не вход. */
    private function isRequestForm(DOMElement $form): bool
    {
        $fields = '';
        foreach (['input', 'textarea'] as $tag) {
            foreach ($form->getElementsByTagName($tag) as $field) {
                $fields .= ' '.mb_strtolower($field->getAttribute('name').' '.$field->getAttribute('type').' '.$field->getAttribute('placeholder')).($tag === 'textarea' ? ' textarea' : '');
            }
        }

        if (preg_match('/password|search|поиск|\bq\b/u', $fields) === 1) {
            return false;
        }

        return preg_match('/\btel\b|phone|телефон|textarea|message|сообщен|коммент|email/u', $fields) === 1;
    }

    private function looksLikeContacts(string $href): bool
    {
        return preg_match('#/(contacts?|kontakty?|контакты)(/|\.html?|\.php)?($|\?)#iu', $href) === 1;
    }

    private function absolute(string $href, string $pageUrl): ?string
    {
        if (preg_match('#^https?://#i', $href) === 1) {
            return parse_url($href, PHP_URL_HOST) === parse_url($pageUrl, PHP_URL_HOST) ? $href : null;
        }
        if (! str_starts_with($href, '/')) {
            return null;
        }
        $scheme = parse_url($pageUrl, PHP_URL_SCHEME);
        $host = parse_url($pageUrl, PHP_URL_HOST);

        return is_string($host) ? (is_string($scheme) ? $scheme : 'https').'://'.$host.$href : null;
    }
}
