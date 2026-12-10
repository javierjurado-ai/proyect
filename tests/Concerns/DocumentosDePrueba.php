<?php

namespace Tests\Concerns;

/** DNI, NIE y CCC válidos (o casi) para los tests */
trait DocumentosDePrueba
{
    private const LETRAS_DNI = 'TRWAGMYFPDXBNJZSQVHLCKE';

    /** DNI válido que no está en la BD (8 cifras y la letra que le toca) */
    protected function dniValido(): string
    {
        do {
            $numero = random_int(10000000, 99999999);
            $dni = $numero . self::LETRAS_DNI[$numero % 23];
        } while (\DB::table('persona')->where('DNI', $dni)->exists());

        return $dni;
    }

    /** Mismo DNI con otra letra (formato correcto, letra equivocada) */
    protected function dniConLetraMal(string $dni): string
    {
        $letra = substr($dni, -1);
        $otra = self::LETRAS_DNI[(strpos(self::LETRAS_DNI, $letra) + 1) % 23];

        return substr($dni, 0, 8) . $otra;
    }

    /** NIE válido: X/Y/Z cuentan como 0/1/2 para calcular la letra */
    protected function nieValido(): string
    {
        $inicial = ['X', 'Y', 'Z'][random_int(0, 2)];
        $numero = str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
        $letra = self::LETRAS_DNI[((int) (strpos('XYZ', $inicial) . $numero)) % 23];

        return $inicial . $numero . $letra;
    }

    /** CCC válido del régimen general: provincia (2) + número (7) + control (2) = (provincia y número) mod 97 */
    protected function cccValido(string $provincia = '28'): string
    {
        $base = $provincia . str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);

        return $base . str_pad((string) ((int) $base % 97), 2, '0', STR_PAD_LEFT);
    }
}
