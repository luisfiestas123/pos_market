<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Datos de la empresa y SUNAT</h2></x-slot>
    <div class="mx-auto max-w-3xl p-4">
        @include('partials.flash')
        <form method="POST" action="{{ route('company.update') }}" enctype="multipart/form-data" class="space-y-6">
            @csrf @method('PUT')

            <section class="grid gap-4 rounded bg-white p-6 shadow sm:grid-cols-2">
                <h3 class="font-semibold sm:col-span-2">Emisor</h3>
                <label>RUC<input name="ruc" value="{{ old('ruc', $company->ruc) }}" class="mt-1 w-full rounded border-gray-300" required></label>
                <label>Razón social<input name="legal_name" value="{{ old('legal_name', $company->legal_name) }}" class="mt-1 w-full rounded border-gray-300" required></label>
                <label>Nombre comercial<input name="trade_name" value="{{ old('trade_name', $company->trade_name) }}" class="mt-1 w-full rounded border-gray-300"></label>
                <label>IGV (%)<input type="number" step="0.01" name="igv_rate" value="{{ old('igv_rate', $company->igv_rate) }}" class="mt-1 w-full rounded border-gray-300" required></label>
                <label class="sm:col-span-2">Dirección fiscal<input name="address" value="{{ old('address', $company->address) }}" class="mt-1 w-full rounded border-gray-300" required></label>
                <label>Ubigeo (6 dígitos)<input name="ubigeo" value="{{ old('ubigeo', $company->ubigeo) }}" class="mt-1 w-full rounded border-gray-300" required></label>
                <label>Departamento<input name="department" value="{{ old('department', $company->department) }}" class="mt-1 w-full rounded border-gray-300"></label>
                <label>Provincia<input name="province" value="{{ old('province', $company->province) }}" class="mt-1 w-full rounded border-gray-300"></label>
                <label>Distrito<input name="district" value="{{ old('district', $company->district) }}" class="mt-1 w-full rounded border-gray-300"></label>
                <label>Teléfono<input name="phone" value="{{ old('phone', $company->phone) }}" class="mt-1 w-full rounded border-gray-300"></label>
                <label>Correo<input type="email" name="email" value="{{ old('email', $company->email) }}" class="mt-1 w-full rounded border-gray-300"></label>
            </section>

            <section class="grid gap-4 rounded bg-white p-6 shadow sm:grid-cols-2">
                <h3 class="font-semibold sm:col-span-2">Conexión con SUNAT</h3>
                <label>Ambiente
                    <select name="sunat_env" class="mt-1 w-full rounded border-gray-300">
                        <option value="beta" @selected(old('sunat_env', $company->sunat_env) === 'beta')>Beta (pruebas)</option>
                        <option value="production" @selected(old('sunat_env', $company->sunat_env) === 'production')>Producción</option>
                    </select>
                </label>
                <div></div>
                <label>Usuario SOL<input name="sol_user" value="{{ old('sol_user', $company->sol_user) }}" autocomplete="off" class="mt-1 w-full rounded border-gray-300"></label>
                <label>Clave SOL <span class="text-xs text-gray-500">{{ $company->sol_password ? '(guardada; escribe para cambiarla)' : '' }}</span>
                    <input type="password" name="sol_password" autocomplete="new-password" class="mt-1 w-full rounded border-gray-300"></label>

                <div class="sm:col-span-2 rounded border p-3 text-sm">
                    @if ($certificate)
                        <p>Certificado: <b>{{ $certificate['subject'] }}</b> ·
                            vence el <b class="{{ $certificate['expires_at']->isPast() ? 'text-red-600' : ($certificate['expires_at']->diffInDays(now(), true) < 30 ? 'text-orange-600' : 'text-green-700') }}">{{ $certificate['expires_at']->format('d/m/Y') }}</b>
                            @if ($certificate['expires_at']->isPast()) <b class="text-red-600">(vencido)</b>@endif</p>
                    @elseif ($company->certificate_path)
                        <p class="text-red-600">No se pudo leer el certificado guardado. Sube uno nuevo.</p>
                    @else
                        <p class="text-gray-600">Aún no has subido un certificado digital.</p>
                    @endif
                </div>
                <label>Certificado (.pem, .pfx o .p12)<input type="file" name="certificate" accept=".pem,.pfx,.p12" class="mt-1 w-full text-sm"></label>
                <label>Contraseña del certificado<input type="password" name="certificate_password" autocomplete="new-password" class="mt-1 w-full rounded border-gray-300"></label>
                <p class="text-xs text-gray-500 sm:col-span-2">El certificado y las claves se guardan fuera de la carpeta pública y las claves cifradas. Un .pem debe incluir la clave privada.</p>
            </section>

            <button class="rounded bg-indigo-600 px-6 py-2 text-white">Guardar</button>
        </form>
    </div>
</x-app-layout>
