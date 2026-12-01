@php
    $user = auth()->user();
    $role = $user->role?->value ?? 'cashier';

    // Menú por rol; cada grupo es un desplegable
    $menu = ['Ventas' => [
        ['sales.index', 'Historial de ventas'], ['cash.index', 'Caja'], ['customers.index', 'Clientes'],
    ]];
    if (in_array($role, ['admin', 'manager'])) {
        $menu['Inventario'] = [
            ['products.index', 'Productos'], ['categories.index', 'Categorías'], ['inventory.index', 'Stock y kardex'],
            ['purchases.index', 'Compras'], ['suppliers.index', 'Proveedores'],
        ];
        $menu['Reportes'] = [['reports.sales', 'Reporte de ventas'], ['assistant.index', '🎙️ Asistente IA']];
    }
    if ($role === 'admin') {
        $menu['Ajustes'] = [
            ['company.edit', 'Empresa y SUNAT'], ['series.index', 'Series y correlativos'],
            ['users.index', 'Usuarios'], ['assistant.settings.edit', 'Proveedor de IA'],
        ];
    }
@endphp

<nav x-data="{ open: false }" class="border-b border-gray-100 bg-white">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="flex h-16 justify-between">
            <div class="flex items-center gap-1">
                <a href="{{ route('dashboard') }}" class="mr-3 text-lg font-bold text-indigo-700">{{ $user->branch?->company?->trade_name ?: config('app.name') }}</a>

                <div class="hidden items-center gap-1 sm:flex">
                    <a href="{{ route('pos.index') }}" class="rounded bg-green-600 px-3 py-1.5 text-sm font-semibold text-white">Vender</a>

                    @foreach ($menu as $label => $items)
                        <x-dropdown align="left" width="48">
                            <x-slot name="trigger">
                                <button type="button" class="px-2 py-1 text-sm text-gray-700 hover:text-indigo-600">{{ $label }} ▾</button>
                            </x-slot>
                            <x-slot name="content">
                                @foreach ($items as [$route, $text])
                                    <x-dropdown-link :href="route($route)">{{ $text }}</x-dropdown-link>
                                @endforeach
                            </x-slot>
                        </x-dropdown>
                    @endforeach
                </div>
            </div>

            <div class="hidden items-center sm:flex">
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button type="button" class="text-sm text-gray-600 hover:text-gray-900">{{ $user->name }} ▾</button>
                    </x-slot>
                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit')">Mi perfil</x-dropdown-link>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">Cerrar sesión</x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <div class="flex items-center sm:hidden">
                <button type="button" @click="open = !open" class="rounded p-2 text-gray-500 hover:bg-gray-100" aria-label="Menú">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path :class="{ 'hidden': open }" stroke-linecap="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/><path :class="{ 'hidden': !open }" class="hidden" stroke-linecap="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>
    </div>

    {{-- Móvil --}}
    <div x-show="open" x-cloak class="border-t sm:hidden">
        <div class="space-y-1 px-4 py-3">
            <x-responsive-nav-link :href="route('pos.index')">Vender</x-responsive-nav-link>
            @foreach ($menu as $label => $items)
                <p class="px-4 pt-2 text-xs font-semibold uppercase text-gray-400">{{ $label }}</p>
                @foreach ($items as [$route, $text])
                    <x-responsive-nav-link :href="route($route)">{{ $text }}</x-responsive-nav-link>
                @endforeach
            @endforeach
            <p class="px-4 pt-2 text-xs font-semibold uppercase text-gray-400">{{ $user->name }}</p>
            <x-responsive-nav-link :href="route('profile.edit')">Mi perfil</x-responsive-nav-link>
            <form method="POST" action="{{ route('logout') }}">@csrf
                <x-responsive-nav-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">Cerrar sesión</x-responsive-nav-link>
            </form>
        </div>
    </div>
</nav>
