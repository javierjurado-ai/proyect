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
        'numero_alumnos',
        'formacion_id',
        'horas_totales',
        'importe_bonificado',
        'fecha_bonificado',
        'estado_presupuesto',
<<<<<<< HEAD
        'fecha_envio',
        'fecha_respuesta',
        'motivo_rechazo',
        'observaciones',
=======
        'empresa_id'
>>>>>>> parent of d717457 (Merge pull request #124 from javierjurado-ai/arreglando-cosas-varias)
    ];

    protected $casts = [
        'numero_alumnos'     => 'integer',
        'horas_totales'      => 'float',
        'importe_bonificado' => 'decimal:2',
        'fecha_bonificado'   => 'date',
        'estado_presupuesto' => EstadoPresupuesto::class
    ];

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
}
