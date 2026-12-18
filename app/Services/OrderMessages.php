<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentAccount;
use Illuminate\Support\Collection;

/**
 * Mensajes de WhatsApp de un pedido. Los textos se editan en Ajustes → Cobros y mensajes.
 * Si un dato no existe (por ejemplo, no hay adelanto acordado), la línea que lo lleva no se envía.
 */
class OrderMessages
{
    public const LABELS = [
        'order' => 'Cotización o pedido', 'payment' => 'Métodos de pago', 'shipping' => 'Pedir datos de envío',
        'ready' => 'Está listo, falta el saldo', 'sent' => 'Ya fue enviado', 'debt' => 'Recordar deuda',
    ];

    public const PLACEHOLDERS = [
        '{nombre}' => 'Primer nombre del cliente', '{numero}' => 'Número del pedido', '{documento}' => '«aquí tienes la cotización» o «este es tu pedido»',
        '{detalle}' => 'Piezas y trabajos con su precio', '{total}' => 'Total del pedido', '{adelanto}' => 'Adelanto acordado que falta pagar, con su porcentaje',
        '{saldo_entrega}' => 'Lo que quedará por pagar después del adelanto', '{pagado}' => 'Lo que ya pagó', '{saldo}' => 'Lo que falta pagar hoy',
        '{entrega}' => 'Fecha de entrega', '{limite}' => 'Fecha límite de pago', '{cuentas_adelanto}' => 'Cuentas para el adelanto', '{cuentas_saldo}' => 'Cuentas para el saldo',
        '{destino}' => 'Ciudad y agencia', '{clave}' => 'Guía o clave de recojo',
    ];

    public const DEFAULTS = [
        'order' => "Hola {nombre}, {documento} {numero}:\n{detalle}\n\n*Total: {total}*\nAdelanto para separar: {adelanto}\nPagado: {pagado}\nSaldo: {saldo}\nEntrega: {entrega}",
        'payment' => "*MÉTODOS DE PAGO*\nPedido {numero}\n*Separas con {adelanto}*\nUna vez terminado el producto se envía foto o video y cancelas el saldo de {saldo_entrega} para realizar el envío.\n\n{cuentas_adelanto}\n\nAdjuntar la captura del pago 👇",
        'shipping' => "Hola {nombre}, para enviar tu pedido {numero} completa estos datos:\n\n✅ Nombre y apellidos completos:\n✅ DNI:\n✅ Celular:\n✅ Agencia de envío:\n✅ Departamento y dirección exacta:\n\n🟥 Verificar que los datos de envío sean los correctos para evitar cualquier inconveniente",
        'ready' => "Hola {nombre}, tu pedido {numero} ya está listo 🏍️\n{detalle}\n\n*Saldo por cancelar: {saldo}*\n\n{cuentas_saldo}\n\nAdjuntar la captura del pago de {saldo} 👇",
        'sent' => "Hola {nombre}, tu pedido {numero} ya fue enviado 📦\nDestino: {destino}\nGuía o clave: {clave}\n\nAvísanos cuando lo recibas. ¡Gracias por tu compra!",
        'debt' => "Hola {nombre}, te recuerdo el saldo pendiente de {saldo} del pedido {numero}.\nFecha límite: {limite}\n\n{cuentas_saldo}",
    ];

    /** @return array<string,string> */
    public function templates(Company $company): array
    {
        return array_merge(self::DEFAULTS, array_filter(array_intersect_key($company->order_messages ?? [], self::DEFAULTS)));
    }

    /** @param ?PaymentAccount $only la cuenta elegida para este mensaje; sin ella salen todas las que sirven para ese pago */
    public function text(Order $order, string $key, ?PaymentAccount $only = null): string
    {
        $values = $this->values($order, $only);
        $lines = [];
        foreach (preg_split('/\R/', $this->templates($order->branch->company)[$key]) as $line) {
            preg_match_all('/\{[a-z_]+\}/', $line, $used);
            foreach ($used[0] as $name) {
                if (($values[$name] ?? null) === '') {
                    continue 2; // falta ese dato: la línea no se envía
                }
            }
            $lines[] = strtr($line, $values);
        }

        return trim(preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)));
    }

    /** Abre WhatsApp con el mensaje escrito; la persona lo revisa y lo envía. */
    public function url(Order $order, string $key, ?PaymentAccount $only = null): string
    {
        return $this->link($order->customer->phone, $this->text($order, $key, $only));
    }

    public function link(?string $phone, string $text): string
    {
        $phone = preg_replace('/\D/', '', (string) $phone);
        if (strlen($phone) === 9) {
            $phone = '51'.$phone; // celular de Perú sin código de país
        }

        return 'https://wa.me/'.(strlen($phone) >= 10 ? $phone : '').'?text='.rawurlencode($text);
    }

    /**
     * Cuentas entre las que hay que elegir antes de enviar: primero las registradas para ese pago.
     * Vacío si el mensaje no lleva cuentas o si solo hay una.
     *
     * @return array<int,array{label:string,holder:string,fits:bool,url:string}>
     */
    public function choices(Order $order, string $key): array
    {
        $template = $this->templates($order->branch->company)[$key];
        $use = match (true) {
            str_contains($template, '{cuentas_adelanto}') => 'advance',
            str_contains($template, '{cuentas_saldo}') && $order->balance() > 0 => 'balance',
            default => null,
        };
        $accounts = $use ? $this->active($order) : collect();

        return $accounts->count() < 2 ? [] : $accounts
            ->sortBy(fn (PaymentAccount $a) => in_array($a->use_for, [$use, 'both'], true) ? 0 : 1)->values()
            ->map(fn (PaymentAccount $a) => ['label' => $a->short, 'holder' => $a->holder, 'fits' => in_array($a->use_for, [$use, 'both'], true), 'url' => $this->url($order, $key, $a)])->all();
    }

    /** Mensajes útiles según cómo va el pedido; «main» es el que toca ahora. @return array<int,array{key:string,label:string,url:string,main:bool,choices:array}> */
    public function menu(Order $order): array
    {
        $open = $order->status === 'quote' || $order->isActive();
        $pending = $order->advancePending();
        $show = array_keys(array_filter([
            'order' => $open,
            'payment' => $open && ($pending > 0 || (float) $order->paid_amount <= 0),
            'shipping' => $open,
            'ready' => $order->isActive(),
            'sent' => filled($order->ship_to) && in_array($order->status, ['ready', 'delivered'], true),
            'debt' => $order->isDebt(),
        ]));
        $main = match (true) {
            $order->isDebt() => 'debt',
            $order->status === 'ready' => 'ready',
            $order->status === 'delivered' => 'sent',
            $pending > 0 => 'payment',
            default => 'order',
        };

        return array_map(fn ($key) => ['key' => $key, 'label' => self::LABELS[$key], 'url' => $this->url($order, $key), 'main' => $key === $main, 'choices' => $this->choices($order, $key)], $show);
    }

    /** @return array<string,string> */
    private function values(Order $order, ?PaymentAccount $only = null): array
    {
        $money = fn (float $v) => $v > 0 ? 'S/ '.number_format($v, 2) : '';
        $pending = $order->advancePending();
        $paid = (float) $order->paid_amount;
        $percent = $order->advance_percent !== null && $paid <= 0 ? ' ('.($order->advance_percent + 0).'%)' : '';

        return [
            '{nombre}' => trim(explode(' ', trim($order->customer->name))[0]),
            '{numero}' => $order->number,
            '{documento}' => $order->status === 'quote' ? 'aquí tienes la cotización' : 'este es tu pedido',
            '{detalle}' => $order->items->map(fn (OrderItem $i) => '- '.($i->quantity + 0)." x {$i->fullDescription()}: ".$money(round($i->quantity * $i->unit_price, 2)))->implode("\n"),
            '{total}' => $money((float) $order->total),
            '{adelanto}' => $pending > 0 ? $money($pending).$percent : '',
            '{saldo_entrega}' => $money(round((float) $order->total - max($paid, (float) $order->advance_agreed), 2)),
            '{pagado}' => $money($paid),
            '{saldo}' => $order->status === 'quote' ? '' : $money($order->balance()),
            '{entrega}' => $order->promised_date?->format('d/m/Y') ?? '',
            '{limite}' => $order->payment_due_date?->format('d/m/Y') ?? '',
            '{cuentas_adelanto}' => $this->accounts($order, 'advance', $only),
            '{cuentas_saldo}' => $order->balance() > 0 ? $this->accounts($order, 'balance', $only) : '',
            '{destino}' => (string) $order->ship_to,
            '{clave}' => (string) $order->ship_code,
        ];
    }

    private function active(Order $order): Collection
    {
        return PaymentAccount::where('company_id', $order->branch->company_id)->where('is_active', true)->orderBy('id')->get();
    }

    private function accounts(Order $order, string $use, ?PaymentAccount $only = null): string
    {
        $all = $only ? collect([$only]) : $this->active($order);
        $fit = $all->whereIn('use_for', [$use, 'both']);

        return ($fit->isEmpty() ? $all : $fit)->map(fn (PaymentAccount $a) => implode("\n", array_filter([
            '✅ *'.($a->method === 'transfer' ? $a->name : mb_strtoupper($a->name)).'*',
            $a->method === 'transfer' ? "Cuenta: {$a->number}" : $a->number,
            $a->cci ? "Interbancaria (CCI): {$a->cci}" : null,
            "Nombre: {$a->holder}",
        ])))->implode("\n");
    }
}
