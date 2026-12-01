<?php

namespace App\Exceptions;

use DomainException;

/** Regla de negocio incumplida al vender (caja cerrada, pago insuficiente, etc.). */
class SaleException extends DomainException {}
