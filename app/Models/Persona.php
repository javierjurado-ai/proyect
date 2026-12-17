<?php

namespace App\Models;

use App\Models\Enums\Genero;
use App\Models\Enums\LOPD;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Builder;

class Persona extends Model
{
    protected $table = 'persona';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    // 'empresa_id' ya no existe en persona: la empresa va en curso_alumno / curso_docente
    protected $fillable = [
        'nombre',
        'primer_apellido',
        'segundo_apellido',
        'fecha_nacimiento',
        'genero',
        'nacionalidad',
        'telefono',
        'direccion',
        'email',
        'DNI',
        'NIE',
        'numero_seguridad_social',
        'LOPD',
        'persona_id'
    ];

    protected $casts = [
        'fecha_nacimiento' => 'date',
        'genero'           => Genero::class,
        'LOPD'             => LOPD::class,
    ];
    public function estaDeBaja(): bool
    {
        $roles = $this->relationLoaded('roles') ? $this->roles : $this->roles()->get();
        $baja  = \App\Models\Enums\EstadoRol::Baja->value;

        return $roles->isNotEmpty() && $roles->every(fn($r) => $r->pivot->estado === $baja);
    }

    // Personas que siguen de alta (tienen algún rol que no está de baja)
    public function scopeDeAlta(Builder $query): Builder
    {
        return $query->whereHas('roles', fn($q) => $q->where('rol_persona.estado', '!=', \App\Models\Enums\EstadoRol::Baja->value));
    }
    public function usuario(): HasOne
    {
        return $this->hasOne(Usuario::class, 'persona_id', 'id');
    }

    // Roles de la persona (tabla intermedia rol_persona; estado ALTA/BAJA de cada rol)
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'rol_persona', 'persona_id', 'rol_id')->withPivot('estado');
    }

    // Coordinador de este comercial (persona_id del comercial → id del coordinador)
    public function coordinador(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }

    // Comerciales que tiene asignados este coordinador
    public function comerciales(): HasMany
    {
        return $this->hasMany(Persona::class, 'persona_id', 'id');
    }

    // Personas que tienen un rol concreto (columna `rol` de la tabla rol)
    public function scopeConRol(Builder $query, string $rol): Builder
    {
        return $query->whereHas('roles', fn($q) => $q->where('rol', $rol));
    }

    public function getNombreCompletoAttribute(): string
    {
        return trim("{$this->nombre} {$this->primer_apellido} {$this->segundo_apellido}");
    }

    /**
     * Si está de baja en ese rol concreto (ALUMNO o DOCENTE). Usa los roles ya cargados si los hay.
     * Una persona que es docente y alumno puede estar de baja en uno y de alta en el otro.
     */
    public function estaDeBajaComo(\App\Models\Enums\TipoRol $rol): bool
    {
        $roles = $this->relationLoaded('roles') ? $this->roles : $this->roles()->get();

        return $roles->first(fn($r) => $r->rol === $rol)?->pivot?->estado === \App\Models\Enums\EstadoRol::Baja->value;
    }

    public function cursoAlumno(): HasMany
    {
        return $this->hasMany(CursoAlumno::class, 'persona_id', 'id');
    }

    public function cursoDocentes(): HasMany
    {
        return $this->hasMany(CursoDocente::class, 'persona_id', 'id');
    }

    public function cursosComoAlumno(): BelongsToMany
    {
        return $this->belongsToMany(Curso::class, 'curso_alumno', 'persona_id', 'curso_id');
    }

    public function cursosComoDocente(): BelongsToMany
    {
        return $this->belongsToMany(Curso::class, 'curso_docente', 'persona_id', 'curso_id');
    }

    // Empresas con las que ha participado como alumno
    public function empresasComoAlumno(): BelongsToMany
    {
        return $this->belongsToMany(Empresa::class, 'curso_alumno', 'persona_id', 'empresa_id')->distinct();
    }

    // Facturas que emite como docente autónomo
    public function facturasComoDocente(): HasMany
    {
        return $this->hasMany(FacturaEmpresaProveedora::class, 'docente_id', 'id');
    }

    // Peticiones de material que ha hecho
    public function peticionesLogistica(): HasMany
    {
        return $this->hasMany(PeticionesLogistica::class, 'solicitante_id', 'id');
    }
    public function registros(): HasMany
    {
        return $this->hasMany(UsuarioPersonaRegistro::class, 'persona_id', 'id')
            ->latest('fecha')->latest('tiempo');
    }
}
