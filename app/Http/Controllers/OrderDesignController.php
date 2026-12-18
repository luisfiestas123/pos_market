<?php

namespace App\Http\Controllers;

use App\Services\OrderDesign;
use App\Services\OrderPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrderDesignController extends Controller
{
    public function __construct(private OrderDesign $design) {}

    public function edit(Request $request): View
    {
        $company = $request->user()->branch->company;

        return view('settings.design', [
            'company' => $company, 'design' => $this->design->settings($company), 'theme' => $this->design->theme($company),
            'styles' => array_filter(OrderDesign::STYLES, fn ($key) => $key !== 'special' || $this->design->hasSpecial(), ARRAY_FILTER_USE_KEY),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $image = ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:min_width=100,min_height=40,max_width=4200,max_height=4200'];
        $color = ['required', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $data = $request->validate([
            'style' => ['required', Rule::in(array_keys(OrderDesign::STYLES))],
            'pattern' => ['required', Rule::in(array_keys(OrderDesign::PATTERNS))],
            'main' => $color, 'dark' => $color,
            'slogan' => ['nullable', 'string', 'max:45'], 'terms' => ['nullable', 'string', 'max:300'],
            'logo' => $image, 'header' => $image, 'photo' => $image,
            'remove' => ['nullable', 'array'], 'remove.*' => [Rule::in(OrderDesign::FILES)],
        ], [
            'logo.*' => 'El logo debe ser una imagen PNG, JPG o WebP de hasta 8 MB y 4200 píxeles por lado.',
            'header.*' => 'La cabecera debe ser una imagen PNG, JPG o WebP de hasta 8 MB y 4200 píxeles por lado.',
            'photo.*' => 'La foto debe ser una imagen PNG, JPG o WebP de hasta 8 MB y 4200 píxeles por lado.',
            'main.*' => 'Elige el color principal.', 'dark.*' => 'Elige el color de fondo.',
        ]);

        $saved = $this->design->save($request->user()->branch->company, [
            'style' => $data['style'], 'pattern' => $data['pattern'], 'main' => strtolower($data['main']), 'dark' => strtolower($data['dark']),
            'logo_panel' => $request->boolean('logo_panel'), 'slogan' => trim((string) ($data['slogan'] ?? '')), 'terms' => trim((string) ($data['terms'] ?? '')),
        ], array_filter($request->only(OrderDesign::FILES)), $data['remove'] ?? []);

        return $saved
            ? redirect()->route('design.edit')->with('status', 'Diseño guardado.')
            : back()->withInput()->withErrors('No se pudo leer una de las imágenes. Prueba con otra en PNG o JPG.');
    }

    public function sample(Request $request, OrderPdf $pdf, string $type): Response
    {
        $file = $pdf->sample($request->user()->branch->company, $type === 'label');
        abort_if($file === null, 404);

        return $file->stream("ejemplo_{$type}.pdf");
    }
}
