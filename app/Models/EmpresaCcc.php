<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cuenta de cotización a la Seguridad Social de una empresa (una empresa puede tener varias).
 * Desde 2026 FUNDAE comprueba en la Seguridad Social que cada participante es asalariado de la
 * empresa, así que su cuenta de cotización tiene que estar dada de alta en la aplicación de FUNDAE.
 */
class EmpresaCcc extends Model
{
    protected $table = 'empresa_ccc';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'empresa_id',
        'ccc',
        'provincia',
        'alta_fundae',
        'activo',
    ];

    protected $casts = [
        'activo' => 'boolean',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id', 'id');
    }

    public function alumnos(): HasMany
    {
        return $this->hasMany(CursoAlumno::class, 'empresa_ccc_id', 'id');
    }

    public function dadaDeAlta(): bool
    {
        return $this->alta_fundae === 'SI';
    }

    // 28 1234567 89
    public function formateada(): string
    {
        $c = $this->ccc;

        return strlen($c) === 11 ? substr($c, 0, 2) . ' ' . substr($c, 2, 7) . ' ' . substr($c, 9, 2) : $c;
    }

    /**
     * Comprueba el formato de un CCC del régimen general: 11 dígitos (provincia 2 + número 7 + control 2).
     * Control = (provincia y número como un solo número) mod 97.
     * Devuelve el CCC limpio (solo dígitos) o null si no es válido.
     */
    public static function normalizar(string $ccc): ?string
    {
        $limpio = preg_replace('/\D/', '', $ccc);
        if (strlen($limpio) !== 11) {
            return null;
        }

        $base = (int) substr($limpio, 0, 9);
        $control = (int) substr($limpio, 9, 2);

        return $base % 97 === $control ? $limpio : null;
    }
}
