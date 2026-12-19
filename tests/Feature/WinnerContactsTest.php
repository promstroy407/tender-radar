<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Services\Contacts\CompanyContactsFinder;
use App\Services\Contacts\ContactPageParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WinnerContactsTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_links_give_vk_messengers_phone_and_request_form(): void
    {
        $html = <<<'HTML'
            <a href="https://vk.com/share.php?url=x">Поделиться</a>
            <a href="https://vk.com/stroymontazh12">Мы ВКонтакте</a>
            <a href="https://t.me/share/url?url=x">tg</a>
            <a href="https://t.me/stroymontazh">Telegram</a>
            <a href="https://wa.me/79371234567">WhatsApp</a>
            <a href="tel:+7 (8362) 12-34-56">звоните</a>
            <a href="/kontakty/">Контакты</a>
            <form action="/search"><input name="q" type="text"></form>
            <form action="/send"><input name="name"><input name="phone" type="tel"><textarea name="comment"></textarea></form>
            HTML;

        $page = $this->app->make(ContactPageParser::class)->parse($html, 'https://stroy12.ru');

        $this->assertSame('https://vk.com/stroymontazh12', $page['vk']);
        $this->assertSame('https://t.me/stroymontazh', $page['telegram']);
        $this->assertSame('79371234567', $page['whatsapp']);
        $this->assertSame('+7 (8362) 12-34-56', $page['phone']);
        $this->assertTrue($page['form']);
        $this->assertSame(['https://stroy12.ru/kontakty/'], $page['contact_links']);
    }

    public function test_site_from_eis_or_mail_domain_but_not_public_mail_or_local_host(): void
    {
        $finder = $this->app->make(CompanyContactsFinder::class);

        $this->assertSame('https://stroy12.ru', $finder->site(Company::factory()->make(['website' => 'stroy12.ru/'])));
        $this->assertSame('https://stroy12.ru', $finder->site(Company::factory()->make(['website' => null, 'email' => 'info@stroy12.ru'])));
        $this->assertNull($finder->site(Company::factory()->make(['website' => null, 'email' => 'stroy12@mail.ru'])));
        $this->assertNull($finder->site(Company::factory()->make(['website' => 'http://localhost:8080'])));
        $this->assertNull($finder->site(Company::factory()->make(['website' => '10.0.0.5'])));
    }

    public function test_finder_reads_home_and_contacts_page(): void
    {
        Http::fake([
            'https://stroy12.ru' => Http::response('<a href="/contacts">Контакты</a><a href="https://vk.com/stroy12">ВК</a>'),
            'https://stroy12.ru/contacts' => Http::response('<a href="https://wa.me/79371234567">WA</a><form><input name="phone"></form>'),
        ]);
        $company = Company::factory()->create(['website' => null, 'email' => 'info@stroy12.ru']);

        $this->app->make(CompanyContactsFinder::class)->find($company);

        $company->refresh();
        $this->assertSame('https://stroy12.ru', $company->site_url);
        $this->assertSame('https://vk.com/stroy12', $company->vk_url);
        $this->assertSame('79371234567', $company->whatsapp_phone);
        $this->assertSame('https://stroy12.ru/contacts', $company->form_url);
        $this->assertNotNull($company->contacts_checked_at);
        $this->assertNull($company->contacts_error);
    }

    public function test_unreachable_site_is_noted(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $company = Company::factory()->create(['website' => 'stroy12.ru']);

        $this->app->make(CompanyContactsFinder::class)->find($company);

        $this->assertSame('Сайт https://stroy12.ru не открылся.', $company->refresh()->contacts_error);
        $this->assertNull($company->vk_url);
    }
}
