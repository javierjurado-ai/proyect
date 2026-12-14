<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** IBAN sin espacios y en mayúsculas: formato, longitud (24 en España) y dígitos de control (resto 1 al dividir entre 97) */
class Iban implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // País + 2 dígitos de control + cuenta; entre 15 y 34 caracteres según el país
        if (! is_string($value) || ! preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/D', $value)) {
            $fail('El IBAN no es válido: debe empezar por el país y dos números, por ejemplo ES91 2100 0418 4502 0005 1332.');

            return;
        }

        if (str_starts_with($value, 'ES') && ! preg_match('/^ES\d{22}$/D', $value)) {
            $fail('El IBAN español debe tener ES y 22 números.');

            return;
        }

        if ($this->resto($value) !== 1) {
            $fail('El IBAN no es correcto: revisa los números.');
        }
    }

    /** Resto entre 97, con los 4 primeros caracteres al final y las letras como números (A=10 ... Z=35) */
    private function resto(string $iban): int
    {
        $resto = 0;

        foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $caracter) {
            $valor = ctype_digit($caracter) ? (int) $caracter : ord($caracter) - 55;
            $resto = ($resto * ($valor > 9 ? 100 : 10) + $valor) % 97;
        }

        return $resto;
    }
}
