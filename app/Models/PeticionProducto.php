<?php

namespace App\Models;

use App\Models\Enums\AlquilerPor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PeticionProducto extends Model
{
    protected $table = 'peticion_producto';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'peticiones_logistica_id',
        'articulo_id',
        'producto',
        'cantidad',
        'cantidad_servida',
        'cantidad_devuelta',
        'cantidad_perdida',
        'precio_alquiler',
        'alquiler_por',
        'dias_alquiler',
        'importe_alquiler',
    ];

    protected $casts = [
        'cantidad'          => 'integer',
        'cantidad_servida'  => 'integer',
        'cantidad_devuelta' => 'integer',
        'cantidad_perdida'  => 'integer',
        'precio_alquiler'   => 'decimal:2',
        'alquiler_por'      => AlquilerPor::class,
        'dias_alquiler'     => 'integer',
        'importe_alquiler'  => 'decimal:2',
    ];

    // La columna 'producto' sigue siendo NOT NULL en la BD: mientras exista,
    // se copia el nombre del artículo para no tener que enviarla.
    protected static function booted(): void
    {
        static::saving(function (PeticionProducto $linea) {
            if (empty($linea->producto) && $linea->articulo_id) {
                $linea->producto = Articulo::whereKey($linea->articulo_id)->value('nombre');
            }
        });
    }

    public function peticionLogistica(): BelongsTo
    {
        return $this->belongsTo(PeticionesLogistica::class, 'peticiones_logistica_id', 'id');
    }

    public function articulo(): BelongsTo
    {
        return $this->belongsTo(Articulo::class, 'articulo_id', 'id');
    }

    // Lo que sigue fuera del almacén (lo perdido ya no cuenta): $linea->pendiente_devolucion
    public function getPendienteDevolucionAttribute(): int
    {
        return max(0, $this->cantidad_servida - $this->cantidad_devuelta - (int) $this->cantidad_perdida);
    }

    public function incidencias(): HasMany
    {
        return $this->hasMany(Incidencia::class, 'peticion_producto_id', 'id');
    }
}
