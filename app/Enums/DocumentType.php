<?php

namespace App\Enums;

enum DocumentType: string
{
    case Ticket = 'ticket';
    case Boleta = 'boleta';
    case Factura = 'factura';
    case NotaCredito = 'nota_credito';
    case NotaDebito = 'nota_debito';

    /** Catálogo 01 SUNAT (null = no se envía a SUNAT). */
    public function sunatCode(): ?string
    {
        return match ($this) {
            self::Factura => '01',
            self::Boleta => '03',
            self::NotaCredito => '07',
            self::NotaDebito => '08',
            self::Ticket => null,
        };
    }

    public function requiresSunat(): bool
    {
        return $this->sunatCode() !== null;
    }

    public function label(): string
    {
        return match ($this) {
            self::Ticket => 'Ticket de venta',
            self::Boleta => 'Boleta de venta electrónica',
            self::Factura => 'Factura electrónica',
            self::NotaCredito => 'Nota de crédito',
            self::NotaDebito => 'Nota de débito',
        };
    }
}
