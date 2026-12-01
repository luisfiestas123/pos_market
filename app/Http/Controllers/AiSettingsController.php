<?php

namespace App\Http\Controllers;

use App\Http\Requests\AiSettingRequest;
use App\Models\AiSetting;
use App\Services\Assistant\AiConfig;
use App\Services\Assistant\AiConfigResolver;
use App\Services\Assistant\AiConnectionTester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AiSettingsController extends Controller
{
    public function edit(AiConfigResolver $resolver): View
    {
        $setting = AiSetting::first();

        return view('settings.assistant', [
            'setting' => $setting ?? new AiSetting([
                'preset' => 'custom', 'driver' => 'openai_compatible', 'base_url' => '', 'model' => '',
                'max_tokens' => 1024, 'max_tokens_param' => 'max_tokens', 'share_customer_names' => true,
            ]),
            'hasKey' => filled($setting?->api_key),
            'usingEnv' => ! $setting && $resolver->current() !== null,
            'presets' => config('assistant.presets'),
        ]);
    }

    public function update(AiSettingRequest $request): RedirectResponse
    {
        $setting = AiSetting::first() ?? new AiSetting();

        $data = $request->safe()->only([
            'preset', 'driver', 'base_url', 'model', 'max_tokens', 'temperature', 'max_tokens_param', 'share_customer_names',
        ]);
        $data['extra_headers'] = $request->headersArray() ?: null;

        // El token nunca se muestra: solo se reemplaza si se escribe uno nuevo, o se borra a propósito
        if ($request->filled('api_key')) {
            $data['api_key'] = $request->input('api_key');
        } elseif ($request->boolean('clear_api_key')) {
            $data['api_key'] = null;
        }

        $setting->fill($data)->save();

        return back()->with('status', 'Configuración del asistente guardada. Usa "Probar conexión" para verificarla.');
    }

    /** Prueba con los valores del formulario (sin guardarlos). */
    public function test(AiSettingRequest $request, AiConnectionTester $tester): JsonResponse
    {
        $stored = AiSetting::first();

        $config = new AiConfig(
            driver: $request->input('driver'),
            baseUrl: $request->input('base_url'),
            apiKey: $request->filled('api_key') ? $request->input('api_key') : ($request->boolean('clear_api_key') ? null : $stored?->api_key),
            model: $request->input('model'),
            maxTokens: (int) $request->input('max_tokens'),
            temperature: $request->filled('temperature') ? (float) $request->input('temperature') : null,
            maxTokensParam: $request->input('max_tokens_param'),
            headers: $request->headersArray(),
            timeout: 30,
        );

        return response()->json($tester->test($config));
    }
}
