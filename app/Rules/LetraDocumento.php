<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** La letra del DNI o NIE tiene que ser la que le toca: resto de dividir el número entre 23 */
class LetraDocumento implements ValidationRule
{
    private const LETRAS = 'TRWAGMYFPDXBNJZSQVHLCKE';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Si el formato está mal ya avisa la regla regex
        if (! is_string($value) || ! preg_match('/^[XYZ\d]\d{7}[A-Z]$/', $value)) {
            return;
        }

        // En el NIE, X/Y/Z cuentan como 0/1/2
        $numero = (int) strtr(substr($value, 0, 8), 'XYZ', '012');

        if (self::LETRAS[$numero % 23] !== $value[8]) {
            $fail("La letra del {$attribute} no es correcta.");
        }
    }
}
