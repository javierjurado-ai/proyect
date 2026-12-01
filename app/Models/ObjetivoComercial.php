<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Objetivo anual de venta (presupuestos aceptados) de un comercial
class ObjetivoComercial extends Model
{
    protected $table = 'objetivo_comercial';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = ['persona_id', 'anio', 'importe'];

    protected $casts = ['anio' => 'integer', 'importe' => 'decimal:2'];

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }
}
