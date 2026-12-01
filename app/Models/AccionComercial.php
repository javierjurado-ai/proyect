<?php

namespace App\Models;

use App\Models\Enums\TipoAccionComercial;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Llamada, visita, correo... con un cliente, y la próxima acción prevista (agenda)
class AccionComercial extends Model
{
    protected $table = 'accion_comercial';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'empresa_id', 'persona_id', 'contacto_id', 'tipo', 'fecha', 'resumen',
        'proxima_fecha', 'proxima_accion', 'proxima_hecha_at',
    ];

    protected $casts = [
        'tipo'             => TipoAccionComercial::class,
        'fecha'            => 'datetime',
        'proxima_fecha'    => 'date',
        'proxima_hecha_at' => 'datetime',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id', 'id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }

    public function contacto(): BelongsTo
    {
        return $this->belongsTo(EmpresaContacto::class, 'contacto_id', 'id');
    }

    // Tiene una próxima acción sin hacer
    public function pendiente(): bool
    {
        return $this->proxima_fecha !== null && $this->proxima_hecha_at === null;
    }
}
