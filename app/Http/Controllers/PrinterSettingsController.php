<?php

namespace App\Http\Controllers;

use App\Models\PrinterSetting;
use App\Services\Printing\PrinterException;
use App\Services\Printing\ThermalPrinter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PrinterSettingsController extends Controller
{
    public function edit(): View
    {
        return view('settings.printer', ['setting' => PrinterSetting::current()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $setting = PrinterSetting::query()->first() ?? new PrinterSetting();
        $setting->fill($data)->save();

        return redirect()->route('printer.edit')->with('status', 'Configuración de la impresora guardada.');
    }

    /** Imprime un ticket de prueba con lo que hay en el formulario, sin necesidad de guardar antes. */
    public function test(Request $request, ThermalPrinter $printer): RedirectResponse
    {
        $data = $this->validated($request);

        try {
            $company = $request->user()->branch?->company;
            $printer->printTest(new PrinterSetting($data), (string) ($company?->trade_name ?: $company?->legal_name ?: config('app.name')));
        } catch (PrinterException $e) {
            return back()->withInput()->withErrors(['printer' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Log::error('Prueba de impresora fallida', ['error' => $e->getMessage()]);

            return back()->withInput()->withErrors(['printer' => 'No se pudo imprimir la prueba: '.$e->getMessage()]);
        }

        return back()->withInput()->with('status', 'Ticket de prueba enviado. Si salió completo y con tildes, guarda la configuración.')->with('rawbt', $printer->deviceJob());
    }

    /** @return array<string,mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'connection' => ['required', Rule::in(array_keys(PrinterSetting::CONNECTIONS))],
            'host' => ['nullable', 'required_if:connection,network', 'string', 'max:100', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            // Se restringen los caracteres porque el nombre se usa en un comando de Windows
            'share_name' => ['nullable', 'required_if:connection,windows', 'string', 'max:100', 'regex:/^[\p{L}\p{N} _.\-\\\\$]+$/u'],
            'device' => ['nullable', 'required_if:connection,serial', 'string', 'max:100', 'regex:/^[\p{L}\p{N} _.\-:\/\\\\()~]+$/u'],
            'baud' => ['nullable', Rule::in([1200, 2400, 4800, 9600, 19200, 38400, 57600, 115200])],
            'paper' => ['required', Rule::in(array_keys(PrinterSetting::PAPERS))],
            'columns' => ['nullable', 'required_if:paper,custom', 'integer', 'between:20,64'],
            'dots' => ['nullable', 'required_if:paper,custom', 'integer', 'between:200,832'],
            'codepage' => ['required', Rule::in(array_keys(PrinterSetting::CODEPAGES))],
            'cut_mode' => ['required', Rule::in(array_keys(PrinterSetting::CUTS))],
            'feed_before_cut' => ['required', 'integer', 'between:0,10'],
            'copies' => ['required', 'integer', 'between:1,5'],
            'auto_print_receipt' => ['nullable', 'boolean'],
            'pdf_sheet_mm' => ['nullable', 'integer', 'between:50,3300'],
        ], [
            'host.regex' => 'Escribe solo la IP o el nombre del equipo (por ejemplo 192.168.1.50).',
            'share_name.regex' => 'El nombre compartido solo puede llevar letras, números, espacios, punto, guion y guion bajo.',
            'device.regex' => 'Escribe el puerto como COM3, LPT1 o /dev/usb/lp0.',
            'host.required_if' => 'Escribe la IP de la impresora.',
            'share_name.required_if' => 'Escribe el nombre con el que Windows comparte la impresora.',
            'pdf_sheet_mm.between' => 'El largo de la hoja debe estar entre 50 y 3300 mm.',
            'device.required_if' => 'Escribe el puerto (por ejemplo COM3).',
        ]);

        $data['port'] = (int) ($data['port'] ?? 9100);
        $data['baud'] = (int) ($data['baud'] ?? 9600);
        $data['columns'] = (int) ($data['columns'] ?? 48);
        $data['dots'] = (int) ($data['dots'] ?? 576);
        $data['pdf_sheet_mm'] = (int) ($data['pdf_sheet_mm'] ?? 210);
        $data['auto_print_receipt'] = $request->boolean('auto_print_receipt');

        return $data;
    }
}