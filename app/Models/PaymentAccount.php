<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Yape, Plin o cuenta de banco donde el negocio recibe pagos. */
class PaymentAccount extends Model
{
    public const USES = ['both' => 'Adelanto y saldo', 'advance' => 'Solo adelanto', 'balance' => 'Solo saldo'];
    public const METHODS = ['yape' => 'Yape', 'plin' => 'Plin', 'transfer' => 'Cuenta de banco'];

    protected $fillable = ['company_id', 'method', 'label', 'number', 'cci', 'holder', 'use_for', 'is_active', 'updated_by'];

    protected $casts = ['is_active' => 'boolean'];

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getNameAttribute(): string
    {
        return $this->label ?: self::METHODS[$this->method];
    }

    /** Para elegirla al registrar un pago: «Yape 970316724» o «Cuenta BCP Soles …3045». */
    public function getShortAttribute(): string
    {
        return $this->name.' '.($this->method === 'transfer' ? '…'.substr($this->number, -4) : $this->number);
    }

    /**
     * Opciones de «¿por dónde pagó?»: efectivo, cada cuenta registrada y los medios que no tienen cuenta.
     *
     * @return array<int,array{value:string,method:string,label:string}>
     */
    public static function options(int $companyId): array
    {
        $accounts = self::where('company_id', $companyId)->where('is_active', true)->orderBy('id')->get();
        $with = $accounts->pluck('method')->unique()->all();

        return [
            ['value' => 'cash', 'method' => 'cash', 'label' => 'Efectivo'],
            ...$accounts->map(fn (self $a) => ['value' => "acc:{$a->id}", 'method' => $a->method, 'label' => $a->short])->all(),
            ...collect(OrderPayment::METHODS)->except(['cash', ...$with])->map(fn ($label, $m) => ['value' => $m, 'method' => $m, 'label' => $label])->values()->all(),
        ];
    }

    /** La opción que se propone: la primera cuenta que sirve para ese pago. */
    public static function defaultOption(int $companyId, string $use): string
    {
        $id = self::where('company_id', $companyId)->where('is_active', true)->whereIn('use_for', [$use, 'both'])->orderBy('id')->value('id');

        return $id ? "acc:{$id}" : (self::where('company_id', $companyId)->where('is_active', true)->where('method', 'yape')->exists() ? 'cash' : 'yape');
    }

    /** Separa lo elegido en medio y cuenta: «acc:3» → [yape, 3]; «cash» → [cash, null]. @return array{0:mixed,1:?int} */
    public static function split(mixed $value, int $companyId): array
    {
        if (! is_string($value) || ! preg_match('/^acc:(\d+)$/', $value, $m)) {
            return [$value, null];
        }
        $account = self::where('company_id', $companyId)->find((int) $m[1]);

        return $account ? [$account->method, $account->id] : ['desconocida', null]; // no pasa la validación del medio
    }
}
