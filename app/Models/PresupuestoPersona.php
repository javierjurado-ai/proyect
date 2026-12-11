<?php

namespace App\Models;

use Faker\Provider\Person;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PresupuestoPersona extends Model
{
    protected $table = 'presupuesto_persona';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    // 'objetivos' y 'contenidos' ya no están aquí: ahora son curso.objetivos / curso.contenido
    protected $fillable = [
        'presupuesto_id',
        'persona_id',
        'baja'
    ];

    protected $casts = [
        'baja'  => 'date'
    ];
    public function presupuesto(): BelongsTo
    {
        return $this->belongsTo(Presupuesto::class, 'presupuesto_id', 'id');
    }
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }
}
