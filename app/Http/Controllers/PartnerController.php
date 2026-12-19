<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PartnerKind;
use App\Enums\PartnerStatus;
use App\Http\Requests\PartnerImportRequest;
use App\Http\Requests\PartnerIndexRequest;
use App\Http\Requests\PartnerStatusRequest;
use App\Http\Requests\PartnerUpdateRequest;
use App\Models\Partner;
use App\Services\MessengerLinkBuilder;
use App\Services\PartnerService;
use App\Services\PartnerTexts;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * Экран «Партнёры»: фирмы, которым предлагаем рекомендовать системы увлажнения, по этапам.
 */
class PartnerController extends Controller
{
    public function __construct(
        private readonly PartnerService $partners,
        private readonly PartnerTexts $texts,
        private readonly MessengerLinkBuilder $links,
    ) {}

    public function index(PartnerIndexRequest $request): View
    {
        $status = $request->status();
        $kind = $request->kind();
        $region = $request->region();

        return view('partners.index', [
            'status' => $status,
            'kind' => $kind,
            'region' => $region,
            'statuses' => PartnerStatus::cases(),
            'kinds' => PartnerKind::cases(),
            'regions' => $this->partners->regions(),
            'counts' => $this->partners->counts($kind, $region),
            'items' => $this->partners->list($status, $kind, $region),
        ]);
    }

    public function show(Partner $partner): View
    {
        $phone = $partner->whatsappPhone();

        return view('partners.show', [
            'partner' => $partner,
            'statuses' => PartnerStatus::cases(),
            'question' => $this->texts->question(),
            'offer' => $this->texts->offer(),
            'whatsappQuestion' => $this->links->whatsapp($phone, $this->texts->question()),
            'whatsappOffer' => $this->links->whatsapp($phone, $this->texts->offer()),
        ]);
    }

    public function updateStatus(PartnerStatusRequest $request, Partner $partner): RedirectResponse
    {
        $this->partners->changeStatus($partner, $request->status());

        return redirect()->route('partners.show', $partner)->with('status', 'Этап: «'.$partner->status->label().'».');
    }

    public function update(PartnerUpdateRequest $request, Partner $partner): RedirectResponse
    {
        $this->partners->update($partner, $request->toChange());

        return redirect()->route('partners.show', $partner)->with('status', 'Сохранено.');
    }

    public function import(PartnerImportRequest $request): RedirectResponse
    {
        $file = $request->file('file');
        $path = is_array($file) ? null : $file?->getRealPath();

        if (! is_string($path)) {
            return back()->withErrors(['file' => 'Файл не загрузился, попробуйте ещё раз.']);
        }

        try {
            $result = $this->partners->import($path);
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('partners')->with(
            'status',
            "Загружено: новых {$result->created}, обновлено {$result->updated}, пропущено {$result->skipped}.",
        );
    }
}
