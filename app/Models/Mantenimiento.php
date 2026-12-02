<?php

namespace App\Models;

use App\Models\Enums\TipoMantenimiento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Parte de mantenimiento de una unidad con nº de serie. Abierto (fecha_fin NULL) = unidad EN_REPARACION.
class Mantenimiento extends Model
{
    protected $table = 'mantenimiento';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'articulo_serie_id',
        'tipo',
        'descripcion',
        'fecha_inicio',
        'fecha_prevista',
        'fecha_fin',
        'resultado',
        'coste',
        'proveedor_id',
        'incidencia_id',
        'persona_id',
        'cerrado_por',
    ];

    protected $casts = [
        'tipo'           => TipoMantenimiento::class,
        'fecha_inicio'   => 'date',
        'fecha_prevista' => 'date',
        'fecha_fin'      => 'date',
        'coste'          => 'decimal:2',
    ];

    public function unidad(): BelongsTo
    {
        return $this->belongsTo(ArticuloSerie::class, 'articulo_serie_id', 'id');
    }

    // Taller o servicio técnico externo
    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'proveedor_id', 'id');
    }

    public function incidencia(): BelongsTo
    {
        return $this->belongsTo(Incidencia::class, 'incidencia_id', 'id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }

    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'cerrado_por', 'id');
    }

    public function estaAbierto(): bool
    {
        return $this->fecha_fin === null;
    }

    public function vaRetrasado(): bool
    {
        return $this->estaAbierto() && $this->fecha_prevista && $this->fecha_prevista->lt(today());
    }
}
