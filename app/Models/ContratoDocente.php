<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

// Contrato de un docente con una empresa. Sus cursos son las filas de curso_docente que apuntan a él
// (todas las de la misma persona y empresa mientras el contrato siga en vigor).
// La tabla se crea con database/sql/2026_12_04_contratos_docentes.sql
class ContratoDocente extends Model
{
    protected $table = 'contrato_docente';
    public $timestamps = false;

    protected $fillable = ['persona_id', 'empresa_id', 'fecha_alta'];

    protected $casts = ['fecha_alta' => 'date'];

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function cursos(): HasMany
    {
        return $this->hasMany(CursoDocente::class, 'contrato_docente_id')->orderBy('fecha_inicio');
    }

    // Número para el documento: CD-2026-0007
    public function getCodigoAttribute(): string
    {
        return 'CD-' . ($this->fecha_alta?->format('Y') ?? date('Y')) . '-' . str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    // Del primer día del primer curso al último día del último (con los cursos ya cargados)
    public function fechaInicio(): ?Carbon
    {
        return $this->cursos->min('fecha_inicio');
    }

    public function fechaFin(): ?Carbon
    {
        return $this->cursos->max('fecha_fin');
    }

    // Finalizado cuando han terminado todos sus cursos: ya no se modifica ni admite cursos nuevos
    public function finalizado(): bool
    {
        $fin = $this->fechaFin();

        return $fin !== null && $fin->lt(today());
    }
}
