<?php

namespace App\Services;

use App\Exceptions\SaleException;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Suma al stock lo que entra al almacén: piezas terminadas o accesorios comprados. No descuenta materiales. */
class ProductionService
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * @param  array<int,array{product_id:int|string,quantity:float|int|string,unit_cost?:float|int|string|null}>  $items
     * @return float unidades registradas
     */
    public function register(array $items, User $user, ?string $notes = null, bool $bought = false): float
    {
        // Un producto repetido en la lista se registra una sola vez, con la suma
        $quantities = [];
        $costs = [];
        foreach ($items as $item) {
            $id = (int) $item['product_id'];
            $quantities[$id] = round(($quantities[$id] ?? 0) + (float) $item['quantity'], 3);
            if ($bought && (float) ($item['unit_cost'] ?? 0) > 0) {
                $costs[$id] = round((float) $item['unit_cost'], 4);
            }
        }
        ksort($quantities); // siempre en el mismo orden: evita bloqueos cruzados entre dos registros a la vez

        return DB::transaction(function () use ($quantities, $costs, $user, $notes, $bought) {
            $products = Product::whereIn('id', array_keys($quantities))->get()->keyBy('id');

            foreach ($quantities as $id => $qty) {
                $product = $products[$id] ?? throw new SaleException('Uno de los productos ya no existe.');

                if (! $product->allowsDecimalQuantity() && abs($qty - round($qty)) > 0.0001) {
                    throw new SaleException("{$product->name} se cuenta por unidad: la cantidad debe ser un número entero.");
                }
                if (isset($costs[$id])) {
                    $product->update(['cost_price' => $costs[$id]]); // último costo, igual que en Compras
                }
                // Lo que entra al almacén se controla: sin esto, el stock subiría pero las ventas no lo bajarían
                if (! $product->track_stock) {
                    $product->update(['track_stock' => true]);
                }

                $this->inventory->increase(
                    $product, $user->branch_id, $qty, $bought ? 'purchase' : 'production',
                    $user->id, (float) $product->cost_price, null, $notes,
                );
            }

            return round(array_sum($quantities), 3);
        });
    }
}
