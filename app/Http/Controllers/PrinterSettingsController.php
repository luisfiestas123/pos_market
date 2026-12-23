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

/** Ajustes → Impresoras: la de tickets y la de stickers, cada una con su conexión, lenguaje y papel. */
class PrinterSettingsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('settings.printer', [
            'receipt' => PrinterSetting::forReceipts(),
            'label' => PrinterSetting::labelProfile(),
            'tab' => $request->query('tab') === 'label' || old('purpose') === 'label' ? 'label' : 'receipt',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $setting = PrinterSetting::query()->where('purpose', $data['purpose'])->first() ?? new PrinterSetting(['purpose' => $data['purpose']]);
        $setting->fill($data)->save();

        $name = $data['purpose'] === 'label' ? 'de stickers' : 'de tickets';

        return redirect()->route('printer.edit', $data['purpose'] === 'label' ? ['tab' => 'label'] : [])->with('status', "Configuración de la impresora {$name} guardada.");
    }

    /** Imprime una prueba con lo que hay en el formulario, sin necesidad de guardar antes. */
    public function test(Request $request, ThermalPrinter $printer): RedirectResponse
    {
        $data = $this->validated($request);

        try {
            $setting = $data['connection'] === PrinterSetting::SAME_AS_RECEIPT
                ? PrinterSetting::forReceipts()
                : new PrinterSetting($data);
            $company = $request->user()->branch?->company;
            $printer->printTest($setting, (string) ($company?->trade_name ?: $company?->legal_name ?: config('app.name')));
        } catch (PrinterException $e) {
            return back()->withInput()->withErrors(['printer' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Log::error('Prueba de impresora fallida', ['error' => $e->getMessage()]);

            return back()->withInput()->withErrors(['printer' => 'No se pudo imprimir la prueba: '.$e->getMessage()]);
        }

        $what = $data['purpose'] === 'label' && $data['language'] !== 'escpos' ? 'Sticker' : 'Ticket';

        return back()->withInput()
            ->with('status', "{$what} de prueba enviado. Si salió completo y en su sitio, guarda la configuración.")
            ->with('rawbt', $printer->deviceJob());
    }

    /** La impresora de stickers mide el rollo, con lo que hay en el formulario. */
    public function calibrate(Request $request, ThermalPrinter $printer): RedirectResponse
    {
        $data = $this->validated($request);

        try {
            $printer->calibrate(new PrinterSetting($data));
        } catch (PrinterException $e) {
            return back()->withInput()->withErrors(['printer' => $e->getMessage()]);
        }

        return back()->withInput()
            ->with('status', 'Calibrando: la impresora avanza unos stickers y se detiene. Luego toca «Imprimir prueba».')
            ->with('rawbt', $printer->deviceJob());
    }

    /** @return array<string,mixed> */
    private function validated(Request $request): array
    {
        $purpose = $request->input('purpose') === 'label' ? 'label' : 'receipt';
        $connections = array_keys(PrinterSetting::CONNECTIONS);
        if ($purpose === 'label') {
            $connections[] = PrinterSetting::SAME_AS_RECEIPT;
        }
        // «La misma de tickets» es una ticketera: imprime los stickers como tickets cortos
        if ($purpose === 'label' && $request->input('connection') === PrinterSetting::SAME_AS_RECEIPT) {
            $request->merge(['language' => 'escpos']);
        }
        $sticker = $purpose === 'label' && in_array($request->input('language'), ['tspl', 'zpl', 'epl'], true);

        $data = $request->validate([
            'connection' => ['required', Rule::in($connections)],
            'host' => ['nullable', 'required_if:connection,network', 'string', 'max:100', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            // Se restringen los caracteres porque el nombre se usa en un comando de Windows
            'share_name' => ['nullable', 'required_if:connection,windows', 'string', 'max:100', 'regex:/^[\p{L}\p{N} _.\-\\\\$]+$/u'],
            'device' => ['nullable', 'required_if:connection,serial', 'string', 'max:100', 'regex:/^[\p{L}\p{N} _.\-:\/\\\\()~]+$/u'],
            'baud' => ['nullable', Rule::in([1200, 2400, 4800, 9600, 19200, 38400, 57600, 115200])],
            'language' => [$purpose === 'label' ? 'required' : 'nullable', Rule::in(array_keys(PrinterSetting::LANGUAGES))],
            // Ticketera
            'paper' => [$sticker ? 'nullable' : 'required', Rule::in(array_keys(PrinterSetting::PAPERS))],
            'columns' => ['nullable', Rule::requiredIf(! $sticker && $request->input('paper') === 'custom'), 'integer', 'between:20,64'],
            'dots' => ['nullable', Rule::requiredIf(! $sticker && $request->input('paper') === 'custom'), 'integer', 'between:200,832'],
            'codepage' => ['nullable', Rule::in(array_keys(PrinterSetting::CODEPAGES))],
            'cut_mode' => ['nullable', Rule::in(array_keys(PrinterSetting::CUTS))],
            'feed_before_cut' => ['nullable', 'integer', 'between:0,10'],
            'copies' => ['nullable', 'integer', 'between:1,5'],
            'auto_print_receipt' => ['nullable', 'boolean'],
            'pdf_sheet_mm' => ['nullable', 'integer', 'between:50,3300'],
            // Rollo de stickers
            'roll' => ['nullable', 'string', 'max:12'],
            'label_width' => [$sticker ? 'required' : 'nullable', 'numeric', 'between:10,120'],
            'label_height' => [$sticker ? 'required' : 'nullable', 'numeric', 'between:8,300'],
            'label_gap' => ['nullable', 'numeric', 'between:0,10'],
            'label_cols' => ['nullable', 'integer', 'between:1,4'],
            'label_col_gap' => ['nullable', 'numeric', 'between:0,10'],
            'media_type' => ['nullable', Rule::in(array_keys(PrinterSetting::MEDIA))],
            'dpi' => ['nullable', Rule::in(array_keys(PrinterSetting::DPIS))],
            'density' => ['nullable', 'integer', 'between:0,15'],
            'speed' => ['nullable', 'integer', 'between:1,6'],
            'offset_x' => ['nullable', 'numeric', 'between:-50,50'],
            'offset_y' => ['nullable', 'numeric', 'between:-20,20'],
            'media_align' => ['nullable', Rule::in(array_keys(PrinterSetting::ALIGNS))],
            'head_width' => ['nullable', Rule::in(array_keys(PrinterSetting::HEADS))],
            'label_rotate' => ['nullable', 'boolean'],
            'label_finish' => ['nullable', Rule::in(array_keys(PrinterSetting::FINISHES))],
        ], [
            'host.regex' => 'Escribe solo la IP o el nombre del equipo (por ejemplo 192.168.1.50).',
            'share_name.regex' => 'El nombre compartido solo puede llevar letras, números, espacios, punto, guion y guion bajo.',
            'device.regex' => 'Escribe el puerto como COM3, LPT1 o /dev/usb/lp0.',
            'host.required_if' => 'Escribe la IP de la impresora.',
            'share_name.required_if' => 'Escribe el nombre con el que Windows comparte la impresora.',
            'device.required_if' => 'Escribe el puerto (por ejemplo COM3).',
            'pdf_sheet_mm.between' => 'El largo de la hoja debe estar entre 50 y 3300 mm.',
            'label_width.required' => 'Escribe el ancho del sticker (está en la caja o el rollo).',
            'label_height.required' => 'Escribe el alto del sticker.',
            'label_width.between' => 'El ancho del sticker debe estar entre 10 y 120 mm.',
            'label_height.between' => 'El alto del sticker debe estar entre 8 y 300 mm.',
        ]);

        // Varias columnas no pueden pasar del ancho de la impresora más grande (4 pulgadas, unos 108 mm)
        if ($sticker) {
            $total = (int) ($data['label_cols'] ?? 1) * (float) $data['label_width'] + ((int) ($data['label_cols'] ?? 1) - 1) * (float) ($data['label_col_gap'] ?? 0);
            if ($total > 120) {
                throw \Illuminate\Validation\ValidationException::withMessages(['label_width' => 'Esas columnas suman '.round($total).' mm: no entran en la impresora. Revisa el ancho y los stickers por fila.']);
            }
        }

        $d = PrinterSetting::DEFAULTS;
        $data['purpose'] = $purpose;
        $data['language'] = $purpose === 'label' ? $data['language'] : 'escpos';
        foreach (['port', 'baud', 'columns', 'dots', 'pdf_sheet_mm', 'feed_before_cut', 'copies', 'label_cols', 'dpi', 'density', 'speed', 'head_width'] as $k) {
            $data[$k] = (int) ($data[$k] ?? $d[$k]);
        }
        foreach (['label_width', 'label_height', 'label_gap', 'label_col_gap', 'offset_x', 'offset_y'] as $k) {
            $data[$k] = (float) ($data[$k] ?? $d[$k]);
        }
        foreach (['paper', 'codepage', 'cut_mode', 'media_type', 'label_finish', 'media_align'] as $k) {
            $data[$k] ??= $d[$k];
        }
        $data['label_rotate'] = $request->boolean('label_rotate');
        // Solo la impresora de tickets imprime el comprobante al cobrar
        $data['auto_print_receipt'] = $purpose === 'receipt' && $request->boolean('auto_print_receipt');

        return $data;
    }
}
