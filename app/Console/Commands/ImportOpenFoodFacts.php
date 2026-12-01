<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class ImportOpenFoodFacts extends Command
{
    protected $signature = 'products:import-off
        {--pages=5 : Cantidad de páginas (100 productos c/u)}
        {--start=1 : Página inicial (para retomar)}
        {--category= : category_id para los productos importados}
        {--images : Descargar imagen frontal}';

    protected $description = 'Importa productos peruanos desde Open Food Facts';

    public function handle(): int
    {
        $start = (int) $this->option('start');
        $end   = $start + (int) $this->option('pages') - 1;
        $stats = ['creados' => 0, 'existentes' => 0, 'omitidos' => 0];

        for ($page = $start; $page <= $end; $page++) {
            $res = Http::timeout(60)
                ->withHeaders(['User-Agent' => 'CasaMarket-POS/1.0 (tu-correo@dominio.com)'])
                ->get('https://world.openfoodfacts.org/api/v2/search', [
                    'countries_tags_en' => 'peru',
                    'fields'            => 'code,product_name,product_name_es,brands,quantity,image_front_url',
                    'page_size'         => 100,
                    'page'              => $page,
                ]);

            if (! $res->successful()) {
                $this->error("Página {$page}: error HTTP {$res->status()}. Retoma con --start={$page}");
                return self::FAILURE;
            }

            $products = $res->json('products', []);
            if (! $products) {
                $this->info('No hay más resultados.');
                break;
            }

            foreach ($products as $p) {
                $barcode = preg_replace('/\D/', '', (string) ($p['code'] ?? ''));
                $name = trim(($p['product_name_es'] ?? '') ?: ($p['product_name'] ?? ''));

                if (! $this->validGtin($barcode) || $name === '') {
                    $stats['omitidos']++;
                    continue;
                }

                if (Product::withTrashed()->where('barcode', $barcode)->exists()) {
                    $stats['existentes']++;
                    continue;
                }

                $brand = trim(explode(',', $p['brands'] ?? '')[0]);
                $full  = trim(implode(' ', array_filter([$name, $brand, $p['quantity'] ?? null])));

                $data = [
                    'code'       => $barcode,
                    'barcode'    => $barcode,
                    'name'       => mb_substr($full, 0, 255),
                    'sale_price' => 0,
                    'is_active'  => false, // inactivo hasta que pongas precio
                ];
                if ($this->option('category')) {
                    $data['category_id'] = (int) $this->option('category');
                }

                if ($this->option('images') && ! empty($p['image_front_url'])) {
                    $img = Http::timeout(15)->get($p['image_front_url']);
                    if ($img->successful()) {
                        $path = "products/{$barcode}.jpg";
                        Storage::disk('public')->put($path, $img->body());
                        $data['image_path'] = $path;
                    }
                }

                Product::create($data);
                $stats['creados']++;
            }

            $this->line("Página {$page} lista.");
            sleep(7); // la API limita las búsquedas (~10 por minuto)
        }

        $this->info(sprintf('Creados: %d | Ya existían: %d | Omitidos: %d',
            $stats['creados'], $stats['existentes'], $stats['omitidos']));

        return self::SUCCESS;
    }

    private function validGtin(string $code): bool
    {
        if (! preg_match('/^(\d{8}|\d{12,14})$/', $code)) return false;
        $digits = array_map('intval', str_split($code));
        $check = array_pop($digits);
        $sum = 0;
        foreach (array_reverse($digits) as $i => $d) {
            $sum += $d * ($i % 2 === 0 ? 3 : 1);
        }
        return ((10 - $sum % 10) % 10) === $check;
    }
}