<?php

namespace App\Services;

use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Crea un producto por cada color de un modelo, todos unidos por «variant_group». */
class ProductModelService
{
    public function __construct(private InventoryService $inventory) {}

    /** @param array<string,mixed> $data datos ya validados por ProductModelRequest */
    public function create(array $data, User $user): Collection
    {
        return DB::transaction(function () use ($data, $user) {
            $group = (string) Str::uuid();

            return collect($data['colors'])->map(function (array $c) use ($data, $user, $group) {
                $color = trim($c['color']);
                $product = Product::create([
                    'category_id' => $data['category_id'] ?? null,
                    'code' => trim($c['code']),
                    'barcode' => filled($c['barcode'] ?? null) ? trim($c['barcode']) : (($data['auto_barcode'] ?? false) ? InternalBarcode::next() : null),
                    'name' => trim($data['name']).' '.$color,
                    'color' => $color,
                    'variant_group' => $group,
                    'unit_code' => 'NIU',
                    'igv_affectation' => $data['igv_affectation'],
                    'cost_price' => $data['cost_price'],
                    'sale_price' => $c['sale_price'] ?? $data['sale_price'],
                    'wholesale_price' => $data['wholesale_price'] ?? null,
                    'min_stock' => $data['min_stock'] ?? 0,
                    'track_stock' => true,
                    'is_active' => true,
                ]);
                $product->replaceFitments($data['fitments'] ?? []);

                if ((int) ($c['stock'] ?? 0) > 0) {
                    $this->inventory->increase(
                        $product, $user->branch_id, (int) $c['stock'], 'adjustment_in',
                        $user->id, (float) $product->cost_price, null, 'Stock inicial',
                    );
                }

                return $product;
            });
        });
    }
}
