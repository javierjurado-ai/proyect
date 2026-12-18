<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sesión del curso que da un docente, con sus horas (una fila por tramo). */
class DocenteSesion extends Model
{
    protected $table = 'docente_sesion';
    public $timestamps = false;

    protected $fillable = [
        'curso_docente_id',
        'fecha',
        'hora_inicio',
        'hora_fin',
    ];

    protected $casts = [
        'fecha' => 'date',
    ];

    public function cursoDocente(): BelongsTo
    {
        return $this->belongsTo(CursoDocente::class, 'curso_docente_id', 'id');
    }
}
