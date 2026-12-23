@php
    $user = auth()->user();
    $role = $user->role?->value ?? 'cashier';

    // Menú por rol (los mismos grupos y permisos de siempre)
    $menu = ['Ventas' => [
        ['sales.index', 'Historial de ventas'], ['cash.index', 'Caja'], ['customers.index', 'Clientes'],
    ]];
    if (config('casamarket.orders_enabled')) {
        array_unshift($menu['Ventas'], ['orders.index', 'Pedidos'], ['intakes.index', 'Ingreso al taller']);
    }
    if (in_array($role, ['admin', 'manager'])) {
        $menu['Inventario'] = [
            ['products.index', 'Productos'], ['categories.index', 'Categorías'], ['inventory.index', 'Stock y kardex'],
            ['labels.index', 'Etiquetas'],
            ['purchases.index', 'Compras'], ['suppliers.index', 'Proveedores'],
        ];
        if (config('casamarket.production_enabled')) {
            array_unshift($menu['Inventario'], ['production.index', 'Entrada al almacén']);
        }
        $menu['Reportes'] = [['reports.sales', 'Reporte de ventas'], ['assistant.index', 'Asistente IA']];
    }
    if ($role === 'admin') {
        $menu['Ajustes'] = [
            ['company.edit', 'Empresa y SUNAT'], ['series.index', 'Series y correlativos'],
            ['users.index', 'Usuarios'], ['assistant.settings.edit', 'Proveedor de IA'], ['printer.edit', 'Impresoras'],
        ];
        if (config('casamarket.orders_enabled')) {
            array_splice($menu['Ajustes'], 1, 0, [['billing.edit', 'Cobros y mensajes'], ['design.edit', 'Diseño del pedido']]);
        }
        if (\App\Services\DatabaseReset::allowed()) {
            $menu['Ajustes'][] = ['system.reset.edit', 'Reiniciar datos'];
        }
    }

    // Modo simple: grupos por tarea (mismos permisos). Categorías no aparece: el tipo se elige al crear el producto
    $simple = (bool) config('casamarket.simple_mode');
    if ($simple) {
        $all = collect($menu)->flatten(1)->keyBy(0);
        $all['pos.index'] = ['pos.index', 'Venta rápida'];
        if (in_array($role, ['admin', 'manager'])) {
            $all['accounts.index'] = ['accounts.index', 'Cuentas'];
        }
        $pick = fn (array $routes) => collect($routes)->filter(fn ($r) => $all->has($r))->map(fn ($r) => $all[$r])->values()->all();
        $menu = array_filter([
            'Ventas' => $pick(['orders.index', 'intakes.index', 'pos.index', 'customers.index', 'sales.index']),
            'Almacén' => $pick(['products.index', 'production.index', 'inventory.index', 'labels.index']),
            'Dinero' => $pick(['cash.index', 'accounts.index', 'assistant.index']),
            'Compras y reportes' => $pick(['purchases.index', 'suppliers.index', 'reports.sales']),
            'Ajustes' => $menu['Ajustes'] ?? [],
        ]);
    }
    $mainRoute = $simple && config('casamarket.orders_enabled') ? 'orders.create' : 'pos.index';
    $mainLabel = $mainRoute === 'orders.create' ? 'Nuevo pedido' : 'Vender';

    // Íconos (trazos de 24x24) por ruta
    $icons = [
        'dashboard' => '<path d="M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10"/>',
        'pos' => '<path d="M3 4h3l2.5 11h9.5l2-8H7M9 20h.01M17 20h.01"/>',
        'pos.index' => '<path d="M3 4h3l2.5 11h9.5l2-8H7M9 20h.01M17 20h.01"/>',
        'billing.edit' => '<path d="M3 6h18v12H3zM3 10h18M7 15h4"/>',
        'design.edit' => '<path d="M4 4h16v6H4zM4 14h7v6H4zM15 14h5v6h-5z"/>',
        'accounts.index' => '<path d="M4 20V10M10 20V4M16 20v-7M21 20H3"/>',
        'orders.index' => '<path d="M9 4h6v3H9zM15 5h3a1 1 0 011 1v14a1 1 0 01-1 1H6a1 1 0 01-1-1V6a1 1 0 011-1h3M9 12h6M9 16h4"/>',
        'intakes.index' => '<path d="M5 4h14v16H5zM8 9l1.5 1.5L12 8M14 9h3M8 15l1.5 1.5L12 14M14 15h3"/>',
        'sales.index' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3zM9 8h6M9 12h6"/>',
        'cash.index' => '<rect x="3" y="7" width="18" height="10" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
        'customers.index' => '<circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-4 3-6 7-6s7 2 7 6M17 5a3.5 3.5 0 010 7M18 14c2.5.6 4 2.5 4 6"/>',
        'products.index' => '<path d="M3 7l9-4 9 4-9 4-9-4zM3 7v10l9 4 9-4V7M12 11v10"/>',
        'categories.index' => '<path d="M3 12V4h8l10 10-8 8L3 12z"/><circle cx="7.5" cy="8.5" r="1"/>',
        'inventory.index' => '<path d="M12 3l9 5-9 5-9-5 9-5zM3 12.5l9 5 9-5M3 17l9 5 9-5"/>',
        'production.index' => '<path d="M12 3v12M7 10l5 5 5-5M4 20h16"/>',
        'labels.index' => '<path d="M4 6v12M7 6v12M11 6v12M14 6v12M17 6v12M20 6v12"/>',
        'purchases.index' => '<path d="M6 7h12l1 13H5L6 7zM9 7a3 3 0 016 0"/>',
        'suppliers.index' => '<path d="M2 6h11v10H2zM13 10h4l3 3v3h-7"/><circle cx="6" cy="18" r="1.5"/><circle cx="17" cy="18" r="1.5"/>',
        'reports.sales' => '<path d="M4 20V10M10 20V4M16 20v-8M22 20H2"/>',
        'assistant.index' => '<path d="M4 5h16v11H9l-5 4V5z"/>',
        'company.edit' => '<path d="M4 21V5l8-2v18M12 9l8 2v10M8 9h.01M8 13h.01M8 17h.01M16 15h.01M16 18h.01"/>',
        'series.index' => '<path d="M5 9h14M5 15h14M10 4L8 20M16 4l-2 16"/>',
        'users.index' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 21c0-4 3-6 7-6s7 2 7 6"/>',
        'assistant.settings.edit' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
        'printer.edit' => '<path d="M6 9V3h12v6M6 18H4v-7h16v7h-2M7 14h10v7H7z"/>',
        'system.reset.edit' => '<path d="M4 4v6h6M20 20v-6h-6M5.6 15a8 8 0 0013.6 2M18.4 9A8 8 0 004.8 7"/>',
        'profile' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 21c0-4 3-6 7-6s7 2 7 6"/>',
        'logout' => '<path d="M10 4H5v16h5M15 8l4 4-4 4M19 12H9"/>',
        'dot' => '<circle cx="12" cy="12" r="3"/>',
    ];
    $svg = fn (string $inner) => '<svg class="h-5 w-5 flex-none" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">'.$inner.'</svg>';

    // La opción activa: las rutas de recursos (products.index, products.edit…) cuentan como la misma sección
    $isActive = function (string $route): bool {
        if ($route === 'assistant.index') {
            return request()->routeIs('assistant.index');
        }
        $pattern = str_ends_with($route, '.index') ? \Illuminate\Support\Str::before($route, '.').'.*' : $route.'*';

        return request()->routeIs($pattern);
    };

    // Grupo que se muestra abierto: el de la pantalla actual (o el único grupo, como el del cajero)
    $activeGroup = '';
    foreach ($menu as $label => $items) {
        foreach ($items as [$route]) {
            if ($isActive($route)) {
                $activeGroup = $label;
                break 2;
            }
        }
    }
    if ($activeGroup === '' && count($menu) === 1) {
        $activeGroup = (string) array_key_first($menu);
    }

    // En modo simple lo diario queda siempre abierto; lo demás se abre al tocarlo
    $openGroups = array_values(array_intersect(array_keys($menu), [...($simple ? ['Ventas', 'Almacén', 'Dinero'] : []), $activeGroup]));

    $company = $user->branch?->company?->trade_name ?: config('app.name');
    $roleLabel = ['admin' => 'Administrador', 'manager' => 'Encargado', 'cashier' => 'Cajero'][$role] ?? $role;
    $initials = collect(explode(' ', trim($user->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
@endphp

{{-- Barra superior: solo en celular y tablet --}}
<div class="sticky top-0 z-30 flex h-14 items-center gap-3 border-b border-stone-200 bg-white px-4 lg:hidden">
    <button type="button" @click="drawer = true" class="rounded p-2 text-gray-600 hover:bg-gray-100" aria-label="Abrir menú">
        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>
    <span class="truncate font-bold text-ink">{{ $company }}</span>
    <a href="{{ route($mainRoute) }}" class="ml-auto flex-none rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-ink">{{ $mainLabel }}</a>
</div>

{{-- Fondo oscuro detrás del cajón (celular y tablet) --}}
<div x-show="drawer" x-cloak @click="drawer = false" class="fixed inset-0 z-40 bg-black/50 lg:hidden"></div>

<aside :class="[drawer ? 'translate-x-0' : '-translate-x-full', collapsed ? 'lg:w-[4.5rem]' : 'lg:w-64']"
       class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col overflow-hidden bg-ink text-slate-300 transition-all duration-200 lg:translate-x-0">

    {{-- Marca --}}
    <div class="flex h-14 flex-none items-center justify-between gap-2 px-4" :class="collapsed ? 'lg:justify-center lg:px-0' : ''">
        <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3" title="{{ $company }}">
            <span class="flex h-9 w-9 flex-none items-center justify-center rounded-lg bg-brand text-lg font-bold text-ink">{{ mb_strtoupper(mb_substr($company, 0, 1)) }}</span>
            <span :class="collapsed ? 'lg:hidden' : ''" class="truncate text-base font-bold text-white">{{ $company }}</span>
        </a>
        <button type="button" @click="drawer = false" class="rounded p-2 text-slate-400 hover:bg-ink-700 hover:text-white lg:hidden" aria-label="Cerrar menú">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>

    {{-- Opciones. Los grupos se abren y cierran; la barra de desplazamiento nunca se ve (ver .sidebar-scroll en app.css) --}}
    <nav x-data="{ open: @js($openGroups), many: @js($simple), toggleGroup(g) { const on = this.open.includes(g); this.open = this.many ? (on ? this.open.filter(x => x !== g) : [...this.open, g]) : (on ? [] : [g]); } }" class="sidebar-scroll min-h-0 flex-1 overflow-y-auto px-3 pb-2" aria-label="Menú principal">
        {{-- Vender --}}
        <a href="{{ route($mainRoute) }}" title="{{ $mainLabel }}"
           :class="collapsed ? 'lg:justify-center lg:px-0' : ''"
           class="flex items-center gap-3 rounded-lg bg-brand px-3 py-2 text-sm font-semibold text-ink hover:bg-amber-300">
            {!! $svg($icons['pos']) !!}
            <span :class="collapsed ? 'lg:hidden' : ''">{{ $mainLabel }}</span>
        </a>

        {{-- Dashboard --}}
        @php($active = request()->routeIs('dashboard'))
        <a href="{{ route('dashboard') }}" title="{{ $simple ? 'Inicio' : 'Resumen' }}"
           :class="collapsed ? 'lg:justify-center lg:px-0' : ''"
           @class(['mt-1 flex items-center gap-3 rounded-lg px-3 py-1.5 text-sm transition-colors', 'bg-brand font-semibold text-ink' => $active, 'text-slate-300 hover:bg-ink-700 hover:text-white' => ! $active])
           @if ($active) aria-current="page" @endif>
            {!! $svg($icons['dashboard']) !!}
            <span :class="collapsed ? 'lg:hidden' : ''">{{ $simple ? 'Inicio' : 'Resumen' }}</span>
        </a>

        {{-- Grupos por rol --}}
        @foreach ($menu as $label => $items)
            <div class="mt-1">
                <button type="button" @click="toggleGroup(@js($label))"
                        :class="collapsed ? 'lg:hidden' : ''" :aria-expanded="open.includes(@js($label))"
                        class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-[11px] font-semibold uppercase tracking-wider text-slate-400 hover:text-white">
                    <span>{{ $label }}</span>
                    <svg class="h-4 w-4 transition-transform" :class="open.includes(@js($label)) ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                </button>
                {{-- Con el menú contraído (solo íconos) se muestran todos, separados por una línea --}}
                <div x-show="collapsed" class="mx-3 my-2 hidden border-t border-white/10 lg:block"></div>

                <div x-show="open.includes(@js($label))" :class="collapsed ? 'lg:!block' : ''" class="space-y-0.5">
                    @foreach ($items as [$route, $text])
                        @php($active = $isActive($route))
                        <a href="{{ route($route) }}" title="{{ $text }}"
                           :class="collapsed ? 'lg:justify-center lg:px-0' : ''"
                           @class(['flex items-center gap-3 rounded-lg px-3 py-1.5 text-sm transition-colors', 'bg-brand font-semibold text-ink' => $active, 'text-slate-300 hover:bg-ink-700 hover:text-white' => ! $active])
                           @if ($active) aria-current="page" @endif>
                            {!! $svg($icons[$route] ?? $icons['dot']) !!}
                            <span :class="collapsed ? 'lg:hidden' : ''" class="truncate">{{ $text }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach
    </nav>

    {{-- Pie: usuario y una sola fila de botones (perfil, salir, contraer) --}}
    <div class="flex-none border-t border-white/10 p-3">
        <div class="flex items-center gap-3 rounded-lg bg-ink-700 p-2" :class="collapsed ? 'lg:justify-center lg:bg-transparent lg:p-0' : ''" title="{{ $user->name }} · {{ $roleLabel }}">
            <div class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-brand text-sm font-bold text-ink">{{ $initials }}</div>
            <div :class="collapsed ? 'lg:hidden' : ''" class="min-w-0 leading-tight">
                <div class="truncate text-sm font-medium text-white">{{ $user->name }}</div>
                <div class="text-xs text-slate-400">{{ $roleLabel }}</div>
            </div>
        </div>

        <div class="mt-2 flex gap-1" :class="collapsed ? 'lg:flex-col lg:items-center' : ''">
            <a href="{{ route('profile.edit') }}" title="Mi perfil" aria-label="Mi perfil"
               :class="collapsed ? 'lg:w-9 lg:flex-none' : ''"
               class="flex h-9 flex-1 items-center justify-center gap-2 rounded-lg text-sm text-slate-300 hover:bg-ink-700 hover:text-white">
                {!! $svg($icons['profile']) !!}
                <span :class="collapsed ? 'lg:hidden' : ''">Perfil</span>
            </a>

            <form method="POST" action="{{ route('logout') }}" class="flex flex-1" :class="collapsed ? 'lg:flex-none' : ''">
                @csrf
                <button type="submit" title="Cerrar sesión" aria-label="Cerrar sesión"
                        :class="collapsed ? 'lg:w-9' : ''"
                        class="flex h-9 w-full items-center justify-center gap-2 rounded-lg text-sm text-slate-300 hover:bg-ink-700 hover:text-white">
                    {!! $svg($icons['logout']) !!}
                    <span :class="collapsed ? 'lg:hidden' : ''">Salir</span>
                </button>
            </form>

            <button type="button" @click="toggle()" :title="collapsed ? 'Expandir menú' : 'Contraer menú'" aria-label="Contraer o expandir el menú"
                    class="hidden h-9 w-9 flex-none items-center justify-center rounded-lg text-slate-300 hover:bg-ink-700 hover:text-white lg:flex">
                <svg class="h-5 w-5 transition-transform" :class="collapsed ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M11 17l-5-5 5-5M18 17l-5-5 5-5"/></svg>
            </button>
        </div>
    </div>
</aside>