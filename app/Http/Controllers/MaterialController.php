<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\MaterialStore;
use App\Http\Requests\MaterialRequest;
use App\Jobs\RefreshMaterialPrices;
use App\Models\Material;
use App\Services\Estimates\NumberParser;
use App\Services\Materials\MaterialCatalog;
use App\Services\Materials\MaterialPricing;
use App\Services\MoneyFormatter;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** Справочник материалов раздела «Проект»: ссылки на товары и цены с сайтов. */
class MaterialController extends Controller
{
    public function __construct(
        private readonly MaterialCatalog $catalog,
        private readonly MaterialPricing $pricing,
        private readonly NumberParser $numbers,
        private readonly MoneyFormatter $money,
        private readonly Dispatcher $bus,
    ) {}

    public function index(): View
    {
        $materials = Material::query()->with('offers')->orderBy('code')->get();
        $prices = [];
        foreach ($materials as $material) {
            $prices[$material->id] = $this->pricing->price($material);
        }

        return view('materials.index', [
            'materials' => $materials,
            'prices' => $prices,
            'stores' => MaterialStore::cases(),
            'units' => MaterialRequest::UNITS,
            'money' => $this->money,
        ]);
    }

    public function update(MaterialRequest $request, Material $material): RedirectResponse
    {
        $this->catalog->update($material, $request->materialAttributes($this->numbers), $request->offers($this->numbers));

        return redirect()->to(route('materials').'#material-'.$material->id)->with('status', 'Сохранено: '.$material->name.'.');
    }

    public function refresh(): RedirectResponse
    {
        $this->bus->dispatch(new RefreshMaterialPrices);

        return redirect()->route('materials')->with('status', 'Обновление цен запущено: по 3 секунды на ссылку. Обновите страницу через пару минут.');
    }
}
