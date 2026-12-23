<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrinterSetting extends Model
{
    public const CONNECTIONS = [
        'network' => 'Red (IP del equipo, puerto 9100)',
        'windows' => 'USB: impresora instalada en Windows y compartida',
        'serial' => 'Puerto COM / Bluetooth / LPT / archivo',
        'browser' => 'Solo desde el navegador (sistema en la web)',
        'rawbt' => 'Bluetooth de la tablet o celular (app RawBT)',
    ];

    public const PAPERS = ['58' => '58 mm (32 columnas)', '80' => '80 mm (48 columnas)', 'custom' => 'Personalizado'];

    public const CODEPAGES = [
        'cp858' => 'CP858 (español, recomendado)',
        'cp850' => 'CP850',
        'cp437' => 'CP437',
        'cp1252' => 'Windows-1252',
        'ascii' => 'Sin tildes (si salen símbolos raros)',
    ];

    public const CUTS = ['partial' => 'Corte parcial', 'full' => 'Corte total', 'none' => 'Sin corte'];

    // Ojo: «connection» es también una propiedad interna de Eloquent (la conexión de base de datos).
    // Dentro de esta clase se lee siempre con getAttribute('connection') para obtener el valor de la columna.
    protected $fillable = [
        'connection', 'host', 'port', 'share_name', 'device', 'baud', 'paper', 'columns', 'dots',
        'codepage', 'cut_mode', 'feed_before_cut', 'copies', 'auto_print_receipt',
        'pdf_sheet_mm',
    ];

    protected $casts = ['auto_print_receipt' => 'boolean'];

    /** La configuración única de la impresora (se crea con valores por defecto la primera vez). */
    public static function current(): self
    {
        return static::query()->first() ?? new static([
            'connection' => 'network', 'port' => 9100, 'baud' => 9600, 'paper' => '80', 'columns' => 48, 'dots' => 576,
            'codepage' => 'cp858', 'cut_mode' => 'partial', 'feed_before_cut' => 3, 'copies' => 1, 'auto_print_receipt' => false,
        ]);
    }

    /** Columnas y puntos reales según el papel elegido. */
    public function layout(): array
    {
        return match ($this->paper) {
            '58' => ['columns' => 32, 'dots' => 384],
            '80' => ['columns' => 48, 'dots' => 576],
            default => ['columns' => (int) $this->columns ?: 48, 'dots' => (int) $this->dots ?: 576],
        };
    }

    /** Ancho imprimible en mm: las ticketeras trabajan a 8 puntos por mm (80 mm imprime 72; 58 mm imprime 48). */
    public function printableWidthMm(): float
    {
        return $this->layout()['dots'] / 8;
    }

    /** Largo de la hoja elegida en Windows para imprimir el ticket en PDF. */
    public function pdfSheetMm(): int
    {
        return (int) $this->pdf_sheet_mm ?: 210;
    }

    public function isConfigured(): bool
    {
        return match ($this->getAttribute('connection')) {
            'network' => filled($this->host),
            'windows' => filled($this->share_name),
            'serial' => filled($this->device),
            'rawbt' => true,
            default => false,
        };
    }

    /** Texto corto para mostrar a dónde se imprime. */
    public function destination(): string
    {
        return match ($this->getAttribute('connection')) {
            'network' => "{$this->host}:{$this->port}",
            'windows' => (string) $this->share_name,
            'serial' => (string) $this->device,
            'rawbt' => 'App RawBT del equipo que imprime',
            default => '—',
        };
    }
}