<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CursoAlumno extends Model
{
    protected $table = 'curso_alumno';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    // Todas estas columnas son NOT NULL en la BD.
    // Los campos SI/NO y los enums (nivel_estudio, categoria_profesional)
    // se guardan como texto con los valores exactos del ENUM de la BD.
    protected $fillable = [
        'curso_id',
        'persona_id',
        'empresa_id',
        'empresa_ccc_id',     // cuenta de cotización del trabajador (FUNDAE 2026)
        'jornada_laboral',
        'horas_en_jornada',   // horas del curso dentro de la jornada (coste salarial / cofinanciación)
        'certificado_afectado_terrorismo',
        'certificado_afectado_violencia_genero',
        'certificado_discapacidad',
        'nivel_estudio',
        'categoria_profesional',
        'erte',
        'fijo_discontinuo',
        'excedencia',
        'area_funcional',
        'diploma',
        'grupo_cotizacion',
        'porcentaje_teleformacion', // antiguo: se sustituye por porcentaje_actividades y horas_conexion
        'porcentaje_actividades',
        'horas_conexion',
        'finalizado',
        'apto',
        'diploma_entregado',
        'cuestionario_entregado',
        'cuestionario_recibido',
        'baja_alumno'
    ];

    // Grupos de cotización a la Seguridad Social (dato del participante para FUNDAE)
    public const GRUPOS_COTIZACION = [
        1  => '1 · Ingenieros y licenciados',
        2  => '2 · Ingenieros técnicos, peritos y ayudantes titulados',
        3  => '3 · Jefes administrativos y de taller',
        4  => '4 · Ayudantes no titulados',
        5  => '5 · Oficiales administrativos',
        6  => '6 · Subalternos',
        7  => '7 · Auxiliares administrativos',
        8  => '8 · Oficiales de primera y segunda',
        9  => '9 · Oficiales de tercera y especialistas',
        10 => '10 · Peones',
        11 => '11 · Trabajadores menores de 18 años',
    ];

    protected $casts = [
        'grupo_cotizacion'         => 'integer',
        'horas_en_jornada'         => 'decimal:2',
        'area_funcional'           => \App\Models\Enums\AreaFuncional::class,
        'porcentaje_teleformacion' => 'decimal:2',
        'porcentaje_actividades'   => 'decimal:2',
        'horas_conexion'           => 'decimal:2',
        'diploma_entregado'        => 'date',
        'cuestionario_entregado'   => 'date',
        'cuestionario_recibido'    => 'date',
    ];

    // La empresa de cada alumno forma parte del curso (grupo_empresa): de ahí salen
    // la facturación del curso, el reparto del alquiler y la documentación por empresa
    protected static function booted(): void
    {
        static::saved(function (CursoAlumno $alumno) {
            if ($alumno->curso_id && $alumno->empresa_id) {
                GrupoEmpresa::firstOrCreate(['curso_id' => $alumno->curso_id, 'empresa_id' => $alumno->empresa_id]);
            }
        });
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class, 'curso_id', 'id');
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id', 'id');
    }

    public function empresaCcc(): BelongsTo
    {
        return $this->belongsTo(EmpresaCcc::class, 'empresa_ccc_id', 'id');
    }

    public function asistencias(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CursoAsistencia::class, 'curso_alumno_id', 'id');
    }
    public function registros(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CursoAlumnoPersonaRegitro::class, 'curso_alumno_id', 'id')
            ->orderByDesc('fecha')
            ->orderByDesc('tiempo');
    }
    
    // Textos de datosQueFaltan() que se completan en la pestaña FUNDAE del curso
    public const FALTA_CCC = 'cuenta de cotización';
    public const FALTA_CCC_ALTA = 'cuenta de cotización sin alta en FUNDAE';
    public const FALTA_HORAS = 'horas en jornada';
    public const FALTA_AREA = 'área funcional'; // ya no se pide (XSD 2026); se mantiene por compatibilidad

    /**
     * Datos que FUNDAE pide del participante en 2026 y que faltan.
     * Nombre, NISS, fecha de nacimiento, sexo y grupo de cotización ya no se comunican: FUNDAE los toma
     * de la Seguridad Social. A cambio, la cuenta de cotización del trabajador tiene que ser de su
     * empresa y estar dada de alta en la aplicación de FUNDAE.
     */
    public function datosQueFaltan(): array
    {
        $p = $this->persona;
        $faltan = [];
        if (! $p?->DNI && ! $p?->NIE) $faltan[] = 'DNI/NIE';
        if (! $this->empresa_ccc_id) {
            $faltan[] = self::FALTA_CCC;
        } elseif ($this->empresaCcc && ! $this->empresaCcc->dadaDeAlta()) {
            $faltan[] = self::FALTA_CCC_ALTA;
        }
        if (! $this->categoria_profesional) $faltan[] = 'categoría profesional';
        if (! $this->nivel_estudio) $faltan[] = 'nivel de estudios';
        if ($this->horas_en_jornada === null) $faltan[] = self::FALTA_HORAS;
        // El área funcional ya no es obligatoria: el esquema XML de FUNDAE de 2026 no la pide.
        // Se puede seguir anotando en la matrícula, pero no cuenta como dato pendiente.

        return $faltan;
    }
}
