<?php

namespace App\Rules;

use App\Domain\Customers\Enums\IdentityDocumentType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Número de documento válido según su tipo (DNI 8 dígitos, RUC con dígito
 * verificador, etc.).
 */
class IdentityDocumentNumber implements ValidationRule
{
    public function __construct(private readonly ?IdentityDocumentType $type) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->type === null) {
            return; // El tipo inválido ya lo informa su propia regla.
        }

        if (! is_string($value) || ! $this->type->isValidNumber($value)) {
            $fail("El número de {$this->type->label()} no es válido ({$this->type->formatHint()}).");
        }
    }
}
