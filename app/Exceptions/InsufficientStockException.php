<?php

namespace App\Exceptions;

use DomainException;

class InsufficientStockException extends DomainException
{
    public static function for(string $product, float $available, float $requested): self
    {
        return new self("Stock insuficiente de \"{$product}\": disponible {$available}, solicitado {$requested}.");
    }
}
