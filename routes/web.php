<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\TelegramLoginController;
use App\Http\Controllers\AutoOfferController;
use App\Http\Controllers\CalculatorController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\ContractDocumentsController;
use App\Http\Controllers\DealController;
use App\Http\Controllers\DesignProjectController;
use App\Http\Controllers\EisSettingsController;
use App\Http\Controllers\EstimateController;
use App\Http\Controllers\FunnelController;
use App\Http\Controllers\KpTemplateController;
use App\Http\Controllers\MailSettingsController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\MaterialsController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\PriceController;
use App\Http\Controllers\PurchaseNoticeController;
use App\Http\Controllers\SearchSettingsController;
use App\Http\Controllers\TelegramSettingsController;
use App\Http\Controllers\TelegramWebhookController;
use App\Http\Controllers\TenderController;
use App\Http\Middleware\VerifyTelegramWebhookSecret;
use App\Models\Contract;
use App\Models\Deal;
use App\Models\DesignProject;
use App\Models\Estimate;
use App\Models\Material;
use App\Models\Offer;
use App\Models\PurchaseNotice;
use App\Models\Setting;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'store']);
    // Вход без пароля: ссылка от бота в Telegram владельца (19.12.2026).
    Route::post('login/telegram', [TelegramLoginController::class, 'send'])->name('login.telegram.send');
    Route::get('login/telegram/{token}', [TelegramLoginController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{48}')
        ->name('login.telegram');
    Route::post('login/telegram/{token}', [TelegramLoginController::class, 'enter'])
        ->where('token', '[A-Za-z0-9]{48}')
        ->name('login.telegram.enter');
});

Route::middleware('auth')->group(function (): void {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    // Экраны по макету: Тендеры → Карточка → Сделки, Шаблон КП, Настройки.
    Route::get('/', [TenderController::class, 'index'])->name('home');
    Route::get('tenders/{contract}', [TenderController::class, 'show'])
        ->can('view', 'contract')
        ->name('tenders.show');

    // Проба автоотправки писем победителям: кому ушло бы письмо, ничего не отправляет.
    Route::get('auto-offers', [AutoOfferController::class, 'index'])
        ->middleware('can:viewAny,'.Contract::class)
        ->name('auto-offers');
    // Включить / выключить автоотправку — только администратор.
    Route::post('auto-offers/enabled', [AutoOfferController::class, 'enable'])
        ->middleware('can:update,'.Setting::class)
        ->name('auto-offers.enable');
    Route::delete('auto-offers/enabled', [AutoOfferController::class, 'disable'])
        ->middleware('can:update,'.Setting::class)
        ->name('auto-offers.disable');

    // Закупки по увлажнению: победителя ещё нет, заявки принимаются.
    Route::get('purchases', [PurchaseNoticeController::class, 'index'])
        ->middleware('can:viewAny,'.PurchaseNotice::class)
        ->name('purchases');

    Route::prefix('tenders/{contract}')->name('offers.')
        ->middleware(['can:view,contract', 'can:create,'.Offer::class])
        ->controller(OfferController::class)
        ->group(function (): void {
            Route::post('email', 'email')->name('email');
            Route::post('messenger', 'messenger')->name('messenger');
            Route::post('dismiss', 'dismiss')->name('dismiss');
        });

    // Быстрая смета тендера — для себя: работа по нашему прайсу, материалы из сметы заказчика.
    Route::middleware('can:manage,'.Estimate::class)->group(function (): void {
        Route::get('tenders/{contract}/estimate', [EstimateController::class, 'show'])->name('estimates.show');
        Route::post('tenders/{contract}/documents', [ContractDocumentsController::class, 'fetch'])->name('tenders.documents.fetch');
        Route::post('tenders/{contract}/documents/estimate', [ContractDocumentsController::class, 'toEstimate'])->name('tenders.documents.estimate');
        Route::post('tenders/{contract}/estimate/files', [EstimateController::class, 'upload'])->name('estimates.upload');
        Route::get('tenders/{contract}/estimate/export', [EstimateController::class, 'export'])->name('estimates.export');
        Route::get('tenders/{contract}/materials', [MaterialsController::class, 'show'])->name('estimates.materials');
        Route::post('tenders/{contract}/materials/reread', [MaterialsController::class, 'reread'])->name('estimates.materials.reread');

        Route::get('calculator', [CalculatorController::class, 'index'])->name('calculator');
        Route::post('calculator', [CalculatorController::class, 'store'])->name('calculator.store');
        Route::get('calculator/{estimate}', [CalculatorController::class, 'show'])->name('calculator.show');
        Route::post('calculator/{estimate}/files', [CalculatorController::class, 'upload'])->name('calculator.upload');
        Route::delete('calculator/{estimate}', [CalculatorController::class, 'destroy'])->name('calculator.destroy');
        Route::get('calculator/{estimate}/export', [EstimateController::class, 'exportCalculation'])->name('calculator.export');
        Route::get('calculator/{estimate}/materials', [MaterialsController::class, 'showCalculation'])->name('calculator.materials');
        Route::post('calculator/{estimate}/materials/reread', [MaterialsController::class, 'rereadCalculation'])->name('calculator.materials.reread');
        Route::post('estimate-files/{file}/reparse', [EstimateController::class, 'reparse'])->name('estimates.files.reparse');
        Route::get('estimate-files/{file}/text', [EstimateController::class, 'text'])->name('estimates.files.text');
        Route::delete('estimate-files/{file}', [EstimateController::class, 'destroyFile'])->name('estimates.files.destroy');
        Route::put('estimate-lines/{line}', [EstimateController::class, 'updateLine'])->name('estimates.lines.update');
        Route::post('estimates/{estimate}/lines', [EstimateController::class, 'storeLine'])->name('estimates.lines.store');

        Route::get('prices', [PriceController::class, 'index'])->name('prices');
        Route::get('prices/new', [PriceController::class, 'create'])->name('prices.create');
        Route::post('prices', [PriceController::class, 'store'])->name('prices.store');
        Route::put('prices/{item}', [PriceController::class, 'update'])->name('prices.update');
    });

    // Справочник материалов раздела «Проект»: ссылки на магазины и цены с сайтов.
    Route::middleware('can:viewAny,'.Material::class)->controller(MaterialController::class)->group(function (): void {
        Route::get('materials', 'index')->name('materials');
        Route::put('materials/{material}', 'update')->name('materials.update');
        Route::post('materials/refresh', 'refresh')->name('materials.refresh');
    });

    // Сделки: тендеры и заявки клиентов в одной воронке.
    // Раздел «Проект»: планы, расстановка оборудования, дальше — расчёт. Только администраторы.
    Route::middleware('can:manage,'.DesignProject::class)->controller(DesignProjectController::class)->group(function (): void {
        Route::get('design', 'index')->name('design');
        Route::post('design', 'store')->name('design.store');
        Route::get('design/{project}', 'show')->name('design.show');
        Route::delete('design/{project}', 'destroy')->name('design.destroy');
        Route::post('design/{project}/estimate', 'toEstimate')->name('design.estimate');
        Route::post('design/{project}/blank-floors', 'addBlankFloor')->name('design.floors.blank');
        Route::post('design/{project}/documents', 'addDocument')->name('design.documents.store');
        Route::get('design-documents/{document}/pages/{page}', 'documentPage')->whereNumber('page')->name('design.documents.page');
        Route::post('design-documents/{document}/floors', 'floorFromDocument')->name('design.documents.floor');
        Route::delete('design-documents/{document}', 'destroyDocument')->name('design.documents.destroy');
        Route::get('design-floors/{floor}', 'editFloor')->name('design.floors.edit');
        Route::put('design-floors/{floor}/layout', 'saveLayout')->name('design.floors.layout');
        Route::put('design-floors/{floor}/frame', 'frameFloor')->name('design.floors.frame');
        Route::put('design-floors/{floor}/routes/{group}', 'saveRoute')->whereNumber('group')->name('design.floors.route');
        Route::delete('design-floors/{floor}/routes/{group}', 'resetRoute')->whereNumber('group')->name('design.floors.route.reset');
        Route::put('design-floors/{floor}/drawing-scale', 'drawingScale')->name('design.floors.scale');
        Route::get('design/{project}/sheets.pdf', 'sheets')->name('design.sheets');
        Route::get('design-floors/{floor}/image', 'image')->name('design.floors.image');
        Route::delete('design-floors/{floor}', 'destroyFloor')->name('design.floors.destroy');
    });

    Route::get('deals', [DealController::class, 'index'])->name('deals');
    Route::get('funnel', FunnelController::class)->name('funnel');
    Route::get('deals/{deal}', [DealController::class, 'show'])->can('view', 'deal')->name('deals.show');
    Route::put('deals/{deal}/status', [DealController::class, 'updateStatus'])->name('deals.status');
    Route::put('deals/{deal}', [DealController::class, 'update'])->name('deals.update');
    Route::delete('deals/{deal}', [DealController::class, 'destroy'])->can('delete', 'deal')->name('deals.destroy');
    // Партнёры по увлажнению: дизайнеры, строители, климатические компании (19.12.2026).
    Route::get('partners', [PartnerController::class, 'index'])->name('partners');
    Route::post('partners/import', [PartnerController::class, 'import'])->name('partners.import');
    Route::get('partners/{partner}', [PartnerController::class, 'show'])->can('view', 'partner')->name('partners.show');
    Route::put('partners/{partner}/status', [PartnerController::class, 'updateStatus'])->name('partners.status');
    Route::put('partners/{partner}', [PartnerController::class, 'update'])->name('partners.update');

    // Старый адрес экрана «В работе» — на случай закладок.
    Route::redirect('work', 'deals')->middleware('can:viewAny,'.Deal::class);

    Route::middleware('can:update,'.Setting::class)->group(function (): void {
        Route::get('template', [KpTemplateController::class, 'edit'])->name('template');
        Route::put('template', [KpTemplateController::class, 'update'])->name('template.update');

        Route::get('settings', [SearchSettingsController::class, 'edit'])->name('settings');
        Route::put('settings', [SearchSettingsController::class, 'update'])->name('settings.update');
        Route::post('settings/normatives', [SearchSettingsController::class, 'syncNormatives'])->name('settings.normatives');
        Route::post('settings/demo', [SearchSettingsController::class, 'loadDemo'])->name('settings.demo');
        Route::delete('settings/demo', [SearchSettingsController::class, 'removeDemo'])->name('settings.demo.remove');
    });

    Route::prefix('settings/eis')->name('settings.eis')
        ->middleware('can:update,'.Setting::class)
        ->controller(EisSettingsController::class)
        ->group(function (): void {
            Route::get('/', 'edit');
            Route::put('/', 'update')->name('.update');
            Route::post('probe', 'probe')->name('.probe');
            Route::post('import', 'import')->name('.import');
        });

    Route::prefix('settings/mail')->name('settings.mail')
        ->middleware('can:update,'.Setting::class)
        ->controller(MailSettingsController::class)
        ->group(function (): void {
            Route::get('/', 'edit');
            Route::put('/', 'update')->name('.update');
            Route::post('test', 'test')->name('.test');
        });

    Route::prefix('settings/telegram')->name('settings.telegram')
        ->middleware('can:update,'.Setting::class)
        ->controller(TelegramSettingsController::class)
        ->group(function (): void {
            Route::get('/', 'edit');
            Route::put('/', 'update')->name('.update');
            Route::post('check', 'check')->name('.check');
            Route::post('webhook', 'setWebhook')->name('.webhook');
            Route::post('owner', 'linkOwner')->name('.owner');
            Route::delete('owner', 'unlinkOwner')->name('.owner.destroy');
        });
});

// JSON API для Mini App и браузерной версии. Доступ только после входа.
Route::prefix('api')->middleware('auth')->name('api.')->group(function (): void {
    Route::get('contracts', [ContractController::class, 'index'])
        ->name('contracts.index');

    Route::get('contracts/{contract}', [ContractController::class, 'show'])
        ->can('view', 'contract')
        ->name('contracts.show');
});

// Входящие обновления бота. Защита — секрет из setWebhook в заголовке запроса.
Route::post('telegram/webhook', TelegramWebhookController::class)
    ->middleware(VerifyTelegramWebhookSecret::class)
    ->name('telegram.webhook');
