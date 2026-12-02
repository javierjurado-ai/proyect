<?php

namespace App\Models;

use App\Models\Enums\TipoIncidencia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Material dañado, incompleto o perdido en la devolución de un pedido de curso
class Incidencia extends Model
{
    protected $table = 'incidencia';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'peticiones_logistica_id',
        'peticion_producto_id',
        'movimiento_almacen_id',
        'articulo_id',
        'articulo_serie_id',
        'cantidad',
        'tipo',
        'baja',
        'descripcion',
        'importe_cargo',
        'empresa_id',
        'fecha',
        'persona_id',
        'resuelta_at',
        'resuelta_por',
    ];

    protected $casts = [
        'tipo'          => TipoIncidencia::class,
        'cantidad'      => 'integer',
        'baja'          => 'boolean',
        'importe_cargo' => 'decimal:2',
        'fecha'         => 'datetime',
        'resuelta_at'   => 'datetime',
    ];

    public function peticionLogistica(): BelongsTo
    {
        return $this->belongsTo(PeticionesLogistica::class, 'peticiones_logistica_id', 'id');
    }

    public function peticionProducto(): BelongsTo
    {
        return $this->belongsTo(PeticionProducto::class, 'peticion_producto_id', 'id');
    }

    // Devolución en la que se registró
    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoAlmacen::class, 'movimiento_almacen_id', 'id');
    }

    public function articulo(): BelongsTo
    {
        return $this->belongsTo(Articulo::class, 'articulo_id', 'id');
    }

    public function unidad(): BelongsTo
    {
        return $this->belongsTo(ArticuloSerie::class, 'articulo_serie_id', 'id');
    }

    // Empresa a la que se cobra el cargo
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id', 'id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }

    public function resueltaPor(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'resuelta_por', 'id');
    }

    // Líneas de factura que cobran el cargo
    public function lineasFactura(): HasMany
    {
        return $this->hasMany(FacturaLinea::class, 'incidencia_id', 'id');
    }

    // Unidad en reparación pendiente de volver a estar disponible
    public function estaAbierta(): bool
    {
        return $this->resuelta_at === null;
    }

    public function tieneCargo(): bool
    {
        return (float) $this->importe_cargo > 0;
    }
}
