<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductFitment;

/** Tipos, colores y motos para elegir: los usan el formulario rápido y la plantilla de Excel. */
class ProductSuggestions
{
    /** Primero lo que ya usa el negocio (lo más usado adelante) y después las sugerencias que falten. */
    public function types(): array
    {
        $used = Category::active()->has('products')->withCount('products')->orderByDesc('products_count')->limit(30)->pluck('name')->reject(fn ($n) => $n === 'General');
        $hidden = Category::where('is_active', false)->pluck('name');

        return $this->withSuggestions($used, collect(config('casamarket.part_types'))->diff($hidden));
    }

    public function colors(): array
    {
        $used = Product::whereNotNull('color')->where('color', '!=', '')->selectRaw('color, COUNT(*) as n')->groupBy('color')->orderByDesc('n')->limit(20)->pluck('color');

        return $this->withSuggestions($used, collect(['Negro', 'Rojo', 'Azul', 'Blanco', 'Amarillo', 'Verde', 'Naranja', 'Sin pintar']));
    }

    /** @return array<int,array{brand:string,model:string}> */
    public function motorcycles(): array
    {
        $used = ProductFitment::selectRaw('brand, model, COUNT(*) as n')->groupBy('brand', 'model')->orderByDesc('n')->limit(60)->get()
            ->map(fn ($f) => $f->brand.'|'.$f->model);

        return array_map(function ($m) {
            [$brand, $model] = str_contains($m, '|') ? explode('|', $m, 2) : ['', $m];

            return ['brand' => trim($brand), 'model' => trim($model)];
        }, $this->withSuggestions($used, collect(config('casamarket.moto_models'))));
    }

    private function withSuggestions($used, $suggested): array
    {
        return $used->concat($suggested)->unique(fn ($v) => mb_strtolower((string) $v))->values()->all();
    }
}
