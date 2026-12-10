<?php

namespace App\Models;

use App\Models\Enums\Modalidad;
use App\Models\Enums\NivelFormacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Acción formativa de FUNDAE. Lleva los datos de la acción (objetivos, contenidos, modalidad,
 * nivel, horas y área profesional); cada curso es un grupo de la acción y los hereda.
 */
class Formacion extends Model
{
    protected $table = 'formacion';
    public $timestamps = false;
    protected $primaryKey = 'id';
    protected $keyType = 'int';

    protected $fillable = [
        'nombre',
        'codigo_accion',
        'objetivos',
        'contenidos',
        'modalidad',
        'nivel',
        'horas_totales',         // = presenciales + teleformación (lo calcula FormacionService)
        'horas_presenciales',
        'horas_teleformacion',
        'area_profesional_id',
        'grupo_accion',          // código de FUNDAE para el fichero de acciones formativas (000-00)
        'activo',
    ];

    protected $casts = [
        'codigo_accion'       => 'string',
        'modalidad'           => Modalidad::class,
        'nivel'               => NivelFormacion::class,
        'horas_totales'       => 'float',
        'horas_presenciales'  => 'decimal:2',
        'horas_teleformacion' => 'decimal:2',
        'activo'              => 'boolean',
    ];

    // Una formación tiene muchos cursos (grupos)
    public function cursos(): HasMany
    {
        return $this->hasMany(Curso::class, 'formacion_id', 'id');
    }

    public function areaProfesional(): BelongsTo
    {
        return $this->belongsTo(AreaProfesional::class, 'area_profesional_id', 'id');
    }

    // Tiene ya los datos de la acción (los grupos los toman de aquí)
    public function tieneDatosDeAccion(): bool
    {
        return $this->modalidad !== null;
    }

    // nivel_formacion del curso: 1 superior, 0 básico
    public function nivelCurso(): int
    {
        return $this->nivel === NivelFormacion::Superior ? 1 : 0;
    }

    /**
     * El grupo tiene la misma modalidad, nivel y horas que la acción (en FUNDAE, si no, son acciones distintas).
     * Sin datos de la acción no hay con qué comparar: se da por bueno.
     */
    public function coincideCon(Curso $curso): bool
    {
        if (! $this->tieneDatosDeAccion()) {
            return true;
        }

        return $this->firma($this->modalidad->value, $this->nivelCurso(), $this->horas_presenciales, $this->horas_teleformacion)
            === $this->firma($curso->modalidad?->value, (int) $curso->nivel_formacion === 1 ? 1 : 0, $curso->horas_presenciales, $curso->horas_teleformacion);
    }

    // "Mixta de 15 + 15 h, nivel básico" (de la acción o, con $curso, del grupo)
    public function describir(?Curso $curso = null): string
    {
        $mod = $curso ? $curso->modalidad?->value : $this->modalidad?->value;
        $nivel = $curso ? ((int) $curso->nivel_formacion === 1 ? 'superior' : 'básico') : ($this->nivel === NivelFormacion::Superior ? 'superior' : 'básico');
        $pres = (float) ($curso ? $curso->horas_presenciales : $this->horas_presenciales);
        $tele = (float) ($curso ? $curso->horas_teleformacion : $this->horas_teleformacion);
        $horas = match ($mod) {
            Modalidad::Presencial->value    => $pres . ' h',
            Modalidad::Teleformacion->value => $tele . ' h',
            default                         => $pres . ' + ' . $tele . ' h',
        };

        $nombre = match ($mod) {
            Modalidad::Presencial->value    => 'Presencial',
            Modalidad::Teleformacion->value => 'Teleformación',
            Modalidad::Mixta->value         => 'Mixta',
            default                         => 'Sin modalidad',
        };

        return "$nombre de $horas, nivel $nivel";
    }

    // Modalidad, nivel y horas que cuentan según la modalidad, para comparar
    private function firma(?string $modalidad, int $nivel, $pres, $tele): string
    {
        $pres = $modalidad === Modalidad::Teleformacion->value ? 0 : round((float) $pres, 2);
        $tele = $modalidad === Modalidad::Presencial->value ? 0 : round((float) $tele, 2);

        return "$modalidad|$nivel|$pres|$tele";
    }

    /**
     * Datos que el grupo (curso) hereda de la acción, con los nombres de columna de curso.
     * Solo lo que la acción tiene relleno.
     */
    public function datosParaGrupo(): array
    {
        $datos = array_filter([
            'codigo_accion' => $this->codigo_accion,
            'objetivos'     => $this->objetivos,
            'contenido'     => $this->contenidos,
        ], fn ($v) => $v !== null && $v !== '');

        // Modalidad, nivel y horas van juntos: la hora que no toca en la modalidad queda vacía
        if ($this->tieneDatosDeAccion()) {
            $datos += [
                'modalidad'           => $this->modalidad->value,
                'nivel_formacion'     => $this->nivelCurso(),
                'horas_presenciales'  => $this->modalidad === Modalidad::Teleformacion ? null : $this->horas_presenciales,
                'horas_teleformacion' => $this->modalidad === Modalidad::Presencial ? null : $this->horas_teleformacion,
            ];
        }

        return $datos;
    }
}
