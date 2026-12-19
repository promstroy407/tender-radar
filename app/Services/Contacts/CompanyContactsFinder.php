<?php

declare(strict_types=1);

namespace App\Services\Contacts;

use App\Models\Company;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Carbon;

/**
 * Ищет контакты победителя на его сайте: главная и страница «Контакты».
 * Сайт — из ЕИС, а если его нет — по домену почты (info@stroy.ru → stroy.ru),
 * кроме общих почтовых сервисов. Найденное — в карточку тендера; пишет туда Claude,
 * когда владелец на месте (решение 19.12.2026), сервер сам не пишет.
 */
class CompanyContactsFinder
{
    public const RECHECK_DAYS = 30;

    private const USER_AGENT = 'Mozilla/5.0 (compatible; TenderRadar/1.0; +https://tender.es12.ru)';

    /** Общие почтовые сервисы: домен почты — не сайт компании. */
    private const PUBLIC_MAIL = [
        'mail.ru', 'bk.ru', 'list.ru', 'inbox.ru', 'internet.ru', 'yandex.ru', 'ya.ru', 'yandex.com', 'narod.ru',
        'gmail.com', 'rambler.ru', 'lenta.ru', 'autorambler.ru', 'ro.ru', 'outlook.com', 'hotmail.com', 'live.ru',
        'icloud.com', 'me.com', 'yahoo.com', 'mail.com', 'qip.ru', 'pochta.ru', 'e1.ru', 'ngs.ru', 'xmail.ru',
    ];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly ContactPageParser $parser,
    ) {}

    public function site(Company $company): ?string
    {
        $website = trim((string) $company->website);
        if ($website !== '') {
            $url = preg_match('#^https?://#i', $website) === 1 ? rtrim($website, '/') : 'https://'.rtrim($website, '/');

            return $this->isPublicHost(parse_url($url, PHP_URL_HOST)) ? $url : null;
        }

        $domain = mb_strtolower((string) substr((string) strrchr((string) $company->email, '@'), 1));
        if ($domain === '' || in_array($domain, self::PUBLIC_MAIL, true) || preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $domain) !== 1) {
            return null;
        }

        return $this->isPublicHost($domain) ? 'https://'.$domain : null;
    }

    /** Только обычные интернет-адреса: не IP, не localhost и не внутренние имена сервера. */
    private function isPublicHost(mixed $host): bool
    {
        return is_string($host)
            && preg_match('/^(?:[a-z0-9-]+\.)+[a-z]{2,}$/i', $host) === 1
            && preg_match('/(^|\.)(localhost|local|internal|lan)$/i', $host) !== 1;
    }

    public function find(Company $company): void
    {
        $site = $this->site($company);
        $found = ['vk' => null, 'telegram' => null, 'whatsapp' => null, 'phone' => null, 'form' => null];
        $error = null;

        if ($site === null) {
            $error = 'Сайта нет: в ЕИС не указан, почта на общем сервисе.';
        } else {
            $pages = [$site];
            for ($i = 0; $i < count($pages) && $i < 3; $i++) {
                $html = $this->fetch($pages[$i]);
                if ($html === null) {
                    if ($i === 0) {
                        $error = 'Сайт '.$site.' не открылся.';
                    }

                    continue;
                }
                $page = $this->parser->parse($html, $pages[$i]);
                foreach (['vk', 'telegram', 'whatsapp', 'phone'] as $key) {
                    $found[$key] ??= $page[$key];
                }
                if ($page['form'] && $found['form'] === null) {
                    $found['form'] = $pages[$i];
                }
                foreach ($page['contact_links'] as $link) {
                    if (! in_array($link, $pages, true)) {
                        $pages[] = $link;
                    }
                }
            }
        }

        $company->forceFill([
            'site_url' => $site,
            'vk_url' => $found['vk'],
            'telegram_url' => $found['telegram'],
            'whatsapp_phone' => $found['whatsapp'],
            'site_phone' => $found['phone'],
            'form_url' => $found['form'] !== null ? mb_substr($found['form'], 0, 500) : null,
            'contacts_checked_at' => Carbon::now(),
            'contacts_error' => $error,
        ])->save();
    }

    private function fetch(string $url): ?string
    {
        try {
            $response = $this->http
                ->withHeaders(['User-Agent' => self::USER_AGENT, 'Accept-Language' => 'ru-RU,ru;q=0.9'])
                ->timeout(15)
                ->get($url);
        } catch (ConnectionException) {
            return null;
        }

        return $response->successful() ? mb_substr($response->body(), 0, 2_000_000) : null;
    }
}
