<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompanyRequest;
use App\Services\CertificateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CompanyController extends Controller
{
    public function __construct(private CertificateService $certificates) {}

    public function edit(Request $request): View
    {
        $company = $request->user()->branch->company;
        $disk = Storage::disk('local');

        $certificate = null;
        if ($company->certificate_path && $disk->exists($company->certificate_path)) {
            $certificate = $this->certificates->inspect($disk->get($company->certificate_path), $company->certificate_password);
        }

        return view('company.edit', compact('company', 'certificate'));
    }

    public function update(CompanyRequest $request): RedirectResponse
    {
        $company = $request->user()->branch->company;
        $data = $request->safe()->except(['certificate', 'certificate_password', 'sol_password']);
        $disk = Storage::disk('local');

        // Los secretos solo se reemplazan si se envían (no se muestran en el formulario)
        if ($request->filled('sol_password')) {
            $data['sol_password'] = $request->input('sol_password');
        }

        $certPassword = $request->filled('certificate_password') ? $request->input('certificate_password') : $company->certificate_password;
        $newPath = null;

        if ($request->hasFile('certificate')) {
            $file = $request->file('certificate');
            $content = $file->get();

            if (! $this->certificates->inspect($content, $certPassword)) {
                throw ValidationException::withMessages([
                    'certificate' => 'No se pudo leer el certificado: revisa la contraseña y que el .pem incluya la clave privada.',
                ]);
            }

            $newPath = 'certs/'.$data['ruc'].'-'.Str::random(8).'.'.strtolower($file->getClientOriginalExtension());
            $disk->put($newPath, $content);
            $data['certificate_path'] = $newPath;
        }
        $data['certificate_password'] = $certPassword;

        if ($data['sunat_env'] === 'production') {
            $hasCert = ($data['certificate_path'] ?? $company->certificate_path) !== null;
            $hasSol = ($data['sol_user'] ?? $company->sol_user) && ($request->filled('sol_password') || $company->sol_password);

            if (! $hasCert || ! $hasSol) {
                if ($newPath) {
                    $disk->delete($newPath);
                }
                throw ValidationException::withMessages([
                    'sunat_env' => 'Para producción necesitas certificado digital y credenciales SOL.',
                ]);
            }
        }

        $oldPath = $company->certificate_path;
        $company->update($data);

        if ($newPath && $oldPath && $oldPath !== $newPath) {
            $disk->delete($oldPath);
        }

        return back()->with('status', 'Datos de la empresa actualizados.');
    }
}
