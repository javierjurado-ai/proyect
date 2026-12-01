<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Un alumno ha recibido el material (no retornable) de su curso
class EntregaMaterial extends Model
{
    protected $table = 'entrega_material';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = ['curso_id', 'persona_id', 'fecha_entrega', 'observaciones', 'registrado_por'];

    protected $casts = ['fecha_entrega' => 'date'];

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class, 'curso_id', 'id');
    }

    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'registrado_por', 'id');
    }
}
