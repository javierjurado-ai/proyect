<?php

namespace App\Models;

use App\Models\Enums\TipoRegistro;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CursoDocentePersonaRegistro extends Model
{
    protected $table = 'curso_docente_persona_registro';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'tipo_registro',
        'fecha',
        'tiempo',
        'curso_docente_id',
        'persona_id'
    ];

    protected $casts = [
        'fecha' => 'date',
        'tipo_registro' => TipoRegistro::class,
    ];
    public function cursoDocente(): BelongsTo
    {
        return $this->belongsTo(CursoDocente::class, 'curso_docente_id', 'id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }
}
