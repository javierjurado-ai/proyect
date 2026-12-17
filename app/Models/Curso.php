<?php

namespace App\Models;

use App\Models\Enums\EstadoCurso;
use App\Models\Enums\Modalidad;
use App\Models\Enums\Turno;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Curso extends Model
{
    protected $table = 'curso';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'codigo_accion',
        'codigo_grupo',
        'fecha_inicio',
        'fecha_fin',
        'hora_inicio',
        'hora_final',
        'turno',
        'aula',
        'tecnico_comunidad',
        'observaciones',
        'objetivos',
        'contenido',
        'horas_presenciales',
        'horas_teleformacion',
        'modalidad',
        'nivel_formacion',
        'centro_id',
        'presupuesto_id',
        'formacion_id',
        'empresa_id',
        'estado_curso',
        'cerrado_at',
        'cancelado_at',
        'motivo_cancelacion',
        'created_at',
        'updated_at'

    ];

    protected $casts = [
        'fecha_inicio'        => 'date',
        'fecha_fin'           => 'date',
        'turno'               => Turno::class,
        'modalidad'           => Modalidad::class,
        'horas_presenciales'  => 'decimal:2',
        'horas_teleformacion' => 'decimal:2',
        'nivel_formacion'     => 'integer',
        'cerrado_at'          => 'datetime',
        'cancelado_at'        => 'datetime',
        // Columna guardada (NO_INICIADO, EN_PROCESO...). Se rellena sola en booted() con estado()
        'estado_curso'        => EstadoCurso::class,
        'created_at'          => 'datetime',
        'updated_at'          => 'datetime'
    ];

    public function registros(): HasMany
    {
        return $this->hasMany(CursoPersonaRegistro::class, 'curso_id', 'id');
    }
    // --- Relaciones "pertenece a" ---

    public function formacion(): BelongsTo
    {
        return $this->belongsTo(Formacion::class, 'formacion_id', 'id');
    }

    public function presupuesto(): BelongsTo
    {
        return $this->belongsTo(Presupuesto::class, 'presupuesto_id', 'id');
    }
    public function plazasMaximas(): ?int
    {
        return $this->presupuesto?->numero_alumnos;
    }

    public function plazasOcupadas(): int
    {
        return $this->alumnos()->count();
    }

    public function plazasLibres(): int
    {
        return max(0, ($this->plazasMaximas() ?? 0) - $this->plazasOcupadas());
    }

    public function puedeAgregarAlumnos(): bool
    {
        return $this->presupuesto_id !== null
            && $this->plazasOcupadas() < $this->plazasMaximas();
    }
    public function motivoSinAlumnos(): ?string
    {
        if (! $this->presupuesto_id) {
            return 'El curso necesita un presupuesto antes de agregar alumnos.';
        }

        if ($this->plazasOcupadas() >= $this->plazasMaximas()) {
            return "Se ha alcanzado el límite de alumnos del presupuesto ({$this->plazasMaximas()}).";
        }

        return null;
    }
    public function centro(): BelongsTo
    {
        return $this->belongsTo(Centro::class, 'centro_id', 'id');
    }

    // --- Relaciones "tiene muchos" ---

    public function aulas(): HasMany
    {
        return $this->hasMany(Aula::class, 'curso_id', 'id');
    }

    public function alumnos(): HasMany
    {
        return $this->hasMany(CursoAlumno::class, 'curso_id', 'id');
    }

    public function docentes(): HasMany
    {
        return $this->hasMany(CursoDocente::class, 'curso_id', 'id');
    }

    public function comunicacionesFundae(): HasMany
    {
        return $this->hasMany(ComunicacionFundae::class, 'curso_id', 'id');
    }

    public function contactosCentro(): HasMany
    {
        return $this->hasMany(CentroContactos::class, 'curso_id', 'id');
    }

    public function peticionesLogistica(): HasMany
    {
        return $this->hasMany(PeticionesLogistica::class, 'curso_id', 'id');
    }

    public function movimientosAlmacen(): HasMany
    {
        return $this->hasMany(MovimientoAlmacen::class, 'curso_id', 'id');
    }

    // Equipos con nº de serie que tiene prestados ahora
    public function unidadesPrestadas(): HasMany
    {
        return $this->hasMany(ArticuloSerie::class, 'curso_id', 'id');
    }

    // Facturas emitidas a las empresas del curso
    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class, 'curso_id', 'id');
    }

    // Facturas de proveedores / docentes imputadas al curso
    public function facturasProveedora(): HasMany
    {
        return $this->hasMany(FacturaEmpresaProveedora::class, 'curso_id', 'id');
    }

    public function costes(): HasMany
    {
        return $this->hasMany(Coste::class, 'curso_id', 'id');
    }

    // Empresas del grupo (tabla grupo_empresa)
    public function empresas(): BelongsToMany
    {
        return $this->belongsToMany(Empresa::class, 'grupo_empresa', 'curso_id', 'empresa_id');
    }
    public function calendario(): HasMany
    {
        return $this->hasMany(CursoCalendario::class, 'curso_id', 'id');
    }

    // Relaciones que impiden eliminar el curso (nombre de la relación => texto para el aviso)
    public const RELACIONES_BLOQUEANTES = [
        'alumnos'              => 'alumnos',
        'docentes'             => 'docentes',
        'contactos'            => 'contactos del curso',
        'contactosCentro'      => 'contactos de centro',
        'comunicacionesFundae' => 'comunicaciones FUNDAE',
        'aulas'                => 'aulas',
        'peticionesLogistica'  => 'peticiones de material',
        'movimientosAlmacen'   => 'movimientos de almacén',
        'unidadesPrestadas'    => 'equipos prestados',
        'facturas'             => 'facturas',
        'facturasProveedora'   => 'facturas de proveedor',
        'costes'               => 'costes',
        'empresas'             => 'empresas del grupo',
        'aulaVirtual'          => 'acceso a la plataforma',
        'documentos'           => 'documentos del curso',
    ];

    // Textos de las relaciones que tienen datos. Usa los withCount si vienen cargados
    public function relacionesActivas(): array
    {
        $activas = [];
        foreach (self::RELACIONES_BLOQUEANTES as $relacion => $texto) {
            $cantidad = $this->{Str::snake($relacion) . '_count'} ?? $this->{$relacion}()->count();
            if ($cantidad > 0) {
                $activas[] = $texto;
            }
        }
        return $activas;
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id', 'id');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(CursoDocumento::class, 'curso_id', 'id');
    }

    // Aula virtual o plataforma de teleformación (una por curso)
    public function aulaVirtual(): HasOne
    {
        return $this->hasOne(CursoAulaVirtual::class, 'curso_id', 'id');
    }

    // Tiene parte en línea (teleformación o mixta)
    public function tieneTeleformacion(): bool
    {
        return in_array($this->modalidad?->value, ['TELEFORMACION', 'MIXTA'], true) && (float) $this->horas_teleformacion > 0;
    }

    // Coordinadores del curso (curso_contacto)
    public function contactos(): HasMany
    {
        return $this->hasMany(CursoContacto::class, 'curso_id', 'id');
    }

    public function estado(): EstadoCurso
    {
        $hoy = today();

        return match (true) {
            $this->cancelado_at !== null                           => EstadoCurso::Cancelado,
            $this->cerrado_at !== null                             => EstadoCurso::Finalizado,
            ! $this->fecha_inicio || $this->fecha_inicio->gt($hoy) => EstadoCurso::NoIniciado,
            $this->fecha_fin && $this->fecha_fin->lt($hoy)         => EstadoCurso::Finalizado,
            default                                                => EstadoCurso::EnProceso,
        };
    }

    // Un curso cerrado (y no cancelado) es un Finalizado con cerrado_at
    public function estaCerrado(): bool
    {
        return $this->cerrado_at !== null && $this->cancelado_at === null;
    }

    // Guarda en estado_curso el estado calculado cada vez que se crea o actualiza el curso
    protected static function booted(): void
    {
        static::saving(function (Curso $curso) {
            $curso->estado_curso = $curso->estado();
        });
    }

    // Filtra por el estado calculado, con la misma lógica que estado().
    // Las columnas van con "curso." porque el listado hace joins.
    public function scopeEnEstado($query, EstadoCurso $estado)
    {
        $hoy = today()->toDateString();
        $abierto = fn($q) => $q->whereNull('curso.cancelado_at')->whereNull('curso.cerrado_at');

        return match ($estado) {
            EstadoCurso::Cancelado  => $query->whereNotNull('curso.cancelado_at'),
            EstadoCurso::NoIniciado => $query->where($abierto)->where(fn($q) => $q->whereNull('curso.fecha_inicio')->orWhereDate('curso.fecha_inicio', '>', $hoy)),
            EstadoCurso::Finalizado => $query->whereNull('curso.cancelado_at')->where(fn($q) => $q
                ->whereNotNull('curso.cerrado_at')
                ->orWhere(fn($q) => $q->whereDate('curso.fecha_inicio', '<=', $hoy)->whereNotNull('curso.fecha_fin')->whereDate('curso.fecha_fin', '<', $hoy))),
            EstadoCurso::EnProceso  => $query->where($abierto)->whereDate('curso.fecha_inicio', '<=', $hoy)->where(fn($q) => $q->whereNull('curso.fecha_fin')->orWhereDate('curso.fecha_fin', '>=', $hoy)),
        };
    }

    // El coordinador solo trabaja con sus cursos (los que tiene en curso_contacto)
    public static function esDelCoordinador(int $cursoId, int $personaId): bool
    {
        return CursoContacto::where('curso_id', $cursoId)->where('persona_id', $personaId)->exists();
    }
    public function scopeVigentes($query)
    {
        return $query->whereNull('curso.cancelado_at')
            ->whereNull('curso.cerrado_at')
            ->where(fn($q) => $q->whereNull('curso.fecha_fin')
                ->orWhereDate('curso.fecha_fin', '>=', today()));
    }
}
