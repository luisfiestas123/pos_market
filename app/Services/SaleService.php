<?php

namespace App\Services;

use App\Enums\DocumentType;
use App\Enums\SunatStatus;
use App\Enums\UserRole;
use App\Exceptions\SaleException;
use App\Jobs\SendSaleToSunat;
use App\Models\Customer;
use App\Models\CashSession;
use App\Models\DocumentSeries;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
            $session = $this->cash->lockCurrentFor($user, true)
                ?? throw new SaleException('Debes abrir la caja antes de vender.');

            $type = DocumentType::from($data['document_type']);
            $customer = $this->resolveCustomer($data['customer_id'] ?? null);
            $igvRate = (float) ($user->branch->company->igv_rate ?? 18);

            $calc = $this->calculate(
                $data['items'], $igvRate,
                $data['discount_type'] ?? null,
                isset($data['discount_value']) ? (float) $data['discount_value'] : null,
                // Sin cliente elegido la venta va al genérico: nunca lleva precio por mayor
                ! empty($data['customer_id']) && $customer->is_wholesale,
                $user->role !== UserRole::Cashier,
            );
            $this->assertDiscountAllowed($user, $calc['discount'], $calc['total']);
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
                'discount_amount' => $calc['discount'],
                'discount_type' => $calc['discount'] > 0 ? $data['discount_type'] : null,
                'discount_value' => $calc['discount'] > 0 ? round((float) $data['discount_value'], 2) : null,
                'discount_reason' => $calc['discount'] > 0 ? (filled($data['discount_reason'] ?? null) ? trim($data['discount_reason']) : null) : null,
                'igv_amount' => $calc['igv'],
                'total' => $calc['total'],
                'paid_amount' => $calc['total'],
                'received_amount' => $pay['received'],
                'change_amount' => $pay['change'],
                'notes' => $data['notes'] ?? null,
                'sunat_status' => $type->requiresSunat() ? SunatStatus::Pending : SunatStatus::NotApplicable,
            ]);

            $this->addLines($sale, $calc['lines'], $user);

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
    private function addLines(Sale $sale, array $lines, User $user): void
    {
        foreach ($lines as $line) {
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
    }

    /**
     * Entrega de un pedido: una venta con ticket interno, sin pagos propios (el dinero está en los abonos del pedido).
     * La llama OrderService dentro de su transacción, con el pedido bloqueado.
     *
     * @param  array<int,array{item:OrderItem,quantity:float}>  $lines
     */
    public function createFromOrder(Order $order, array $lines, User $user, ?CashSession $session): Sale
    {
        $calc = $this->calculate(
            array_map(fn ($l) => ['product_id' => $l['item']->product_id, 'quantity' => $l['quantity'], 'unit_price' => (float) $l['item']->unit_price], $lines),
            (float) ($user->branch->company->igv_rate ?? 18), canSetPrice: true,
        );
        // Precio y descripción son los del pedido, aunque el producto haya cambiado después
        foreach ($lines as $i => $l) {
            $calc['lines'][$i] = [
                'description' => mb_strimwidth($l['item']->fullDescription(), 0, 250, '…'), 'extras' => $l['item']->extras, 'price_type' => $l['item']->price_type,
                'list_price' => $l['item']->list_price, 'order_item_id' => $l['item']->id,
            ] + $calc['lines'][$i];
        }

        $series = DocumentSeries::where('branch_id', $order->branch_id)->where('document_type', DocumentType::Ticket->value)
            ->where('is_active', true)->first() ?? throw new SaleException('No hay una serie activa para Ticket de venta.');

        $sale = Sale::create([
            'branch_id' => $order->branch_id, 'user_id' => $user->id, 'customer_id' => $order->customer_id,
            'cash_session_id' => $session?->id, 'order_id' => $order->id,
            'document_type' => DocumentType::Ticket, 'series' => $series->series, 'number' => $series->nextNumber(),
            'issue_date' => now()->toDateString(), 'issue_time' => now()->toTimeString(),
            'taxable_amount' => $calc['taxable'], 'exonerated_amount' => $calc['exonerated'], 'unaffected_amount' => $calc['unaffected'],
            'igv_amount' => $calc['igv'], 'total' => $calc['total'],
            'payment_condition' => 'credit', 'paid_amount' => 0, 'received_amount' => 0, 'change_amount' => 0,
            'notes' => "Entrega del pedido {$order->number}", 'sunat_status' => SunatStatus::NotApplicable,
        ]);
        $this->addLines($sale, $calc['lines'], $user);

        return $sale;
    }

    /** Al anular una entrega, sus productos vuelven a quedar pendientes en el pedido. */
    private function revertDelivery(Sale $sale): void
    {
        $order = $sale->order_id ? Order::whereKey($sale->order_id)->lockForUpdate()->first() : null;
        if (! $order) {
            return;
        }
        foreach ($sale->items as $line) {
            $item = $line->order_item_id ? OrderItem::whereKey($line->order_item_id)->first() : null;
            $item?->update(['delivered_quantity' => max(0, round((float) $item->delivered_quantity - (float) $line->quantity, 3))]);
        }
        if ($order->status === 'delivered') {
            $order->update(['status' => 'ready', 'delivered_at' => null]);
        }
    }

    public function void(Sale $sale, User $user, string $reason): Sale
    {
        return DB::transaction(function () use ($sale, $user, $reason) {
            // Se relee con bloqueo: el estado pudo cambiar desde que se abrió la pantalla (doble clic, respuesta de SUNAT)
            $sale = Sale::whereKey($sale->getKey())->lockForUpdate()->firstOrFail();

            if ($sale->status === 'voided') {
                throw new SaleException('La venta ya está anulada.');
            }
            if ($sale->sunat_status === SunatStatus::Accepted) {
                throw new SaleException('Este comprobante ya fue aceptado por SUNAT: debe anularse mediante una solicitud de baja ante SUNAT.');
            }
            if ($sale->sunat_status === SunatStatus::Pending && $sale->send_attempts > 0) {
                throw new SaleException('El comprobante está en proceso de envío a SUNAT; espera su resultado antes de anular.');
            }
            // Un error de conexión no prueba que SUNAT no lo haya recibido: anularlo aquí podría dejarlo vigente allá
            if ($sale->sunat_status === SunatStatus::Error) {
                throw new SaleException('El envío a SUNAT terminó con error y SUNAT pudo haber recibido el comprobante. Reenvíalo o verifica su estado en SUNAT antes de anular.');
            }

            return $this->applyVoid($sale, $user->id, $reason, requireOpenCash: true);
        });
    }

    /**
     * Devuelve el stock, anota la salida de efectivo y marca la venta como anulada (sin validaciones SUNAT).
     * Con $requireOpenCash se rechaza si no hay caja donde anotar la devolución. Las bajas y notas que SUNAT
     * ya aceptó no se pueden rechazar: se anulan igual y el motivo lo deja indicado.
     */
    public function applyVoid(Sale $sale, ?int $userId, string $reason, bool $requireOpenCash = false): Sale
    {
        return DB::transaction(function () use ($sale, $userId, $reason, $requireOpenCash) {
            // Idempotente: baja y nota de crédito no pueden devolver el stock dos veces
            $sale = Sale::whereKey($sale->getKey())->lockForUpdate()->firstOrFail();
            if ($sale->status === 'voided') {
                return $sale;
            }

            // Antes que el stock, en el mismo orden que al vender (evita bloqueos cruzados)
            if (! $this->cash->registerVoidRefund($sale, $userId)) {
                if ($requireOpenCash) {
                    throw new SaleException('Esta venta se cobró en efectivo en una caja que ya se cerró. Abre tu caja para registrar la devolución y vuelve a anularla.');
                }
                $reason = Str::limit($reason, 200, '…').' [Efectivo devuelto sin caja abierta]';
            }

            $this->revertDelivery($sale);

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
            // Con el nombre: puede haber otros clientes sin documento (los que escriben por WhatsApp)
            ['doc_type' => '0', 'doc_number' => null, 'name' => 'CLIENTES VARIOS'],
        );
    }

    /** @return array{lines:array<int,array<string,mixed>>,taxable:float,exonerated:float,unaffected:float,igv:float,total:float,discount:float} */
    private function calculate(array $items, float $igvRate, ?string $discountType = null, ?float $discountValue = null, bool $wholesale = false, bool $canSetPrice = false): array
    {
        $products = Product::active()
            ->whereIn('id', collect($items)->pluck('product_id')->unique())
            ->get()->keyBy('id');

        $factor = 1 + $igvRate / 100;

        // 1) Importe de cada línea. El precio sale de la BD (normal o por mayor, según el cliente);
        //    solo un encargado o administrador puede fijar otro, y queda guardado cuál correspondía.
        $rows = [];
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

            $priceType = $wholesale && $product->hasWholesalePrice() ? 'wholesale' : 'normal';
            $unitPrice = (float) ($priceType === 'wholesale' ? $product->wholesale_price : $product->sale_price);
            // Un servicio no tiene precio propio: vale lo acordado en el pedido
            if ($unitPrice <= 0 && ! ($canSetPrice && isset($row['unit_price']) && $product->isService())) {
                throw new SaleException("{$product->name} no tiene precio de venta: corrígelo antes de venderlo.");
            }

            $listPrice = null;
            $special = isset($row['unit_price']) ? round((float) $row['unit_price'], 2) : null;
            if ($special !== null && abs($special - $unitPrice) >= 0.005) {
                if (! $canSetPrice) {
                    throw new SaleException('Solo un encargado o administrador puede cambiar el precio de un producto.');
                }
                if ($special <= 0) {
                    throw new SaleException("El precio de {$product->name} debe ser mayor que cero.");
                }
                [$listPrice, $unitPrice, $priceType] = [$unitPrice, $special, 'special'];
            }

            $rows[] = [
                'product' => $product, 'qty' => $qty, 'unit_price' => $unitPrice, 'gross' => round($qty * $unitPrice, 2),
                'price_type' => $priceType, 'list_price' => $listPrice,
            ];
        }

        // 2) Descuento de la venta, repartido entre las líneas
        $discount = $this->discountAmount($discountType, $discountValue, round(array_sum(array_column($rows, 'gross')), 2));
        $shares = $this->distribute($discount, array_column($rows, 'gross'));

        // 3) Base e IGV de cada línea sobre su importe ya con descuento
        $taxable = $exonerated = $unaffected = $igvTotal = 0.0;
        $lines = [];

        foreach ($rows as $i => $r) {
            $product = $r['product'];
            $unitPrice = $r['unit_price'];
            $lineDiscount = $shares[$i];                       // con IGV incluido
            $lineTotal = round($r['gross'] - $lineDiscount, 2); // lo que paga el cliente por la línea

            if ($product->igv_affectation === '10') {
                $baseBefore = round($r['gross'] / $factor, 2);
                $base = round($lineTotal / $factor, 2);
                $igv = round($lineTotal - $base, 2);
                $unitValue = round($unitPrice / $factor, 4);
                $discountBase = round($baseBefore - $base, 2); // descuento sin IGV (el que va al XML de SUNAT)
                $taxable += $base;
            } else {
                $base = $lineTotal;
                $igv = 0.0;
                $unitValue = $unitPrice;
                $discountBase = $lineDiscount;
                $product->igv_affectation === '20' ? $exonerated += $base : $unaffected += $base;
            }
            $igvTotal += $igv;

            $lines[] = [
                'product' => $product,
                'product_id' => $product->id,
                'description' => $product->name,
                'unit_code' => $product->unit_code,
                'igv_affectation' => $product->igv_affectation,
                'quantity' => $r['qty'],
                'unit_price' => $unitPrice,
                'unit_value' => $unitValue,
                'unit_cost' => (float) $product->cost_price,
                'discount' => $discountBase,
                'taxable_base' => $base,
                'igv' => $igv,
                'total' => $lineTotal,
                'price_type' => $r['price_type'],
                'list_price' => $r['list_price'],
            ];
        }

        return [
            'lines' => $lines,
            'taxable' => round($taxable, 2),
            'exonerated' => round($exonerated, 2),
            'unaffected' => round($unaffected, 2),
            'igv' => round($igvTotal, 2),
            'total' => round($taxable + $exonerated + $unaffected + $igvTotal, 2),
            'discount' => $discount,
        ];
    }

    /** Importe del descuento (con IGV incluido). 0 si no hay. Debe ser menor al total de la venta. */
    private function discountAmount(?string $type, ?float $value, float $gross): float
    {
        if ($type === null || $value === null || $value <= 0) {
            return 0.0;
        }

        $amount = match ($type) {
            'amount' => round($value, 2),
            'percent' => $value < 100
                ? round($gross * $value / 100, 2)
                : throw new SaleException('El descuento en porcentaje debe ser menor a 100%.'),
            default => throw new SaleException('Tipo de descuento no válido.'),
        };

        if ($amount <= 0) {
            return 0.0;
        }
        if ($amount >= $gross) {
            throw new SaleException(sprintf('El descuento (S/ %.2f) debe ser menor al total de la venta (S/ %.2f).', $amount, $gross));
        }

        return $amount;
    }

    /**
     * Reparte el descuento entre las líneas en proporción a su importe, en centavos exactos
     * (método del mayor resto): la suma siempre es igual al descuento y ninguna línea queda en negativo.
     *
     * @param  array<int,float>  $grosses
     * @return array<int,float>
     */
    private function distribute(float $discount, array $grosses): array
    {
        if ($discount <= 0) {
            return array_fill(0, count($grosses), 0.0);
        }

        $cents = array_map(fn ($g) => (int) round($g * 100), $grosses);
        $totalCents = array_sum($cents);
        $discountCents = (int) round($discount * 100);

        $base = $remainders = [];
        foreach ($cents as $i => $c) {
            $exact = $discountCents * $c / $totalCents;
            $base[$i] = (int) floor($exact);
            $remainders[$i] = $exact - $base[$i];
        }

        $left = $discountCents - array_sum($base);
        arsort($remainders);
        foreach (array_keys($remainders) as $i) {
            if ($left <= 0) {
                break;
            }
            $base[$i]++;
            $left--;
        }

        ksort($base);

        return array_map(fn ($c) => $c / 100, $base);
    }

    /** Tope de descuento del cajero (CASHIER_MAX_DISCOUNT_PERCENT). */
    private function assertDiscountAllowed(User $user, float $discount, float $total): void
    {
        $limit = config('casamarket.cashier_max_discount_percent');

        if ($discount <= 0 || blank($limit) || $user->role !== UserRole::Cashier) {
            return;
        }

        $max = round(($total + $discount) * (float) $limit / 100, 2);
        if ($discount > $max) {
            throw new SaleException(sprintf('El descuento supera el máximo para cajeros (%s%%: S/ %.2f en esta venta). Pide a un encargado que registre la venta.', (float) $limit, $max));
        }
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