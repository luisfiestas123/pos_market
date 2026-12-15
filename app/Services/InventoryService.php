<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductStock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Única puerta de entrada para modificar stock.
 * Garantiza: bloqueo de fila, stock no negativo y registro en kardex.
 */
class InventoryService
{
    private const INCOMING = ['purchase', 'production', 'adjustment_in', 'sale_void', 'transfer_in'];

    public function increase(
        Product $product, int $branchId, float $qty, string $type,
        ?int $userId = null, ?float $unitCost = null, ?Model $reference = null, ?string $notes = null,
    ): InventoryMovement {
        return $this->move($product, $branchId, abs($qty), $type, $userId, $unitCost, $reference, $notes);
    }

    public function decrease(
        Product $product, int $branchId, float $qty, string $type,
        ?int $userId = null, ?float $unitCost = null, ?Model $reference = null, ?string $notes = null,
    ): InventoryMovement {
        return $this->move($product, $branchId, abs($qty), $type, $userId, $unitCost, $reference, $notes);
    }

    private function move(
        Product $product, int $branchId, float $qty, string $type,
        ?int $userId, ?float $unitCost, ?Model $reference, ?string $notes,
    ): InventoryMovement {
        return DB::transaction(function () use ($product, $branchId, $qty, $type, $userId, $unitCost, $reference, $notes) {
            ProductStock::firstOrCreate(
                ['product_id' => $product->id, 'branch_id' => $branchId],
                ['quantity' => 0],
            );

            $stock = ProductStock::where('product_id', $product->id)
                ->where('branch_id', $branchId)
                ->lockForUpdate()
                ->firstOrFail();

            $sign = in_array($type, self::INCOMING, true) ? 1 : -1;
            $current = (float) $stock->quantity;
            $new = round($current + ($sign * $qty), 3);

            if ($new < 0 && $product->track_stock) {
                throw InsufficientStockException::for($product->name, $current, $qty);
            }

            $stock->update(['quantity' => $new]);

            return InventoryMovement::create([
                'product_id' => $product->id,
                'branch_id' => $branchId,
                'user_id' => $userId,
                'type' => $type,
                'quantity' => $qty,
                'stock_after' => $new,
                'unit_cost' => $unitCost,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'notes' => $notes,
            ]);
        });
    }
}
