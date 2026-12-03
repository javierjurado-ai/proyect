<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Documento del expediente del grupo (CV de docentes, cuestionarios, firmas…)
class CursoDocumento extends Model
{
    protected $table = 'curso_documento';
    public $timestamps = false;

    public const TIPOS = [
        'CV_DOCENTE'    => 'CV del docente',
        'CUESTIONARIOS' => 'Cuestionarios de calidad',
        'FIRMAS'        => 'Hojas de firmas',
        'EVALUACION'    => 'Pruebas de evaluación',
        'CONEXIONES'    => 'Registro de conexiones (plataforma o aula virtual)',
        'OTRO'          => 'Otro',
    ];

    protected $fillable = ['curso_id', 'tipo', 'nombre', 'ruta', 'persona_id', 'subido_por', 'fecha_subida'];

    protected $casts = ['fecha_subida' => 'datetime'];

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class, 'curso_id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function tipoTexto(): string
    {
        return self::TIPOS[$this->tipo] ?? $this->tipo;
    }
}
