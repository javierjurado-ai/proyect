<?php

namespace App\Models;

use App\Models\Enums\Modalidad;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CursoCalendario extends Model
{
    protected $table = 'curso_calendario';
    protected $primaryKey = 'id';
    public $timestamps = false;

    
    protected $fillable = [
        'curso_id',
        'fecha',
        'hora_inicio1',
        'hora_fin1',
        'hora_inicio2',
        'hora_fin2',
        'modalidad',          // solo en cursos MIXTOS: PRESENCIAL o TELEFORMACION (null = la del curso)
        'firmas_documento',
    ];

    protected $casts = [
        'fecha'     => 'date',
        'modalidad' => Modalidad::class,
    ];

    // ¿Es un día de teleformación? En un curso mixto se elige día a día (sin elegir cuenta como presencial)
    public function esTeleformacion(?Curso $curso = null): bool
    {
        if ($this->modalidad) {
            return $this->modalidad === Modalidad::Teleformacion;
        }
        $curso ??= $this->curso;

        return $curso?->modalidad === Modalidad::Teleformacion;
    }

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class, 'curso_id', 'id');
    }

    public function asistencias(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CursoAsistencia::class, 'curso_calendario_id', 'id');
    }

    // Horas de la sesión (los dos tramos)
    public function horas(): float
    {
        $tramo = function ($a, $b) {
            if (! $a || ! $b) return 0;
            [$h1, $m1] = array_map('intval', explode(':', substr($a, 0, 5)));
            [$h2, $m2] = array_map('intval', explode(':', substr($b, 0, 5)));
            return max(0, ($h2 * 60 + $m2 - $h1 * 60 - $m1) / 60);
        };

        return round($tramo($this->hora_inicio1, $this->hora_fin1) + $tramo($this->hora_inicio2, $this->hora_fin2), 2);
    }

    // Horario en texto: 09:00–14:00 y 15:00–18:00
    public function horario(): string
    {
        return collect([[$this->hora_inicio1, $this->hora_fin1], [$this->hora_inicio2, $this->hora_fin2]])
            ->filter(fn ($t) => $t[0] && $t[1])
            ->map(fn ($t) => substr($t[0], 0, 5) . '–' . substr($t[1], 0, 5))
            ->implode(' y ');
    }
}