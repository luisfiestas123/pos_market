<?php

namespace App\Services\Assistant;

use RuntimeException;

class AiProviderException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null)
    {
        parent::__construct($message);
    }

    /** Mensaje apto para mostrar al administrador (sin datos sensibles). */
    public function friendly(): string
    {
        return match (true) {
            in_array($this->status, [401, 403], true) => 'El proveedor rechazó el token (inválido, vencido o sin permisos).',
            $this->status === 404 => 'No se encontró la URL o el modelo. Revisa la URL base y el nombre exacto del modelo.',
            $this->status === 429 => 'El proveedor indica límite de uso o saldo agotado.',
            $this->status !== null && $this->status >= 500 => 'El proveedor tuvo un error temporal. Intenta de nuevo en unos minutos.',
            default => $this->getMessage(),
        };
    }
}
