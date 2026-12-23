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

        <div id="session-ended" hidden class="fixed inset-x-0 top-0 z-50 bg-red-700 px-4 py-3 text-center text-white" role="alert">
            Tu sesión terminó. <a href="{{ route('login') }}" target="_blank" class="font-semibold underline">Ingresa de nuevo aquí</a> y regresa a esta pestaña: lo que escribiste sigue en pantalla.
        </div>

        <script>
            // La sesión no vence mientras alguien usa la pantalla. Tras 12 horas sin tocarla, o con la pantalla apagada, sí vence.
            (function () {
                const meta = document.querySelector('meta[name="csrf-token"]'), banner = document.getElementById('session-ended'), send = window.fetch.bind(window);
                let used = Date.now(), last = Date.now();

                // Los envíos usan siempre el código vigente, aunque la página se haya abierto hace horas
                window.fetch = (url, o) => send(url, o && o.headers && o.headers['X-CSRF-TOKEN'] ? { ...o, headers: { ...o.headers, 'X-CSRF-TOKEN': meta.content } } : o);

                async function keep() {
                    if (document.hidden || Date.now() - used > 12 * 3600 * 1000) return;
                    last = Date.now();
                    try {
                        const r = await send(@js(route('session.keep', [], false)), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' });
                        if (r.status === 401) { banner.hidden = false; return; }
                        if (!r.ok) return;
                        const { token } = await r.json();
                        banner.hidden = true;
                        if (token && token !== meta.content) {
                            meta.content = token;
                            document.querySelectorAll('input[name="_token"]').forEach(i => { i.value = token; });
                        }
                    } catch (e) {} // sin conexión: se intenta de nuevo después
                }
                ['click', 'keydown', 'touchstart'].forEach(n => document.addEventListener(n, () => { used = Date.now(); }, { passive: true }));
                document.addEventListener('visibilitychange', () => {
                    if (!document.hidden && (!banner.hidden || Date.now() - last > 60000)) { used = Date.now(); keep(); }
                });
                window.addEventListener('pageshow', e => { if (e.persisted) keep(); });
                setInterval(keep, 10 * 60 * 1000);
            })();

            // Ticketera Bluetooth vinculada a la tablet o celular: se imprime con la app RawBT (Android).
            // Si la app no está instalada, Android abre la Play Store para instalarla.
            window.rawbt = function (job) {
                if (!job) return;
                window.location.href = /android/i.test(navigator.userAgent)
                    ? 'intent:base64,' + job + '#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;'
                    : 'rawbt:base64,' + job;
            };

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
