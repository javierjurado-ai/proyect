<?php

namespace App\Models;

use App\Models\Enums\EstadoPresupuesto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Presupuesto extends Model
{
    protected $table = 'presupuesto';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    // 'objetivos' y 'contenidos' ya no están aquí: ahora son curso.objetivos / curso.contenido
    protected $fillable = [
        'empresa_id',
        'contacto_id',
        'numero_alumnos',
        'formacion_id',
        'modalidad',
        'nivel',
        'horas_totales',
        'horas_teleformacion',
        'importe_bonificado',
        'coste_directos',
        'coste_indirectos',
        'coste_organizacion',
        'fecha_bonificado',
        'fecha_inicio_prevista',
        'fecha_fin_prevista',
        'validez_hasta',
        'estado_presupuesto',
        'fecha_envio',
        'fecha_respuesta',
        'motivo_rechazo',
        'observaciones',
        'presupuesto_firmado',
        'created_at',
        'updated_at'
    ];

    protected $casts = [
        'numero_alumnos'     => 'integer',
        'horas_totales'      => 'float',
        'importe_bonificado' => 'decimal:2',
        'fecha_bonificado'   => 'date',
        'estado_presupuesto' => EstadoPresupuesto::class,
        'modalidad'             => \App\Models\Enums\Modalidad::class,
        'nivel'                 => \App\Models\Enums\NivelFormacion::class,
        'horas_teleformacion'   => 'float',
        'coste_directos'        => 'decimal:2',
        'coste_indirectos'      => 'decimal:2',
        'coste_organizacion'    => 'decimal:2',
        'fecha_inicio_prevista' => 'date',
        'fecha_fin_prevista'    => 'date',
        'validez_hasta'         => 'date',
        'fecha_envio'           => 'date',
        'fecha_respuesta'       => 'date',
    ];

    public function registros(): HasMany
    {
        return $this->hasMany(PresupuestoPersonaRegistro::class, 'presupuesto_id', 'id');
    }
    // P-2026-0012
    public function getNumeroAttribute(): string
    {
        return sprintf('P-%d-%04d', ($this->fecha_envio ?? $this->fecha_bonificado ?? today())->year, $this->id);
    }

    // Pendiente o enviado con la validez vencida
    public function estaCaducado(): bool
    {
        return $this->estado_presupuesto?->abierto() && $this->validez_hasta && $this->validez_hasta->lt(today());
    }

    public function contacto(): BelongsTo
    {
        return $this->belongsTo(EmpresaContacto::class, 'contacto_id', 'id');
    }

    // Un presupuesto puede tener uno o varios cursos asociados
    public function cursos(): HasMany
    {
        return $this->hasMany(Curso::class, 'presupuesto_id', 'id');
    }
    public function formacion(): BelongsTo
    {
        return $this->belongsTo(Formacion::class, 'formacion_id', 'id');
    }
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id', 'id');
    }
    public function personas(): BelongsToMany
    {
        return $this->belongsToMany(Persona::class, 'presupuesto_persona', 'presupuesto_id', 'persona_id');
    }
    public function puedeFirmarse(): bool
    {
        return $this->estado_presupuesto?->value === 'ENVIADO'
            && $this->cursos->isEmpty();
    }
}
