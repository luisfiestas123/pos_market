<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

/** Cotización o pedido para el cliente. Si hay imágenes de marca en resources/brand/order, usa esa presentación a color. */
class OrderPdf
{
    public function make(Order $order): \Barryvdh\DomPDF\PDF
    {
        $order->load('customer', 'items.product.fitments', 'branch.company', 'payments');

        return ($images = $this->images()) === null
            ? Pdf::loadView('orders.pdf', ['order' => $order, 'company' => $order->branch->company])->setPaper('a4')
            : Pdf::loadView('orders.pdf-brand', $this->data($order) + ['images' => $images])->setPaper('a4');
    }

    /** @return array<string,string>|null */
    private function images(): ?array
    {
        $images = [];
        foreach (['page', 'head', 'clock', 'notes'] as $name) {
            $file = base_path(config('casamarket.order_brand_path')."/{$name}.jpg");
            if (! is_file($file)) {
                return null;
            }
            $images[$name] = 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($file));
        }

        return $images;
    }

    public function data(Order $order): array
    {
        $company = $order->branch->company;
        $payments = $order->status === 'quote' ? collect() : $order->payments->whereNull('voided_at');
        $bike = $order->bike ? $order->bike.($order->bike_plate ? " · {$order->bike_plate}" : '') : null;

        return [
            'title' => ($order->status === 'quote' ? 'PRESUPUESTO' : 'PEDIDO').' N° '.sprintf('%06d', $order->id),
            'company' => $company->trade_name ?: $company->legal_name,
            'contact' => implode(' · ', array_filter([$company->address, $company->phone ? "Tel. {$company->phone}" : null])),
            'client' => Str::limit($order->customer->name, 34).($order->customer->phone ? " · {$order->customer->phone}" : ''),
            // La moto que deja el cliente; si no deja ninguna, la moto para la que son las piezas
            'moto' => Str::limit($bike ?? $order->items->map(fn ($i) => $i->product?->motorcycleLine())->filter()->unique()->implode(' / '), 46) ?: null,
            'date' => $order->created_at->locale('es')->translatedFormat('j \d\e F \d\e Y'),
            'delivery' => $order->promised_date?->locale('es')->translatedFormat('l j \d\e F \d\e Y'),
            'lines' => $this->lines($order),
            'total' => (float) $order->total,
            'payments' => $payments->map(fn ($p) => ['label' => 'Pagado el '.$p->created_at->format('d/m/Y').' · '.OrderPayment::METHODS[$p->method->value], 'amount' => (float) $p->amount])->values()->all(),
            'balance' => $order->status === 'quote' ? null : $order->balance(),
            'due' => $order->balance() > 0 ? $order->payment_due_date?->format('d/m/Y') : null,
            'remarks' => array_values(array_filter([
                ...preg_split('/\R+/', trim((string) $order->notes)),
                $order->bike_arrived_on ? 'Moto recibida en el taller el '.$order->bike_arrived_on->format('d/m/Y').'.' : null,
                $order->bike_notes ? 'Cómo llegó la moto: '.preg_replace('/\R+/', ' ', $order->bike_notes) : null,
                $order->ship_to ? "Enviar a: {$order->ship_to}" : null,
                config('casamarket.order_terms'),
            ], 'filled')),
            'sign' => $order->bike_arrived_on !== null,
            'cancelled' => $order->status === 'cancelled',
        ];
    }

    /** Una fila por pieza y otra por cada trabajo, como el presupuesto que usa el taller. La suma es el total del pedido. */
    private function lines(Order $order): array
    {
        $many = $order->items->count() > 1;
        $row = fn (float $qty, string $text, float $price, ?string $note) => [
            'text' => $qty == 1.0 ? $text : ($qty + 0)." {$text}".($price > 0 ? ' ('.number_format($price, 2).' c/u)' : ''),
            'note' => $note, 'amount' => round($qty * $price, 2),
        ];

        return $order->items->flatMap(function (OrderItem $i) use ($row, $many) {
            $qty = (float) $i->quantity;
            $service = (bool) $i->product?->isService();
            $rows = $service ? [] : [$row($qty, $i->description, $i->basePrice(), $i->notes)];
            foreach ($i->extras ?? [] as $x) {
                $rows[] = $row($qty, $x['name'].(filled($x['detail'] ?? null) ? ": {$x['detail']}" : ''), (float) $x['price'], $many && ! $service ? "Para: {$i->description}" : null);
            }

            return $rows;
        })->values()->all();
    }
}
