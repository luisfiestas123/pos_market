<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-cream font-sans text-gray-900 antialiased">
        {{-- El menú lateral va abierto en todas las pantallas y contraído (solo íconos) en el punto de venta --}}
        @php($isPos = request()->routeIs('pos.index'))

        <div x-data="shell(@js($isPos))" x-cloak class="min-h-screen">
            @include('layouts.navigation')

            <div :class="collapsed ? 'lg:pl-[4.5rem]' : 'lg:pl-64'" class="transition-[padding] duration-200">
                <!-- Page Heading -->
                @isset($header)
                    <header class="border-b border-stone-200 bg-white">
                        <div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">
                            {{ $header }}
                        </div>
                    </header>
                @endisset

                <!-- Page Content -->
                <main>
                    {{ $slot }}
                </main>
            </div>
        </div>

        <script>
            // Estado del menú lateral. En el POS parte contraído y en las demás pantallas abierto;
            // si el usuario lo cambia, se recuerda por separado para el POS y para el resto.
            function shell(isPos) {
                const key = isPos ? 'sidebar_pos_expanded' : 'sidebar_collapsed';
                let saved = null;
                try { saved = localStorage.getItem(key); } catch (e) {}

                return {
                    drawer: false, // cajón del menú en celular
                    collapsed: isPos ? saved !== '1' : saved === '1',
                    toggle() {
                        this.collapsed = !this.collapsed;
                        try {
                            localStorage.setItem(key, isPos ? (this.collapsed ? '0' : '1') : (this.collapsed ? '1' : '0'));
                        } catch (e) {}
                    },
                };
            }
        </script>
    </body>
</html>
