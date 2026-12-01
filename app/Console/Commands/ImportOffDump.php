<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportOffDump extends Command
{
    protected $signature = 'products:import-off-dump
        {file=storage/app/off/en.openfoodfacts.org.products.csv.gz : Ruta del CSV (.gz o .csv)}
        {--prefix=775 : Prefijo GS1 a incluir además de los marcados como Perú (vacío para desactivar)}
        {--category= : category_id para los productos importados}
        {--dry-run : Solo cuenta, no guarda}';

    protected $description = 'Importa productos de Perú desde el volcado CSV de Open Food Facts';

    public function handle(): int
    {
        $path = base_path($this->argument('file'));
        if (! is_file($path)) {
            $path = $this->argument('file'); // permite ruta absoluta
        }
        if (! is_file($path)) {
            $this->error('No encuentro el archivo.');
            return self::FAILURE;
        }

        $stream = str_ends_with($path, '.gz') ? "compress.zlib://{$path}" : $path;
        $fh = fopen($stream, 'r');

        $headers = explode("\t", rtrim((string) fgets($fh), "\r\n"));
        $idx = array_flip($headers);

        foreach (['code', 'product_name', 'brands', 'quantity', 'countries_tags'] as $c) {
            if (! isset($idx[$c])) {
                $this->error("Falta la columna '{$c}'. Revisa el formato del archivo.");
                return self::FAILURE;
            }
        }

        $prefix  = (string) $this->option('prefix');
        $dry     = $this->option('dry-run');
        $catId   = $this->option('category') ? (int) $this->option('category') : null;
        $batch   = [];
        $stats   = ['leidas' => 0, 'peru' => 0, 'creados' => 0, 'existentes' => 0, 'invalidos' => 0];

        while (($line = fgets($fh)) !== false) {
            $stats['leidas']++;
            $r = explode("\t", rtrim($line, "\r\n"));

            $barcode = preg_replace('/\D/', '', $r[$idx['code']] ?? '');
            $esPeru  = str_contains($r[$idx['countries_tags']] ?? '', 'en:peru')
                    || ($prefix !== '' && strlen($barcode) === 13 && str_starts_with($barcode, $prefix));

            if (! $esPeru) continue;
            $stats['peru']++;

            $name = trim($r[$idx['product_name']] ?? '');
            if ($name === '' || ! $this->validGtin($barcode)) {
                $stats['invalidos']++;
                continue;
            }

            $brand = trim(explode(',', $r[$idx['brands']] ?? '')[0]);
            $full  = trim(implode(' ', array_filter([$name, $brand, $r[$idx['quantity']] ?? ''])));

            $batch[$barcode] = $full;

            if (count($batch) >= 500) {
                $this->flush($batch, $stats, $catId, $dry);
                $batch = [];
            }
        }
        $this->flush($batch, $stats, $catId, $dry);
        fclose($fh);

        $this->info(sprintf(
            '%sLeídas: %s | De Perú: %d | Creados: %d | Ya existían: %d | Inválidos: %d',
            $dry ? '[DRY RUN] ' : '',
            number_format($stats['leidas']), $stats['peru'], $stats['creados'], $stats['existentes'], $stats['invalidos']
        ));

        return self::SUCCESS;
    }

    private function flush(array $batch, array &$stats, ?int $catId, bool $dry): void
    {
        if (! $batch) return;

        $existing = Product::withTrashed()->whereIn('barcode', array_keys($batch))->pluck('barcode')->all();
        $stats['existentes'] += count($existing);

        $now  = now();
        $rows = [];
        foreach ($batch as $barcode => $name) {
            if (in_array((string) $barcode, $existing, true)) continue;
            $rows[] = [
                'category_id' => $catId,
                'code'        => $barcode,
                'barcode'     => $barcode,
                'name'        => mb_substr($name, 0, 255),
                'sale_price'  => 0,
                'is_active'   => 0, // inactivo hasta que se defina el precio
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }

        $stats['creados'] += count($rows);
        if (! $dry && $rows) {
            DB::table('products')->insert($rows);
        }
    }

    private function validGtin(string $code): bool
    {
        if (! preg_match('/^(\d{8}|\d{12,14})$/', $code)) return false;
        $digits = array_map('intval', str_split($code));
        $check  = array_pop($digits);
        $sum = 0;
        foreach (array_reverse($digits) as $i => $d) {
            $sum += $d * ($i % 2 === 0 ? 3 : 1);
        }
        return ((10 - $sum % 10) % 10) === $check;
    }
}