<?php

namespace App\Services;

use App\Enums\DocumentType;
use App\Enums\SunatStatus;
use App\Exceptions\SaleException;
use App\Jobs\SendSaleToSunat;
use App\Models\Customer;
use App\Models\DocumentSeries;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaleService
{
    /** Desde este monto SUNAT exige identificar al comprador en boletas. */
    private const BOLETA_ID_THRESHOLD = 700.00;

    public function __construct(
        private InventoryService $inventory,
        private CashService $cash,
    ) {}

    /**
     * @param array{document_type:string,customer_id?:int|null,notes?:string|null,items:array<int,array{product_id:int,quantity:float|int|string}>,payments:array<int,array{method:string,amount:float|int|string,reference?:string|null}>} $data
     */
    public function create(array $data, User $user): Sale
    {
        $sale = DB::transaction(function () use ($data, $user) {
            $session = $this->cash->currentFor($user)
                ?? throw new SaleException('Debes abrir la caja antes de vender.');

            $type = DocumentType::from($data['document_type']);
            $customer = $this->resolveCustomer($data['customer_id'] ?? null);
            $igvRate = (float) ($user->branch->company->igv_rate ?? 18);

            $calc = $this->calculate($data['items'], $igvRate);
            $this->assertDocumentRules($type, $customer, $calc['total']);
            $pay = $this->normalizePayments($data['payments'], $calc['total']);
            $payments = $pay['payments'];

            $series = DocumentSeries::where('branch_id', $user->branch_id)
                ->where('document_type', $type->value)
                ->where('is_active', true)
                ->first() ?? throw new SaleException("No hay una serie activa para {$type->label()}.");

            $number = $series->nextNumber();

            $sale = Sale::create([
                'branch_id' => $user->branch_id,
                'user_id' => $user->id,
                'customer_id' => $customer->id,
                'cash_session_id' => $session->id,
                'document_type' => $type,
                'series' => $series->series,
                'number' => $number,
                'issue_date' => now()->toDateString(),
                'issue_time' => now()->toTimeString(),
                'taxable_amount' => $calc['taxable'],
                'exonerated_amount' => $calc['exonerated'],
                'unaffected_amount' => $calc['unaffected'],
                'igv_amount' => $calc['igv'],
                'total' => $calc['total'],
                'paid_amount' => $calc['total'],
                'received_amount' => $pay['received'],
                'change_amount' => $pay['change'],
                'notes' => $data['notes'] ?? null,
                'sunat_status' => $type->requiresSunat() ? SunatStatus::Pending : SunatStatus::NotApplicable,
            ]);

            foreach ($calc['lines'] as $line) {
                /** @var Product $product */
                $product = $line['product'];
                unset($line['product']);

                $sale->items()->create($line);

                if ($product->track_stock) {
                    $this->inventory->decrease(
                        $product, $user->branch_id, (float) $line['quantity'], 'sale',
                        $user->id, (float) $product->cost_price, $sale,
                    );
                }
            }

            foreach ($payments as $payment) {
                $sale->payments()->create($payment);
            }

            return $sale->load('items', 'payments', 'customer');
        });

        if ($sale->document_type->requiresSunat()) {
            SendSaleToSunat::dispatch($sale->id);
        }

        return $sale;
    }

    /** Anula una venta. Los comprobantes ya aceptados por SUNAT requieren baja o nota de crédito (fase 4). */
    public function void(Sale $sale, User $user, string $reason): Sale
    {
        if ($sale->status === 'voided') {
            throw new SaleException('La venta ya está anulada.');
        }
        if ($sale->sunat_status === SunatStatus::Accepted) {
            throw new SaleException('Este comprobante ya fue aceptado por SUNAT: debe anularse mediante una solicitud de baja ante SUNAT.');
        }
        if ($sale->sunat_status === SunatStatus::Pending && $sale->send_attempts > 0) {
            throw new SaleException('El comprobante está en proceso de envío a SUNAT; espera su resultado antes de anular.');
        }

        return $this->applyVoid($sale, $user->id, $reason);
    }

    /** Devuelve el stock y marca la venta como anulada (sin validaciones SUNAT). */
    public function applyVoid(Sale $sale, ?int $userId, string $reason): Sale
    {
        return DB::transaction(function () use ($sale, $userId, $reason) {
            foreach ($sale->items()->with('product')->get() as $item) {
                if ($item->product && $item->product->track_stock) {
                    $this->inventory->increase(
                        $item->product, $sale->branch_id, (float) $item->quantity, 'sale_void',
                        $userId, (float) $item->unit_cost, $sale, "Anulación {$sale->full_number}",
                    );
                }
            }
            $sale->update(['status' => 'voided', 'voided_at' => now(), 'void_reason' => $reason]);

            return $sale;
        });
    }

    private function resolveCustomer(?int $id): Customer
    {
        if ($id) {
            return Customer::findOrFail($id);
        }

        return Customer::firstOrCreate(
            ['doc_type' => '0', 'doc_number' => null],
            ['name' => 'CLIENTES VARIOS'],
        );
    }

    /** @return array{lines:array<int,array<string,mixed>>,taxable:float,exonerated:float,unaffected:float,igv:float,total:float} */
    private function calculate(array $items, float $igvRate): array
    {
        $products = Product::active()
            ->whereIn('id', collect($items)->pluck('product_id')->unique())
            ->get()->keyBy('id');

        $factor = 1 + $igvRate / 100;
        $taxable = $exonerated = $unaffected = $igvTotal = 0.0;
        $lines = [];

        foreach ($items as $row) {
            $product = $products[$row['product_id']]
                ?? throw new SaleException('Un producto del carrito ya no está disponible.');

            $qty = round((float) $row['quantity'], 3);

            if ($qty <= 0) {
                throw new SaleException("La cantidad de {$product->name} debe ser mayor que cero.");
            }
            if (! $product->allowsDecimalQuantity() && abs($qty - round($qty)) > 0.0001) {
                throw new SaleException("{$product->name} se vende por unidad: la cantidad debe ser un número entero.");
            }

            $unitPrice = (float) $product->sale_price; // el precio siempre sale de la BD
            $lineTotal = round($qty * $unitPrice, 2);

            if ($product->igv_affectation === '10') {
                $base = round($lineTotal / $factor, 2);
                $igv = round($lineTotal - $base, 2);
                $unitValue = round($unitPrice / $factor, 4);
                $taxable += $base;
            } else {
                $base = $lineTotal;
                $igv = 0.0;
                $unitValue = $unitPrice;
                $product->igv_affectation === '20' ? $exonerated += $base : $unaffected += $base;
            }
            $igvTotal += $igv;

            $lines[] = [
                'product' => $product,
                'product_id' => $product->id,
                'description' => $product->name,
                'unit_code' => $product->unit_code,
                'igv_affectation' => $product->igv_affectation,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'unit_value' => $unitValue,
                'unit_cost' => (float) $product->cost_price,
                'discount' => 0,
                'taxable_base' => $base,
                'igv' => $igv,
                'total' => $lineTotal,
            ];
        }

        return [
            'lines' => $lines,
            'taxable' => round($taxable, 2),
            'exonerated' => round($exonerated, 2),
            'unaffected' => round($unaffected, 2),
            'igv' => round($igvTotal, 2),
            'total' => round($taxable + $exonerated + $unaffected + $igvTotal, 2),
        ];
    }

    private function assertDocumentRules(DocumentType $type, Customer $customer, float $total): void
    {
        if ($type === DocumentType::Factura && $customer->doc_type !== '6') {
            throw new SaleException('Para emitir factura el cliente debe tener RUC.');
        }

        if ($type === DocumentType::Boleta
            && $total >= self::BOLETA_ID_THRESHOLD
            && (! in_array($customer->doc_type, ['1', '4', '7'], true) || ! $customer->doc_number)) {
            throw new SaleException('Las boletas desde S/ 700.00 requieren identificar al cliente (DNI, CE o pasaporte).');
        }
    }

    /** Valida el pago total y descuenta el vuelto del efectivo recibido. */
    /** @return array{payments:array<int,array<string,mixed>>,received:float,change:float} */
    private function normalizePayments(array $payments, float $total): array
    {
        $payments = array_map(fn ($p) => [
            'method' => $p['method'],
            'amount' => round((float) $p['amount'], 2),
            'reference' => $p['reference'] ?? null,
        ], $payments);

        $paid = round(array_sum(array_column($payments, 'amount')), 2);
        if ($paid < $total) {
            throw new SaleException(sprintf('Pago insuficiente: faltan S/ %.2f.', $total - $paid));
        }

        $change = round($paid - $total, 2);
        $totalChange = $change; // vuelto entregado (se conserva para el comprobante)
        if ($change > 0) {
            foreach ($payments as &$p) {
                if ($p['method'] === 'cash' && $p['amount'] >= $change) {
                    $p['amount'] = round($p['amount'] - $change, 2);
                    $change = 0;
                    break;
                }
            }
            unset($p);

            if ($change > 0) {
                throw new SaleException('El vuelto solo puede darse sobre pagos en efectivo.');
            }
        }

        return [
            'payments' => array_values(array_filter($payments, fn ($p) => $p['amount'] > 0)),
            'received' => $paid,
            'change' => $totalChange,
        ];
    }
}