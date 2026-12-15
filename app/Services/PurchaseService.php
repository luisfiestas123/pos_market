<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PurchaseService
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * Registra una compra, ingresa stock y actualiza el último costo.
     * Convención: unit_cost INCLUYE IGV.
     *
     * @param array{supplier_id?:int|null,document_type?:string|null,document_number?:string|null,purchase_date:string,notes?:string|null,items:array<int,array{product_id:int,quantity:float|int|string,unit_cost:float|int|string}>} $data
     */
    public function register(array $data, User $user): Purchase
    {
        return DB::transaction(function () use ($data, $user) {
            $igvRate = (float) ($user->branch->company->igv_rate ?? 18);

            $total = 0.0;
            $lines = [];
            foreach ($data['items'] as $item) {
                $lineTotal = round((float) $item['quantity'] * (float) $item['unit_cost'], 2);
                $total += $lineTotal;
                $lines[] = $item + ['total' => $lineTotal];
            }
            $total = round($total, 2);
            $subtotal = round($total / (1 + $igvRate / 100), 2);

            $purchase = Purchase::create([
                'branch_id' => $user->branch_id,
                'user_id' => $user->id,
                'supplier_id' => $data['supplier_id'] ?? null,
                'document_type' => $data['document_type'] ?? null,
                'document_number' => $data['document_number'] ?? null,
                'purchase_date' => $data['purchase_date'],
                'subtotal' => $subtotal,
                'igv_amount' => round($total - $subtotal, 2),
                'total' => $total,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($lines as $line) {
                $purchase->items()->create([
                    'product_id' => $line['product_id'],
                    'quantity' => $line['quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'total' => $line['total'],
                ]);

                $product = Product::findOrFail($line['product_id']);
                $this->inventory->increase(
                    $product, $user->branch_id, (float) $line['quantity'], 'purchase',
                    $user->id, (float) $line['unit_cost'], $purchase,
                );
                $product->update(['cost_price' => $line['unit_cost']]);
            }

            return $purchase->load('items.product', 'supplier');
        });
    }

    /** Anula la compra y revierte el stock (falla si ya se vendió parte). */
    public function void(Purchase $purchase, User $user): Purchase
    {
        return DB::transaction(function () use ($purchase, $user) {
            // Se relee con bloqueo para que un doble clic no descuente el stock dos veces
            $purchase = Purchase::whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
            if ($purchase->status === 'voided') {
                throw new RuntimeException('La compra ya está anulada.');
            }

            foreach ($purchase->items()->with('product')->get() as $item) {
                $this->inventory->decrease(
                    $item->product, $purchase->branch_id, (float) $item->quantity,
                    'adjustment_out', $user->id, (float) $item->unit_cost, $purchase,
                    "Anulación de compra #{$purchase->id}",
                );
            }
            $purchase->update(['status' => 'voided']);

            return $purchase;
        });
    }
}
