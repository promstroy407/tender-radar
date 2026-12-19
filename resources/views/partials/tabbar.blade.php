@php
    $tabs = [
        ['route' => 'home', 'active' => ['home', 'tenders.*', 'estimates.*', 'purchases'], 'label' => 'Тендеры', 'icon' => '<path d="M4 6h16M4 12h16M4 18h10"/>'],
        ['route' => 'deals', 'active' => ['deals', 'deals.*', 'funnel', 'partners', 'partners.*'], 'label' => 'Сделки', 'icon' => '<path d="M9 11l3 3 8-8"/><path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9"/>'],
        ['route' => 'calculator', 'active' => ['calculator', 'calculator.*'], 'label' => 'Калькулятор', 'can' => \App\Models\Estimate::class, 'icon' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 7h8M8 11h2M12 11h2M8 15h2M12 15h2M16 11v6"/>'],
        ['route' => 'design', 'active' => ['design', 'design.*'], 'label' => 'Проекты', 'can' => \App\Models\DesignProject::class, 'icon' => '<path d="M3 21h18M5 21V5l7-2 7 2v16"/><path d="M9 9h2M13 9h2M9 13h2M13 13h2M10 21v-4h4v4"/>'],
        ['route' => 'template', 'active' => ['template'], 'label' => 'Шаблон КП', 'icon' => '<path d="M4 4h16v16H4z"/><path d="M4 8l8 5 8-5"/>'],
        ['route' => 'settings', 'active' => ['settings', 'settings.*', 'prices'], 'label' => 'Настройки', 'icon' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/>'],
    ];
    // Калькулятор и проекты — только тем, у кого есть право manage на раздел.
    $tabs = array_values(array_filter($tabs, fn (array $tab): bool => ! isset($tab['can']) || (auth()->user()?->can('manage', $tab['can']) ?? false)));
@endphp
<nav class="tabbar" aria-label="Разделы" style="grid-template-columns:repeat({{ count($tabs) }}, minmax(0,1fr))">
    @foreach ($tabs as $tab)
        <a href="{{ route($tab['route']) }}" @if (request()->routeIs(...$tab['active'])) aria-current="page" @endif>
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $tab['icon'] !!}</svg>
            {{ $tab['label'] }}
        </a>
    @endforeach
</nav>
