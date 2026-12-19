<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PartnerKind;
use App\Enums\PartnerStatus;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PartnersTest extends TestCase
{
    use RefreshDatabase;

    public function test_screen_lists_partners_by_status_kind_and_region(): void
    {
        Partner::factory()->create(['name' => 'Студия «Лихнис»']);
        Partner::factory()->create(['name' => 'Каркас Тайги', 'kind' => PartnerKind::Builder]);
        Partner::factory()->create(['name' => 'Чебоксарский дизайн', 'region' => 'Чувашия', 'city' => 'Чебоксары']);
        Partner::factory()->status(PartnerStatus::Asked)->create(['name' => 'Эл Климат', 'kind' => PartnerKind::Climate]);

        $this->actingAs($this->admin())->get('/partners')
            ->assertOk()
            ->assertSee('Студия «Лихнис»')
            ->assertSee('Каркас Тайги')
            ->assertDontSee('Эл Климат');

        $this->actingAs($this->admin())->get('/partners?status=new&kind=builder')
            ->assertOk()
            ->assertSee('Каркас Тайги')
            ->assertDontSee('Студия «Лихнис»');

        $this->actingAs($this->admin())->get('/partners?status=new&region=Чувашия')
            ->assertOk()
            ->assertSee('Чебоксарский дизайн')
            ->assertDontSee('Студия «Лихнис»');

        $this->actingAs($this->admin())->get('/partners?status=asked')
            ->assertOk()
            ->assertSee('Эл Климат');
    }

    public function test_screen_validates_filters_and_access(): void
    {
        $this->actingAs($this->admin())->get('/partners?status=won')->assertSessionHasErrors('status');
        $this->actingAs($this->admin())->get('/partners?kind=lawyer')->assertSessionHasErrors('kind');

        $partner = Partner::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user)->get('/partners')->assertForbidden();
        $this->actingAs($user)->get('/partners/'.$partner->id)->assertForbidden();
        $this->actingAs($user)->put('/partners/'.$partner->id.'/status', ['status' => 'asked'])->assertForbidden();
        $this->actingAs($user)->post('/partners/import', ['file' => $this->csv("Название,Кто\nА,Дизайнеры\n")])->assertForbidden();
    }

    public function test_card_shows_contacts_and_question_link(): void
    {
        $partner = Partner::factory()->create([
            'name' => 'Студия «Лихнис»',
            'whatsapp' => 'https://wa.me/79278828177',
            'vk' => 'https://vk.ru/lihnisstudio',
        ]);

        $this->actingAs($this->admin())->get('/partners/'.$partner->id)
            ->assertOk()
            ->assertSee('Студия «Лихнис»')
            ->assertSee('https://vk.ru/lihnisstudio')
            ->assertSee('https://wa.me/79278828177?text=', escape: false)
            ->assertSee('WhatsApp: вопрос')
            // Предложение — только после согласия.
            ->assertDontSee('WhatsApp: предложение');

        $partner->update(['status' => PartnerStatus::Agreed]);
        $this->actingAs($this->admin())->get('/partners/'.$partner->id)->assertSee('WhatsApp: предложение');
    }

    public function test_status_change_sets_first_contact_and_reminder(): void
    {
        Carbon::setTestNow('2026-12-19 10:00:00');
        $partner = Partner::factory()->create();

        $this->actingAs($this->admin())
            ->put('/partners/'.$partner->id.'/status', ['status' => 'asked'])
            ->assertRedirect('/partners/'.$partner->id);

        $partner->refresh();
        $this->assertSame(PartnerStatus::Asked, $partner->status);
        $this->assertSame('2026-12-19', $partner->contacted_at?->toDateString());
        $this->assertSame('2026-12-22', $partner->remind_on?->toDateString());

        Carbon::setTestNow('2026-12-21 10:00:00');
        $this->actingAs($this->admin())->put('/partners/'.$partner->id.'/status', ['status' => 'agreement']);

        $partner->refresh();
        $this->assertSame(PartnerStatus::Agreement, $partner->status);
        // Дата первого касания не переписывается, напоминание снимается.
        $this->assertSame('2026-12-19', $partner->contacted_at?->toDateString());
        $this->assertNull($partner->remind_on);

        $this->actingAs($this->admin())->put('/partners/'.$partner->id.'/status', ['status' => 'won'])
            ->assertSessionHasErrors('status');

        Carbon::setTestNow();
    }

    public function test_note_and_reminder_are_saved_and_validated(): void
    {
        $partner = Partner::factory()->create();

        $this->actingAs($this->admin())
            ->put('/partners/'.$partner->id, ['remind_on' => '2026-12-25', 'note' => '  Ответили: пришлите буклет  '])
            ->assertRedirect('/partners/'.$partner->id);

        $partner->refresh();
        $this->assertSame('2026-12-25', $partner->remind_on?->toDateString());
        $this->assertSame('Ответили: пришлите буклет', $partner->note);

        $this->actingAs($this->admin())
            ->put('/partners/'.$partner->id, ['remind_on' => '25.12.2026', 'note' => str_repeat('а', 5001)])
            ->assertSessionHasErrors(['remind_on', 'note']);
    }

    public function test_import_creates_and_updates_without_duplicates(): void
    {
        $csv = "\u{FEFF}Название,Кто,Город,Регион,Канал,Статус,Дата,Ответ / заметка,Почта,Сайт,ВК,WhatsApp,Telegram,MAX,Телефон,2ГИС\n"
            ."\"Лихнис, студия\",Дизайнеры,Йошкар-Ола,Марий Эл,ВК,Написали,19.12.2026,WhatsApp,,http://lihnis.ru,https://vk.ru/lihnisstudio,https://wa.me/79278828177,,,'+79278828177,https://2gis.ru/yoshkarola/firm/1\n"
            ."Каркас Тайги,Строители домов,Йошкар-Ола,Марий Эл,ВК,Не писали,,,нет-почты,,https://vk.ru/kt320,,,,,https://2gis.ru/yoshkarola/firm/2\n"
            ."Без вида,Юристы,Казань,Татарстан,,,,,,,,,,,,https://2gis.ru/kazan/firm/3\n";

        $this->actingAs($this->admin())
            ->post('/partners/import', ['file' => $this->csv($csv)])
            ->assertRedirect('/partners')
            ->assertSessionHas('status', 'Загружено: новых 2, обновлено 0, пропущено 1.');

        $lihnis = Partner::query()->where('source_url', 'https://2gis.ru/yoshkarola/firm/1')->firstOrFail();
        $this->assertSame('Лихнис, студия', $lihnis->name);
        $this->assertSame(PartnerKind::Designer, $lihnis->kind);
        $this->assertSame(PartnerStatus::OfferSent, $lihnis->status);
        $this->assertSame('2026-12-19', $lihnis->contacted_at?->toDateString());
        $this->assertSame('+79278828177', $lihnis->phone);
        $this->assertSame('79278828177', $lihnis->whatsappPhone());

        $karkas = Partner::query()->where('source_url', 'https://2gis.ru/yoshkarola/firm/2')->firstOrFail();
        $this->assertSame(PartnerStatus::New, $karkas->status);
        $this->assertNull($karkas->email);
        $this->assertNull($karkas->contacted_at);

        // Повторная загрузка: дублей нет, этап уже начатой переписки не откатывается.
        $lihnis->update(['status' => PartnerStatus::Negotiation, 'note' => 'Ждут условия']);
        $this->actingAs($this->admin())
            ->post('/partners/import', ['file' => $this->csv($csv)])
            ->assertSessionHas('status', 'Загружено: новых 0, обновлено 2, пропущено 1.');

        $this->assertSame(2, Partner::query()->count());
        $lihnis->refresh();
        $this->assertSame(PartnerStatus::Negotiation, $lihnis->status);
        $this->assertSame('Ждут условия', $lihnis->note);
    }

    public function test_import_rejects_wrong_file(): void
    {
        $this->actingAs($this->admin())
            ->post('/partners/import', ['file' => $this->csv("Имя,Телефон\nИван,+79990000000\n")])
            ->assertSessionHasErrors('file');

        $this->actingAs($this->admin())->post('/partners/import', [])->assertSessionHasErrors('file');
        $this->assertSame(0, Partner::query()->count());
    }

    private function csv(string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'partners');
        file_put_contents((string) $path, $content);

        return new UploadedFile((string) $path, 'partnery.csv', 'text/csv', null, true);
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }
}
