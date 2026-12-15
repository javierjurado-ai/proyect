<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * Como el cast 'encrypted' de Laravel, pero sin tumbar la página si el valor no se puede descifrar.
 *
 * Pasa cuando el dato se cifró con otro APP_KEY (otra copia de la BD, una clave regenerada...).
 * En ese caso devuelve null y lo apunta en el log. Para saber si hay un valor guardado que no se
 * puede leer, usar CifradoTolerante::ilegible($modelo, 'campo').
 *
 * Si se cambia el APP_KEY a propósito, poner el antiguo en APP_PREVIOUS_KEYS del .env:
 * así los datos viejos se siguen leyendo.
 */
class CifradoTolerante implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            Log::warning('No se puede descifrar un campo (¿otro APP_KEY?)', [
                'modelo' => $model::class,
                'id'     => $model->getKey(),
                'campo'  => $key,
            ]);

            return null;
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null || $value === '' ? null : Crypt::encryptString((string) $value);
    }

    // Hay algo guardado en el campo, pero no se puede descifrar
    public static function ilegible(Model $model, string $campo): bool
    {
        $guardado = $model->getRawOriginal($campo);

        if ($guardado === null || $guardado === '') {
            return false;
        }

        try {
            Crypt::decryptString($guardado);

            return false;
        } catch (DecryptException) {
            return true;
        }
    }
}
