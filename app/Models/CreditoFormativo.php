<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
/**
 * Crédito de formación de una empresa en un año.
 *
 * importe_total es el crédito vigente, el que usa toda la aplicación: el que muestra FUNDAE
 * (credito_fundae) si se ha indicado y, si no, el calculado (importe_calculado). Lo fija
 * CreditoFormativoService al guardar; no se escribe a mano.
 */
class CreditoFormativo extends Model
{
    protected $table = 'credito_formativo';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'empresa_id',
        'año',
        'importe_total',
        'importe_consumido',
        'cuota_fp_anterior',      // lo cotizado por formación profesional el año anterior
        'plantilla_media',
        'nueva_creacion',         // SI/NO: empresa creada en el año
        'nuevas_incorporaciones', // trabajadores nuevos (empresa o centro de nueva creación)
        'importe_calculado',
        'credito_fundae',         // el que muestra la aplicación de FUNDAE
        'persona_id',
    ];

    protected $casts = [
        'importe_total'          => 'decimal:2',
        'importe_consumido'      => 'decimal:2',
        'cuota_fp_anterior'      => 'decimal:2',
        'plantilla_media'        => 'decimal:2',
        'nuevas_incorporaciones' => 'integer',
        'importe_calculado'      => 'decimal:2',
        'credito_fundae'         => 'decimal:2',
    ];

    public function empresa()
    {
        return $this->belongsTo(Empresa::class, 'empresa_id', 'id');
    }

    // El crédito vigente viene de FUNDAE (y no solo del cálculo)
    public function confirmadoPorFundae(): bool
    {
        return $this->credito_fundae !== null;
    }
    public function coordinador(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }
}
