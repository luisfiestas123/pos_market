<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-bold text-ink">Punto de venta <span class="text-sm font-normal text-gray-500">· caja abierta {{ $session->opened_at->format('d/m H:i') }}</span></h2>
    </x-slot>

    {{-- Solo admin y encargado pueden registrar o completar productos desde la caja --}}
    @php($canRegister = in_array(auth()->user()->role->value, ['admin', 'manager'], true))

    {{-- pb-28 en celular: deja sitio a la barra "Ver carrito" para que no tape el último producto --}}
    <div class="mx-auto max-w-screen-2xl p-4 pb-28 md:pb-4" x-data="pos()" x-init="init()">
        @include('partials.flash')
        <div x-show="ok" x-cloak class="mb-4 rounded-lg bg-green-100 px-4 py-2 text-green-800" x-text="ok"></div>
        <div x-show="error" x-cloak class="mb-4 rounded-lg bg-red-100 px-4 py-2 text-red-800" x-text="error"></div>

        {{--
            Celular (< 768 px): una columna; el carrito es un panel que sube desde abajo.
            Tablet (768 a 1023 px): productos y carrito lado a lado.
            Escritorio (>= 1024 px): igual, con el carrito más ancho.
            grid-cols-1 y min-w-0 evitan que una fila ancha (como las categorías) ensanche toda la pantalla.
        --}}
        <div class="grid grid-cols-1 items-start gap-4 md:grid-cols-[minmax(0,1fr)_21rem] lg:grid-cols-[minmax(0,1fr)_26rem]">
            {{-- Productos --}}
            <section class="min-w-0">
                <div class="mb-3 flex gap-2">
                <div class="relative min-w-0 flex-1">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                    <input x-ref="search" x-model="q" @input.debounce.250ms="search()" @keydown.enter.prevent="enter()"
                           placeholder="Escanea el código o busca por nombre…" autofocus
                           class="w-full rounded-xl border-stone-300 py-3 pl-11 text-base shadow-sm focus:border-indigo-500 focus:ring-indigo-500 md:text-lg">
                </div>
                <button type="button" x-show="window.CameraScanner && CameraScanner.visible()" @click="scanWithCamera()" title="Leer código con la cámara" aria-label="Leer código con la cámara"
                        class="flex w-14 flex-none items-center justify-center rounded-xl border border-stone-300 bg-white text-ink shadow-sm"><svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V5a1 1 0 011-1h3M16 4h3a1 1 0 011 1v3M20 16v3a1 1 0 01-1 1h-3M8 20H5a1 1 0 01-1-1v-3M8 8v8M11 8v8M13.5 8v8M16 8v8"/></svg></button>
                </div>

                {{-- Categorías --}}
                <div class="-mx-1 mb-3 flex gap-2 overflow-x-auto px-1 pb-1" x-show="categories.length">
                    <button type="button" @click="setCat('')"
                            :class="cat === '' ? 'border-ink bg-ink text-white' : 'border-stone-300 bg-white text-gray-700 hover:bg-stone-50'"
                            class="flex-none whitespace-nowrap rounded-full border px-4 py-1.5 text-sm font-medium">Todas</button>
                    <template x-for="c in categories" :key="c.id">
                        <button type="button" @click="setCat(c.id)" x-text="c.name"
                                :class="cat === c.id ? 'border-ink bg-ink text-white' : 'border-stone-300 bg-white text-gray-700 hover:bg-stone-50'"
                                class="flex-none whitespace-nowrap rounded-full border px-4 py-1.5 text-sm font-medium"></button>
                    </template>
                </div>

                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    <template x-for="p in results" :key="p.id">
                        <button type="button" @click="add(p)"
                                class="min-w-0 overflow-hidden rounded-xl border border-stone-200 bg-white text-left shadow-sm transition hover:border-brand hover:shadow">
                            <div class="relative flex h-24 items-center justify-center bg-stone-50 sm:h-28">
                                <img x-show="p.image" :src="p.image" :alt="p.name" loading="lazy" x-on:error="p.image = null" class="h-full w-full object-contain p-2">
                                <span x-show="!p.image" class="text-4xl font-bold text-stone-300" x-text="p.name.charAt(0).toUpperCase()"></span>
                                <span x-show="p.by_weight" class="absolute left-2 top-2 rounded-full bg-ink px-2 py-0.5 text-[11px] font-semibold text-white">por kg</span>
                            </div>
                            <div class="p-3">
                                <div class="h-10 overflow-hidden text-sm font-medium leading-5" x-text="p.name"></div>
                                <div x-show="p.fits" class="truncate text-xs text-gray-500" x-text="p.fits" :title="p.fits"></div>
                                <div class="mt-1 flex flex-wrap items-center justify-between gap-x-2 text-sm">
                                    <span class="font-bold text-ink" x-text="'S/ ' + autoPrice(p.price, p.wholesale).toFixed(2) + (p.by_weight ? ' / kg' : '')"></span>
                                    <span class="text-xs" :class="p.track_stock && p.stock <= 0 ? 'font-semibold text-red-600' : 'text-gray-500'" x-text="p.track_stock ? 'Stock ' + p.stock + (p.by_weight ? ' kg' : '') : ''"></span>
                                </div>
                            </div>
                        </button>
                    </template>
                </div>
                <p x-show="!results.length" class="mt-6 text-center text-gray-500" x-text="q ? 'Sin resultados.' : 'No hay productos en esta categoría.'"></p>
            </section>

            {{-- Carrito y cobro: panel inferior en celular, columna fija en tablet y escritorio --}}
            <aside :class="cartOpen ? 'translate-y-0' : 'translate-y-full'"
                   class="fixed inset-x-0 bottom-0 z-[45] max-h-[88dvh] min-w-0 space-y-3 overflow-y-auto rounded-t-2xl border border-stone-200 bg-white p-4 pb-6 shadow-2xl transition-transform duration-200
                          md:sticky md:inset-x-auto md:bottom-auto md:top-4 md:z-auto md:max-h-[calc(100vh-2rem)] md:translate-y-0 md:rounded-xl md:pb-4 md:shadow-sm">
                <div class="flex items-center justify-between md:hidden">
                    <span class="text-base font-semibold text-ink">Carrito</span>
                    <button type="button" @click="cartOpen = false" class="rounded-lg px-3 py-1.5 text-sm font-medium text-gray-600 hover:bg-stone-100">Cerrar ✕</button>
                </div>

                {{-- Ventas simultáneas: cada pestaña es un carrito independiente (máx. 5) --}}
                <div class="flex items-stretch gap-1 overflow-x-auto pb-1" role="tablist" aria-label="Ventas en curso">
                    <template x-for="(t, i) in tabs" :key="t.no">
                        <div class="flex flex-none items-center rounded-lg border text-sm"
                             :class="i === active ? 'border-green-600 bg-green-50 text-green-900' : 'border-stone-200 bg-stone-50 text-gray-700'">
                            <button type="button" role="tab" :aria-selected="i === active" @click="switchTab(i)" class="px-2.5 py-1.5 text-left leading-tight">
                                <span class="block max-w-[7rem] truncate font-medium" x-text="tabLabel(i)"></span>
                                <span class="block text-xs" :class="i === active ? 'text-green-700' : 'text-gray-500'" x-text="tabInfo(i)"></span>
                            </button>
                            <button type="button" x-show="tabs.length > 1" @click="closeTab(i)" class="px-1.5 text-gray-400 hover:text-red-600" aria-label="Descartar esta venta">✕</button>
                        </div>
                    </template>
                    <button type="button" x-show="tabs.length < maxTabs" @click="newTab()" title="Atender a otro cliente sin perder esta venta"
                            class="flex-none rounded-lg border border-dashed border-stone-300 px-3 text-lg font-semibold text-gray-600 hover:bg-stone-100" aria-label="Nueva venta">+</button>
                </div>

                <div class="grid grid-cols-3 gap-1">
                    <template x-for="t in [['ticket','Ticket'],['boleta','Boleta'],['factura','Factura']]" :key="t[0]">
                        <button type="button" @click="docType = t[0]" x-text="t[1]"
                                :class="docType === t[0] ? 'bg-ink text-white' : 'bg-stone-100 text-gray-700 hover:bg-stone-200'" class="rounded-lg px-2 py-2 text-sm font-medium"></button>
                    </template>
                </div>

                <div>
                    <div x-show="customer" class="flex items-center justify-between rounded-lg bg-stone-50 px-2 py-1 text-sm">
                        <span class="min-w-0 truncate" x-text="customer ? (customer.doc_number || '') + ' · ' + customer.name : ''"></span>
                        <span x-show="customer && customer.is_wholesale" class="ml-2 flex-none rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-900">Mayorista</span>
                        <button type="button" class="flex-none px-1 text-red-600" @click="customer = null" aria-label="Quitar cliente">✕</button>
                    </div>
                    <div x-show="!customer" class="relative">
                        <input x-model="custQ" @input.debounce.300ms="searchCustomer()" x-bind:placeholder="docType === 'ticket' ? 'Cliente (opcional) · DNI/RUC o nombre' : 'Cliente (DNI/RUC o nombre)'" class="w-full rounded-lg border-stone-300 text-sm">
                        <ul x-show="custResults.length" class="absolute z-10 mt-1 w-full rounded-lg border bg-white shadow">
                            <template x-for="c in custResults" :key="c.id">
                                <li><button type="button" class="w-full px-2 py-2 text-left text-sm hover:bg-stone-100" @click="customer = c; custResults = []; custQ = ''" x-text="(c.doc_number || '') + ' · ' + c.name"></button></li>
                            </template>
                        </ul>
                    </div>
                    <p class="mt-1 text-xs text-gray-500" x-show="docType === 'factura' && !customer">La factura requiere un cliente con RUC.</p>
                    <a href="{{ route('customers.create') }}" target="_blank" class="text-xs font-medium text-indigo-600 hover:text-indigo-700">+ Nuevo cliente</a>
                </div>

                <ul class="max-h-56 divide-y divide-stone-100 overflow-y-auto">
                    <template x-for="(l, i) in cart" :key="l.product_id">
                        <li class="flex flex-wrap items-center gap-2 py-2 text-sm">
                            <div class="flex h-9 w-9 flex-none items-center justify-center overflow-hidden rounded bg-stone-100 text-sm font-semibold text-stone-400">
                                <img x-show="l.image" :src="l.image" alt="" x-on:error="l.image = null" class="h-full w-full object-contain">
                                <span x-show="!l.image" x-text="l.name.charAt(0).toUpperCase()"></span>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="truncate" x-text="l.name"></div>
                                <div class="text-xs text-gray-500" x-text="(l.by_weight ? (+l.qty || 0).toFixed(3) + ' kg × S/ ' + l.price.toFixed(2) : 'S/ ' + l.price.toFixed(2)) + priceNote(l)"></div>
                                <button type="button" x-show="canRegister" @click="openPrice(l)" class="text-xs font-medium text-indigo-600">Cambiar precio</button>
                            </div>
                            <input type="number" :step="l.by_weight ? 0.001 : 1" :min="l.by_weight ? 0.001 : 1" x-model.number="l.qty"
                                   @change="if (!l.by_weight) l.qty = Math.max(1, Math.round(l.qty || 1))"
                                   class="w-16 flex-none rounded-lg border-stone-300 px-1 py-1 text-right text-sm">
                            <span class="w-14 flex-none text-right font-medium" x-text="lineTotal(l).toFixed(2)"></span>
                            <button type="button" class="flex-none px-1 text-red-600" @click="cart.splice(i, 1)" aria-label="Quitar">✕</button>
                            <div x-show="priceEdit.id === l.product_id" class="flex w-full flex-wrap items-center gap-2 rounded-lg bg-stone-50 p-2">
                                <span class="text-xs text-gray-600">Precio S/</span>
                                <input type="text" inputmode="decimal" x-model="priceEdit.value" :id="'price-' + l.product_id" @keydown.enter.prevent="applyPrice(l)"
                                       @input="priceEdit.value = String(priceEdit.value).replace(',', '.').replace(/[^\d.]/g, '')"
                                       class="w-24 rounded-lg border-stone-300 px-2 py-1.5 text-right text-base">
                                <button type="button" @click="applyPrice(l)" class="rounded-lg bg-indigo-600 px-3 py-2 text-xs font-semibold text-white">Aplicar</button>
                                <button type="button" x-show="l.special" @click="clearPrice(l)" class="rounded-lg border border-stone-300 bg-white px-3 py-2 text-xs">Quitar precio especial</button>
                                <button type="button" @click="priceEdit.id = null" class="px-2 py-2 text-xs text-gray-600">Cancelar</button>
                            </div>
                        </li>
                    </template>
                </ul>
                <p x-show="!cart.length" class="py-6 text-center text-gray-400">Carrito vacío</p>

                {{-- Descuento de la venta --}}
                <div x-show="cart.length" class="space-y-2 border-t pt-2">
                    <div x-show="discount && !disc.open" x-cloak class="flex items-center justify-between rounded-lg bg-amber-50 px-3 py-2 text-sm">
                        <span class="text-amber-900">
                            Descuento <span x-text="discount && discount.type === 'percent' ? '(' + discount.value + '%)' : ''"></span>
                            <button type="button" class="ml-1 text-xs underline" @click="openDiscount()">cambiar</button>
                        </span>
                        <span class="flex items-center gap-2">
                            <b class="text-amber-900">- S/ <span x-text="discountAmount.toFixed(2)"></span></b>
                            <button type="button" class="text-red-600" @click="removeDiscount()" aria-label="Quitar descuento">✕</button>
                        </span>
                    </div>
                    <p x-show="discountInvalid" x-cloak class="text-xs text-red-600">El descuento debe ser menor al total. Cámbialo o quítalo.</p>

                    <button type="button" x-show="!discount && !disc.open" @click="openDiscount()"
                            class="text-sm font-medium text-indigo-600 hover:text-indigo-700">+ Aplicar descuento</button>

                    <div x-show="disc.open" x-cloak class="space-y-2 rounded-lg border border-stone-200 bg-stone-50 p-3">
                        <div class="flex gap-2">
                            <div class="flex overflow-hidden rounded-lg border border-stone-300 text-sm">
                                <button type="button" @click="disc.type = 'amount'" :class="disc.type === 'amount' ? 'bg-brand text-white' : 'bg-white'" class="px-3 py-1.5">S/</button>
                                <button type="button" @click="disc.type = 'percent'" :class="disc.type === 'percent' ? 'bg-brand text-white' : 'bg-white'" class="px-3 py-1.5">%</button>
                            </div>
                            <input type="text" inputmode="decimal" x-model="disc.value" x-ref="discValue" placeholder="Descuento"
                                   @input="disc.value = String(disc.value).replace(/[^\d.]/g, '')" @keydown.enter.prevent="applyDiscount()"
                                   class="w-full min-w-0 rounded-lg border-stone-300 text-right text-base font-semibold">
                        </div>
                        <input type="text" x-model="disc.reason" maxlength="200" placeholder="Motivo (opcional)" @keydown.enter.prevent="applyDiscount()"
                               class="w-full rounded-lg border-stone-300 text-sm">
                        <p x-show="disc.error" x-cloak class="text-xs text-red-600" x-text="disc.error"></p>
                        <div class="flex gap-2">
                            <button type="button" @click="applyDiscount()" class="flex-1 rounded-lg bg-brand py-2 text-sm font-semibold text-white">Aplicar</button>
                            <button type="button" @click="disc.open = false" class="flex-1 rounded-lg border border-stone-300 bg-white py-2 text-sm">Cancelar</button>
                        </div>
                    </div>
                </div>

                <div x-show="discountAmount > 0 && !discountInvalid" x-cloak class="flex items-baseline justify-between text-sm text-gray-500">
                    <span>Subtotal</span><span>S/ <span x-text="subtotal.toFixed(2)"></span></span>
                </div>
                <div class="flex items-baseline justify-between border-t pt-2">
                    <span class="text-sm text-gray-500">Total</span>
                    <span class="text-3xl font-bold text-ink">S/ <span x-text="total.toFixed(2)"></span></span>
                </div>

                {{-- Cobro --}}
                <div class="space-y-2">
                    <template x-for="(p, i) in payments" :key="i">
                        <div class="flex items-center gap-2">
                            <select x-model="p.method" class="flex-none rounded-lg border-stone-300 text-sm">
                                <option value="cash">Efectivo</option><option value="card">Tarjeta</option>
                                <option value="yape">Yape</option><option value="plin">Plin</option><option value="transfer">Transf.</option>
                            </select>
                            <input type="text" x-model="p.amount" placeholder="Recibido"
                                   :inputmode="showKeypad ? 'none' : 'decimal'"
                                   @focus="payField = i; payFresh = true"
                                   @input="p.amount = String(p.amount).replace(/[^\d.]/g, '')"
                                   :class="payField === i ? 'border-2 border-indigo-500' : 'border-stone-300'"
                                   class="w-full min-w-0 rounded-lg text-right text-lg font-semibold">
                            <button type="button" class="flex-none px-1 text-red-600" x-show="payments.length > 1" @click="payments.splice(i, 1); payField = 0" aria-label="Quitar pago">✕</button>
                        </div>
                    </template>
                    <div class="flex justify-between text-sm">
                        <button type="button" class="font-medium text-indigo-600 hover:text-indigo-700" @click="payments.push({ method: 'card', amount: '' }); payField = payments.length - 1; payFresh = true">+ Pago mixto</button>
                        <button type="button" class="font-medium text-indigo-600 hover:text-indigo-700" @click="exact()">Monto exacto</button>
                    </div>
                    <div class="flex justify-between text-sm" :class="change < 0 ? 'text-red-600' : 'text-gray-700'">
                        <span x-text="change < 0 ? 'Falta' : 'Vuelto'"></span><b class="text-lg" x-text="'S/ ' + Math.abs(change).toFixed(2)"></b>
                    </div>

                    {{-- Teclado numérico para el monto recibido (se puede ocultar) --}}
                    <div x-show="showKeypad" class="grid grid-cols-4 gap-2">
                        <div class="col-span-3 grid grid-cols-3 gap-2">
                            <template x-for="k in ['7','8','9','4','5','6','1','2','3','0','.','00']" :key="k">
                                <button type="button" @click="pressPay(k)" x-text="k"
                                        class="h-12 rounded-lg border border-stone-200 bg-stone-50 text-xl font-semibold active:bg-stone-200 md:h-11"></button>
                            </template>
                        </div>
                        <div class="flex flex-col gap-2">
                            <button type="button" @click="backPay()" class="flex-1 rounded-lg border border-stone-200 bg-white text-sm" aria-label="Borrar un dígito">Borrar</button>
                            <button type="button" @click="clearPay()" class="flex-1 rounded-lg border border-stone-200 bg-white text-sm">Limpiar</button>
                            <button type="button" @click="exact()" class="flex-1 rounded-lg border border-brand bg-white text-sm font-medium">Exacto</button>
                            <button type="button" @click="toggleKeypad()" class="flex-1 rounded-lg border border-stone-200 bg-white text-xs">Ocultar</button>
                        </div>
                    </div>
                    <button type="button" x-show="!showKeypad" @click="toggleKeypad()" class="text-sm font-medium text-indigo-600 hover:text-indigo-700">Mostrar teclado en pantalla</button>
                </div>

                <button type="button" @click="submit()" :disabled="busy || !cart.length || discountInvalid"
                        class="w-full rounded-xl bg-green-600 py-3.5 text-lg font-semibold text-white hover:bg-green-700 disabled:opacity-50" x-text="busy ? 'Procesando…' : 'Cobrar'"></button>
            </aside>
        </div>

        {{-- Celular: fondo oscuro detrás del carrito y barra inferior para abrirlo --}}
        <div x-show="cartOpen" x-cloak @click="cartOpen = false" class="fixed inset-0 z-[44] bg-black/40 md:hidden"></div>

        <div x-show="!cartOpen" class="fixed inset-x-0 bottom-0 z-40 border-t border-stone-200 bg-white p-3 shadow-[0_-4px_12px_rgba(0,0,0,0.08)] md:hidden">
            <button type="button" @click="cartOpen = true"
                    class="flex w-full items-center justify-between rounded-xl bg-green-600 px-4 py-3 text-white active:bg-green-700">
                <span class="flex items-center gap-2 font-semibold">
                    <span class="rounded-full bg-white/25 px-2.5 py-0.5 text-sm" x-text="cartCount"></span>
                    <span x-text="cartCount ? 'Ver carrito' : 'Carrito vacío'"></span>
                    <span x-show="tabs.length > 1" class="rounded bg-white/25 px-1.5 text-xs" x-text="'Venta ' + (active + 1) + '/' + tabs.length"></span>
                </span>
                <span class="text-lg font-bold">S/ <span x-text="total.toFixed(2)"></span></span>
            </button>
        </div>

        {{-- Peso o monto de un producto por kilo --}}
        <div x-show="wp.open" x-cloak @keydown.window="onKey($event)"
             class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4">
            <div class="max-h-[95dvh] w-full max-w-md overflow-y-auto rounded-xl bg-white p-5 shadow-xl">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="truncate text-lg font-semibold" x-text="wp.product ? wp.product.name : ''"></h2>
                        <p class="text-sm text-gray-500" x-text="wp.product ? 'S/ ' + wp.product.price.toFixed(2) + ' por kg' : ''"></p>
                    </div>
                    <button type="button" @click="closeWeight()" class="px-2 text-gray-500" aria-label="Cerrar">✕</button>
                </div>

                <div class="mt-4 grid grid-cols-2 gap-3">
                    <button type="button" @click="setField('weight')"
                            :class="wp.field === 'weight' ? 'border-2 border-indigo-500' : 'border border-gray-300'" class="rounded-lg p-3 text-left">
                        <span class="block text-xs text-gray-500">Peso (kg)</span>
                        <span class="text-2xl font-bold" x-text="wp.weight || '0'"></span>
                    </button>
                    <button type="button" @click="setField('amount')"
                            :class="wp.field === 'amount' ? 'border-2 border-indigo-500' : 'border border-gray-300'" class="rounded-lg p-3 text-left">
                        <span class="block text-xs text-gray-500">Monto (S/)</span>
                        <span class="text-2xl font-bold" x-text="wp.amount || '0.00'"></span>
                    </button>
                </div>
                <p class="mt-2 text-xs text-gray-500">Escribe el peso o el monto: el otro se calcula solo. El total a cobrar sale del peso redondeado a gramos.</p>

                <div x-show="showKeypad" class="mt-4 grid grid-cols-3 gap-2">
                    <template x-for="k in ['7','8','9','4','5','6','1','2','3','0','.','00']" :key="k">
                        <button type="button" @click="press(k)" x-text="k"
                                class="h-14 rounded-lg border bg-gray-50 text-2xl font-semibold active:bg-gray-200"></button>
                    </template>
                    <button type="button" @click="back()" class="h-14 rounded-lg border bg-white text-sm" aria-label="Borrar un dígito">Borrar</button>
                    <button type="button" @click="clearW()" class="h-14 rounded-lg border bg-white text-sm">Limpiar</button>
                    <button type="button" @click="toggleKeypad()" class="h-14 rounded-lg border bg-white text-sm">Ocultar teclado</button>
                </div>
                <button type="button" x-show="!showKeypad" @click="toggleKeypad()" class="mt-3 text-sm text-indigo-600">Mostrar teclado en pantalla</button>

                <div class="mt-4 flex flex-wrap items-center justify-between gap-2">
                    <div class="text-lg font-bold">Total S/ <span x-text="wpTotal.toFixed(2)"></span></div>
                    <div class="flex gap-2">
                        <button type="button" @click="closeWeight()" class="rounded px-4 py-3 text-gray-600">Cancelar</button>
                        <button type="button" @click="confirmWeight()" :disabled="wpWeight <= 0"
                                class="rounded-lg bg-indigo-600 px-6 py-3 font-semibold text-white disabled:opacity-50">Agregar</button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Registro rápido de un producto sin precio o no registrado (solo admin y encargado) --}}
        <div x-show="qp.open" x-cloak @keydown.escape.window="qp.open && closeQuick()"
             class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4">
            <div class="max-h-[95dvh] w-full max-w-md overflow-y-auto rounded-xl bg-white p-5 shadow-xl">
                <h2 class="text-lg font-semibold" x-text="qp.id ? 'Producto sin precio' : 'Producto nuevo'"></h2>
                <p class="mb-4 text-sm text-gray-500">Código: <span x-text="qp.barcode"></span></p>

                <label class="block text-sm font-medium">Nombre</label>
                <input x-ref="qpName" x-model="qp.name" type="text" class="mb-3 w-full rounded-lg border-gray-300">

                <span class="block text-sm font-medium">Se vende por</span>
                <div class="mb-3 mt-1 grid grid-cols-2 gap-2">
                    <button type="button" @click="qp.unit = 'NIU'"
                            :class="qp.unit === 'NIU' ? 'border-2 border-indigo-500 bg-indigo-50' : 'border border-gray-300'" class="rounded-lg py-2 text-sm font-medium">Unidad</button>
                    <button type="button" @click="qp.unit = 'KGM'"
                            :class="qp.unit === 'KGM' ? 'border-2 border-indigo-500 bg-indigo-50' : 'border border-gray-300'" class="rounded-lg py-2 text-sm font-medium">Kilogramo</button>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium" x-text="qp.unit === 'KGM' ? 'Precio por kg (S/)' : 'Precio de venta (S/)'"></label>
                        <input x-ref="qpPrice" x-model="qp.price" type="number" step="0.01" min="0" inputmode="decimal"
                               @keydown.enter.prevent="saveQuick()" class="w-full rounded-lg border-gray-300">
                    </div>
                    <div>
                        <label class="block text-sm font-medium">Costo (opcional)</label>
                        <input x-model="qp.cost" type="number" step="0.01" min="0" inputmode="decimal"
                               @keydown.enter.prevent="saveQuick()" class="w-full rounded-lg border-gray-300">
                    </div>
                </div>

                <label class="mt-3 block text-sm font-medium">Afectación IGV</label>
                <select x-model="qp.igv" class="w-full rounded-lg border-gray-300 text-sm">
                    <option value="10">Gravado</option>
                    <option value="20">Exonerado</option>
                    <option value="30">Inafecto</option>
                </select>
                <p class="mt-2 text-xs text-gray-500">Se registra sin control de stock; el inventario se carga después desde Inventario.</p>

                <p x-show="qp.error" x-text="qp.error" class="mt-3 text-sm text-red-600"></p>

                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="closeQuick()" class="rounded px-4 py-3 text-gray-600">Cancelar</button>
                    <button type="button" @click="saveQuick()" :disabled="qp.saving"
                            class="rounded-lg bg-indigo-600 px-6 py-3 font-semibold text-white disabled:opacity-50">Guardar y agregar</button>
                </div>
            </div>
        </div>
    </div>

    @include('partials.camera-scanner')
    <script>
        function pos() {
            return {
                q: '', results: [], cart: [], docType: 'ticket',
                cat: '', categories: @json($categories),
                customer: null, custQ: '', custResults: [],
                payments: [{ method: 'cash', amount: '' }], payField: 0, payFresh: true,
                discount: null, disc: { open: false, type: 'amount', value: '', reason: '', error: '' },
                error: '', ok: '', busy: false,
                cartOpen: false, // panel del carrito en celular
                priceEdit: { id: null, value: '' }, // precio especial de una línea (solo admin y encargado)
                wp: { open: false, product: null, field: 'weight', weight: '', amount: '', fresh: true },
                showKeypad: true,
                canRegister: @json($canRegister),
                qp: { open: false, saving: false, error: '', id: null, barcode: '', name: '', unit: 'NIU', igv: '10', price: '', cost: '' },

                tabs: [{ no: 1, snap: null }], active: 0, nextNo: 2, maxTabs: 5,

                init() {
                    try { this.showKeypad = localStorage.getItem('pos_keypad') !== '0'; } catch (e) {}
                    this.restoreTabs();
                    ['cart', 'docType', 'customer', 'payments', 'discount', 'active'].forEach(k => this.$watch(k, () => this.persistTabs()));
                    this.$watch('customer', () => this.repriceCart()); // mayorista o no: cambia el precio de las líneas
                    this.repriceCart();
                    this.search();
                },

                // ---- Precios: normal, por mayor (según el cliente) y especial (el servidor los vuelve a validar) ----
                autoPrice(normal, wholesale) { return this.customer && this.customer.is_wholesale && wholesale ? wholesale : normal; },
                repriceCart() {
                    this.cart.forEach(l => {
                        if (l.normal === undefined) l.normal = l.price; // carrito guardado antes de existir el precio por mayor
                        l.price = l.special || this.autoPrice(l.normal, l.wholesale);
                    });
                },
                priceNote(l) {
                    if (l.special) return ' · especial';
                    return this.customer && this.customer.is_wholesale && l.wholesale ? ' · por mayor' : '';
                },
                openPrice(l) {
                    this.priceEdit = { id: l.product_id, value: String(l.price) };
                    this.$nextTick(() => { const el = document.getElementById('price-' + l.product_id); if (el) { el.focus(); el.select(); } });
                },
                applyPrice(l) {
                    const v = this.money(parseFloat(this.priceEdit.value) || 0);
                    if (v <= 0) return;
                    l.special = v === this.autoPrice(l.normal, l.wholesale) ? null : v;
                    this.priceEdit.id = null;
                    this.repriceCart();
                },
                clearPrice(l) { l.special = null; this.priceEdit.id = null; this.repriceCart(); },

                // ---- Ventas simultáneas ----
                blankState() {
                    return { cart: [], docType: 'ticket', customer: null, payments: [{ method: 'cash', amount: '' }], payField: 0, payFresh: true, discount: null };
                },
                snapshot() {
                    return JSON.parse(JSON.stringify({ cart: this.cart, docType: this.docType, customer: this.customer, payments: this.payments, payField: this.payField, payFresh: this.payFresh, discount: this.discount }));
                },
                loadState(s) {
                    s = s || this.blankState();
                    this.cart = s.cart; this.docType = s.docType; this.customer = s.customer; this.payments = s.payments;
                    this.payField = s.payField; this.payFresh = s.payFresh; this.discount = s.discount;
                    this.disc = { open: false, type: 'amount', value: '', reason: '', error: '' };
                    this.error = ''; this.ok = ''; this.priceEdit = { id: null, value: '' };
                },
                snapTotal(s) {
                    const sub = this.money(s.cart.reduce((a, l) => a + this.lineTotal(l), 0));
                    if (!s.discount) return sub;
                    const v = parseFloat(s.discount.value) || 0;
                    const d = s.discount.type === 'percent' ? this.money(sub * v / 100) : this.money(v);
                    return d >= sub ? sub : this.money(sub - d);
                },
                tabLabel(i) {
                    const c = i === this.active ? this.customer : (this.tabs[i].snap && this.tabs[i].snap.customer);
                    // El número es la posición actual (1, 2, 3…), no un contador que sigue subiendo
                    return c ? c.name : 'Venta ' + (i + 1);
                },
                tabInfo(i) {
                    if (i === this.active) return this.cart.length ? this.cart.length + ' prod · S/ ' + this.total.toFixed(2) : 'vacía';
                    const s = this.tabs[i].snap;
                    return s && s.cart.length ? s.cart.length + ' prod · S/ ' + this.snapTotal(s).toFixed(2) : 'vacía';
                },
                saveCurrent() { this.tabs[this.active].snap = this.snapshot(); },
                switchTab(i) {
                    if (i === this.active) return;
                    this.saveCurrent(); this.active = i; this.loadState(this.tabs[i].snap);
                    this.$nextTick(() => this.$refs.search && this.$refs.search.focus());
                },
                newTab() {
                    if (this.tabs.length >= this.maxTabs) return;
                    this.saveCurrent();
                    this.tabs.push({ no: this.nextNo++, snap: null });
                    this.active = this.tabs.length - 1; this.loadState(null);
                    this.cartOpen = false;
                    this.$nextTick(() => this.$refs.search && this.$refs.search.focus());
                },
                hasItems(i) {
                    return i === this.active ? this.cart.length > 0 : !!(this.tabs[i].snap && this.tabs[i].snap.cart.length);
                },
                closeTab(i) {
                    if (this.hasItems(i) && !confirm('Esta venta tiene productos. ¿Descartarla?')) return;
                    this.removeTab(i);
                },
                removeTab(i) {
                    if (this.tabs.length === 1) { this.tabs[0].snap = null; this.loadState(null); return; }
                    this.tabs.splice(i, 1);
                    if (i === this.active) {
                        this.active = Math.min(i, this.tabs.length - 1);
                        this.loadState(this.tabs[this.active].snap);
                    } else if (i < this.active) {
                        this.active--;
                    }
                },
                persistTabs() {
                    try {
                        const tabs = this.tabs.map((t, i) => ({ no: t.no, snap: i === this.active ? this.snapshot() : t.snap }));
                        localStorage.setItem('pos_tabs', JSON.stringify({ session: {{ (int) $session->id }}, user: {{ (int) auth()->id() }}, saved: Date.now(), active: this.active, nextNo: this.nextNo, tabs }));
                    } catch (e) {}
                },
                restoreTabs() {
                    try {
                        const d = JSON.parse(localStorage.getItem('pos_tabs') || 'null');
                        // Solo se recupera si es la misma caja y usuario, y tiene menos de 12 horas
                        if (!d || d.session !== {{ (int) $session->id }} || d.user !== {{ (int) auth()->id() }} || Date.now() - d.saved > 12 * 3600 * 1000) return;
                        if (!Array.isArray(d.tabs) || !d.tabs.length || d.tabs.length > this.maxTabs) return;
                        this.tabs = d.tabs; this.nextNo = d.nextNo || (d.tabs.length + 1);
                        this.active = Math.min(d.active || 0, d.tabs.length - 1);
                        this.loadState(this.tabs[this.active].snap);
                    } catch (e) { this.tabs = [{ no: 1, snap: null }]; this.active = 0; }
                },
                money(n) { return Math.round((n + Number.EPSILON) * 100) / 100; },
                lineTotal(l) { return this.money((+l.qty || 0) * l.price); },
                get cartCount() { return this.cart.length; },
                get subtotal() { return this.money(this.cart.reduce((s, l) => s + this.lineTotal(l), 0)); },
                // Descuento en soles (el servidor lo vuelve a calcular y valida)
                get discountAmount() {
                    if (!this.discount) return 0;
                    const v = parseFloat(this.discount.value) || 0;
                    return this.discount.type === 'percent' ? this.money(this.subtotal * v / 100) : this.money(v);
                },
                get discountInvalid() { return !!this.discount && this.cart.length > 0 && this.discountAmount >= this.subtotal; },
                get total() { return this.discountInvalid ? this.subtotal : this.money(this.subtotal - this.discountAmount); },
                get paid() { return this.payments.reduce((s, p) => s + (parseFloat(p.amount) || 0), 0); },
                get change() { return Math.round((this.paid - this.total) * 100) / 100; },
                get wpWeight() { return Math.round((parseFloat(this.wp.weight) || 0) * 1000) / 1000; },
                get wpTotal() { return this.wp.product ? this.money(this.wpWeight * this.wp.product.price) : 0; },

                // Devuelve true solo si los resultados corresponden a lo que está escrito ahora
                searchSeq: 0, searchKey: null, searchJob: null,
                search() {
                    const key = `${this.cat}|${this.q.trim()}`;
                    if (this.searchJob && this.searchKey === key) return this.searchJob; // ya se está buscando lo mismo
                    const id = ++this.searchSeq;
                    this.searchKey = key;
                    this.searchJob = this.runSearch(id).finally(() => { if (id === this.searchSeq) this.searchJob = null; });
                    return this.searchJob;
                },
                async runSearch(id) {
                    const params = new URLSearchParams({ q: this.q.trim() });
                    if (this.cat !== '') params.set('category', this.cat);
                    try {
                        const r = await fetch(`{{ route('pos.products') }}?${params}`, { headers: { Accept: 'application/json' } });
                        if (!r.ok) throw new Error();
                        const data = await r.json();
                        if (id !== this.searchSeq) return false; // llegó tarde: hay una búsqueda más nueva
                        this.results = data;
                        return true;
                    } catch (e) {
                        if (id === this.searchSeq) this.error = 'No se pudo buscar. Intenta de nuevo.';
                        return false;
                    }
                },
                setCat(id) { this.cat = id; this.search(); this.$refs.search.focus(); },
                async enter() {
                    const code = this.q.trim();
                    if (!code) return;
                    // Parece un código de barras: se consulta al servidor (el lector escribe más rápido que la búsqueda)
                    if (/^\d{8,14}$/.test(code)) { this.scan(code); return; }

                    // Espera la respuesta de lo que está escrito: así nunca agrega un producto de la búsqueda anterior
                    if (!await this.search() || this.q.trim() !== code) return;
                    const low = code.toLowerCase();
                    const hit = this.results.find(p => p.barcode === code || p.code.toLowerCase() === low) || (this.results.length === 1 ? this.results[0] : null);
                    if (hit) { this.add(hit); this.q = ''; this.search(); }
                },
                scanWithCamera() {
                    CameraScanner.open(async code => {
                        const units = () => this.cart.reduce((s, l) => s + (+l.qty || 0), 0);
                        const before = units();
                        this.error = '';
                        if (/^\d{8,14}$/.test(code)) await this.scan(code);
                        else { this.q = code; await this.enter(); if (this.q === code) { this.q = ''; this.search(); } }
                        if (this.qp.open || this.wp.open) return false; // hay que completar datos: se cierra la cámara
                        if (units() > before) return `Agregado · ${Math.round(units() * 1000) / 1000} en el carrito · S/ ${this.total.toFixed(2)}`;
                        return this.error || `No se encontró ${code}`;
                    });
                },
                async scan(code) {
                    this.error = ''; this.ok = '';
                    try {
                        const r = await fetch(`{{ route('pos.products.lookup') }}?barcode=${encodeURIComponent(code)}`, { headers: { Accept: 'application/json' } });
                        if (!r.ok) { this.error = 'No se pudo leer el código.'; return; }
                        const d = await r.json();

                        this.q = '';
                        this.search();

                        if (d.status === 'found') { this.add(d.product); return; }

                        if (!this.canRegister) {
                            this.error = d.status === 'inactive'
                                ? `"${d.product.name}" aún no tiene precio. Pide al encargado que lo registre.`
                                : `El código ${d.barcode} no está registrado. Pide al encargado que lo registre.`;
                            this.$refs.search.focus();
                            return;
                        }
                        this.openQuick(d); // 'inactive' (importado sin precio) o 'not_found'
                    } catch (e) {
                        this.error = 'Error de conexión. Intenta nuevamente.';
                    }
                },
                add(p) {
                    if (p.by_weight) { this.openWeight(p); return; } // producto por kilo: pide el peso
                    const line = this.cart.find(l => l.product_id === p.id);
                    line ? line.qty++ : this.cart.push({ product_id: p.id, name: p.name, price: this.autoPrice(p.price, p.wholesale), normal: p.price, wholesale: p.wholesale || null, special: null, qty: 1, by_weight: false, image: p.image || null });
                    this.$refs.search.focus();
                },

                // ---- Teclado numérico del cobro ----
                pressPay(k) {
                    const line = this.payments[this.payField];
                    if (!line) return;
                    let v = this.payFresh ? '' : String(line.amount ?? '');
                    this.payFresh = false;
                    if (k === '.') {
                        if (v.includes('.')) return;
                        v = v === '' ? '0.' : v + '.';
                    } else {
                        if (v === '' && k === '00') v = '0';
                        else if (v === '0') v = k === '00' ? '0' : k;
                        else v += k;
                        if (v.includes('.') && v.split('.')[1].length > 2) return;
                        if (parseFloat(v) > 99999) return;
                    }
                    line.amount = v;
                },
                backPay() {
                    const line = this.payments[this.payField];
                    if (!line) return;
                    line.amount = this.payFresh ? '' : String(line.amount ?? '').slice(0, -1);
                    this.payFresh = false;
                },
                clearPay() {
                    const line = this.payments[this.payField];
                    if (line) line.amount = '';
                    this.payFresh = true;
                },

                // ---- Registro rápido de productos ----
                openQuick(d) {
                    if (document.activeElement) document.activeElement.blur();
                    const p = d.product || {};
                    this.qp = {
                        open: true, saving: false, error: '',
                        id: p.id || null, barcode: d.barcode, name: p.name || '',
                        unit: p.unit_code === 'KGM' ? 'KGM' : 'NIU',
                        igv: p.igv_affectation || '10',
                        price: '', cost: '',
                    };
                    // Si ya trae nombre (importado) el cursor va al precio; si no, al nombre
                    this.$nextTick(() => (this.qp.name ? this.$refs.qpPrice : this.$refs.qpName).focus());
                },
                closeQuick() {
                    this.qp.open = false;
                    this.$nextTick(() => this.$refs.search.focus());
                },
                async saveQuick() {
                    if (this.qp.saving) return;
                    this.qp.saving = true; this.qp.error = '';
                    try {
                        const r = await fetch(`{{ route('pos.products.quick-save') }}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                            body: JSON.stringify({
                                id: this.qp.id,
                                barcode: this.qp.barcode,
                                name: this.qp.name,
                                unit_code: this.qp.unit,
                                igv_affectation: this.qp.igv,
                                sale_price: this.qp.price,
                                cost_price: this.qp.cost === '' ? null : this.qp.cost,
                            }),
                        });
                        const d = await r.json();

                        if (!r.ok) {
                            this.qp.error = r.status === 403
                                ? 'No tienes permiso para registrar productos. Llama al encargado.'
                                : (d.errors ? Object.values(d.errors).flat()[0] : (d.message || 'No se pudo guardar.'));
                            return;
                        }

                        this.qp.open = false;
                        this.ok = `Producto registrado: ${d.product.name}`;
                        this.add(d.product); // entra al carrito (si es por kilo, abre el panel de peso)
                    } catch (e) {
                        this.qp.error = 'Error de conexión. Intenta nuevamente.';
                    } finally {
                        this.qp.saving = false;
                    }
                },

                // ---- Peso / monto de productos por kilo ----
                openWeight(p) {
                    if (document.activeElement) document.activeElement.blur();
                    const own = this.cart.find(l => l.product_id === p.id);
                    const price = (own && own.special) || this.autoPrice(p.price, p.wholesale);
                    this.wp = { open: true, product: { ...p, normal: p.price, price }, field: 'weight', weight: '', amount: '', fresh: true };
                },
                closeWeight() {
                    this.wp.open = false;
                    this.$nextTick(() => this.$refs.search.focus());
                },
                setField(f) { this.wp.field = f; this.wp.fresh = true; },
                press(k) {
                    const f = this.wp.field, maxDec = f === 'weight' ? 3 : 2;
                    let v = this.wp.fresh ? '' : this.wp[f];
                    this.wp.fresh = false;
                    if (k === '.') {
                        if (v.includes('.')) return;
                        v = v === '' ? '0.' : v + '.';
                    } else {
                        if (v === '' && k === '00') v = '0';
                        else if (v === '0') v = k === '00' ? '0' : k;
                        else v += k;
                        if (v.includes('.') && v.split('.')[1].length > maxDec) return;
                        if (parseFloat(v) > 9999) return;
                    }
                    this.wp[f] = v;
                    this.sync(f);
                },
                back() {
                    const f = this.wp.field;
                    this.wp[f] = this.wp.fresh ? '' : this.wp[f].slice(0, -1);
                    this.wp.fresh = false;
                    this.sync(f);
                },
                clearW() { this.wp.weight = ''; this.wp.amount = ''; this.wp.fresh = true; },
                sync(from) {
                    const price = this.wp.product.price;
                    if (from === 'weight') {
                        const w = parseFloat(this.wp.weight) || 0;
                        this.wp.amount = w > 0 ? this.money(w * price).toFixed(2) : '';
                    } else {
                        const a = parseFloat(this.wp.amount) || 0;
                        this.wp.weight = a > 0 ? (Math.round(a / price * 1000) / 1000).toFixed(3) : '';
                    }
                },
                onKey(e) {
                    if (!this.wp.open) return;
                    const k = e.key;
                    if (/^\d$/.test(k)) this.press(k);
                    else if (k === '.' || k === ',') this.press('.');
                    else if (k === 'Backspace') this.back();
                    else if (k === 'Enter') this.confirmWeight();
                    else if (k === 'Escape') this.closeWeight();
                    else if (k === 'Tab') this.setField(this.wp.field === 'weight' ? 'amount' : 'weight');
                    else return;
                    e.preventDefault();
                },
                confirmWeight() {
                    const w = this.wpWeight;
                    if (w <= 0) return;
                    const p = this.wp.product;
                    const line = this.cart.find(l => l.product_id === p.id);
                    if (line) {
                        line.qty = Math.round(((+line.qty || 0) + w) * 1000) / 1000; // otra pesada del mismo producto
                    } else {
                        this.cart.push({ product_id: p.id, name: p.name, price: p.price, normal: p.normal, wholesale: p.wholesale || null, special: null, qty: w, by_weight: true, image: p.image || null });
                    }
                    this.closeWeight();
                },
                toggleKeypad() {
                    this.showKeypad = !this.showKeypad;
                    try { localStorage.setItem('pos_keypad', this.showKeypad ? '1' : '0'); } catch (e) {}
                },

                async searchCustomer() {
                    if (this.custQ.length < 2) { this.custResults = []; return; }
                    const r = await fetch(`{{ route('pos.customers') }}?q=${encodeURIComponent(this.custQ)}`, { headers: { Accept: 'application/json' } });
                    this.custResults = await r.json();
                },
                openDiscount() {
                    const d = this.discount;
                    this.disc = { open: true, type: d ? d.type : 'amount', value: d ? String(d.value) : '', reason: d ? d.reason : '', error: '' };
                    this.$nextTick(() => this.$refs.discValue && this.$refs.discValue.focus());
                },
                applyDiscount() {
                    const v = parseFloat(this.disc.value) || 0;
                    if (v <= 0) { this.disc.error = 'Escribe un descuento mayor que cero.'; return; }
                    if (this.disc.type === 'percent' && v >= 100) { this.disc.error = 'El porcentaje debe ser menor a 100.'; return; }
                    const amount = this.disc.type === 'percent' ? this.money(this.subtotal * v / 100) : this.money(v);
                    if (amount >= this.subtotal) { this.disc.error = 'El descuento debe ser menor al total (S/ ' + this.subtotal.toFixed(2) + ').'; return; }
                    this.discount = { type: this.disc.type, value: v, reason: (this.disc.reason || '').trim() };
                    this.disc.open = false; this.disc.error = '';
                    this.payments = [{ method: this.payments[0].method, amount: '' }]; this.payField = 0; this.payFresh = true; // el total cambió
                },
                removeDiscount() { this.discount = null; this.disc.open = false; },
                exact() {
                    this.payments = [{ method: this.payments[0].method, amount: this.total }];
                    this.payField = 0; this.payFresh = true;
                },

                async printReceipt(data) {
                    const retry = ' La venta quedó registrada: puedes reimprimirla desde el historial de ventas.';
                    try {
                        const r = await fetch(data.print_url, {
                            method: 'POST',
                            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                        });
                        const d = await r.json().catch(() => ({}));
                        if (!r.ok) this.error = (d.message || 'No se pudo imprimir el comprobante.') + retry;
                        else if (d.rawbt) window.rawbt(d.rawbt);
                    } catch (e) {
                        this.error = 'No se pudo comunicar con la impresora.' + retry;
                    }
                },

                async submit() {
                    this.error = ''; this.ok = ''; this.busy = true;
                    try {
                        const r = await fetch(`{{ route('sales.store') }}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                            body: JSON.stringify({
                                document_type: this.docType,
                                customer_id: this.customer ? this.customer.id : null, // en ticket es opcional; en boleta y factura lo exige el servidor según el caso
                                items: this.cart.map(l => ({ product_id: l.product_id, quantity: Math.round((+l.qty || 0) * 1000) / 1000, ...(l.special ? { unit_price: l.special } : {}) })),
                                payments: this.payments.filter(p => parseFloat(p.amount) > 0).map(p => ({ method: p.method, amount: parseFloat(p.amount) })),
                                ...(this.discount ? { discount_type: this.discount.type, discount_value: this.discount.value, discount_reason: this.discount.reason || null } : {}),
                            }),
                        });
                        const data = await r.json();
                        if (!r.ok) {
                            this.error = data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'No se pudo registrar la venta.');
                            this.cartOpen = false; // en celular, el mensaje de error está arriba: se cierra el panel para verlo
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                            return;
                        }
                        this.ok = `Venta ${data.number} registrada por S/ ${parseFloat(data.total).toFixed(2)}` + (data.sunat_status === 'pending' ? ' · enviando a SUNAT…' : '');
                        // Con impresión automática activada el ticket sale directo; si no, se abre el PDF
                        if (!data.auto_print) window.open(data.pdf_url, '_blank');
                        // Cierra solo esta venta; las demás pestañas quedan intactas
                        this.removeTab(this.active);
                        this.ok = `Venta ${data.number} registrada por S/ ${parseFloat(data.total).toFixed(2)}` + (data.sunat_status === 'pending' ? ' · enviando a SUNAT…' : '');
                        this.cartOpen = false;
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                        this.search();
                        if (data.auto_print) this.printReceipt(data);
                    } catch (e) {
                        this.error = 'Error de conexión. Intenta nuevamente.';
                    } finally {
                        this.busy = false;
                    }
                },
            };
        }
    </script>
</x-app-layout>