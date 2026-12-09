<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Cambio en las horas de un contrato de docente (curso_docente). La tabla se crea con
// database/sql/2026_12_04_contratos_docentes.sql
class CursoDocenteModificacion extends Model
{
    protected $table = 'curso_docente_modificacion';
    public $timestamps = false;

    protected $fillable = [
        'curso_docente_id',
        'fecha_efecto',
        'numero_horas_antes',
        'numero_horas_despues',
        'horas_presenciales_antes',
        'horas_presenciales_despues',
        'horas_virtuales_antes',
        'horas_virtuales_despues',
        'fecha_fin_antes',
        'fecha_fin_despues',
        'horario_antes',
        'horario_despues',
        'motivo',
        'documento',
        'registrado_por',
        'registrado_en',
    ];

    protected $casts = [
        'fecha_efecto'         => 'date',
        'fecha_fin_antes'      => 'date',
        'fecha_fin_despues'    => 'date',
        'numero_horas_antes'   => 'decimal:2',
        'numero_horas_despues' => 'decimal:2',
        'registrado_en'        => 'datetime',
    ];

    public function cursoDocente(): BelongsTo
    {
        return $this->belongsTo(CursoDocente::class, 'curso_docente_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'registrado_por');
    }

    // Diferencia en horas: positiva si se amplía, negativa si se reduce
    public function diferencia(): float
    {
        return round((float) $this->numero_horas_despues - (float) $this->numero_horas_antes, 2);
    }
}
