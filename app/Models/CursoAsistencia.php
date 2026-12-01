<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Asistencia de un alumno a una sesión del calendario
class CursoAsistencia extends Model
{
    protected $table = 'curso_asistencia';
    public $timestamps = false;

    protected $fillable = ['curso_calendario_id', 'curso_alumno_id', 'asiste', 'horas', 'observaciones'];

    protected $casts = ['asiste' => 'boolean', 'horas' => 'decimal:2'];

    public function sesion(): BelongsTo
    {
        return $this->belongsTo(CursoCalendario::class, 'curso_calendario_id');
    }

    public function alumno(): BelongsTo
    {
        return $this->belongsTo(CursoAlumno::class, 'curso_alumno_id');
    }
}
