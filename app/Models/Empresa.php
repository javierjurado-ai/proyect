<?php

namespace App\Models;

use App\Models\Enums\RolEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Empresa extends Model
{
    protected $table = 'empresa';
    public $timestamps = false;
    protected $primaryKey = 'id';
    protected $keyType = 'int';

    protected $fillable = [
        'cif',
        'nombre',
        'direccion',
        'codigo_postal',
        'municipio',
        'provincia',
        'email_facturacion',
        'dias_vencimiento',
        'telefono',
        'total_trabajadores',
        'activo',
        'sector',
        'estado_comercial',
        'comercial_id',
        'encomienda_fecha',
        'encomienda_documento',
        'encomienda_baja',
        'fecha_creacion',
        'grupo_mercantil_id',
    ];

    protected $casts = [
        'total_trabajadores' => 'integer',
        'dias_vencimiento'   => 'integer',
        'activo'             => 'boolean',
        'estado_comercial' => \App\Models\Enums\EstadoComercial::class,
        'encomienda_fecha' => 'date',
        'encomienda_baja'  => 'date',
        'fecha_creacion'   => 'date',
        'grupo_mercantil_id' => 'integer',
    ];

    // Atajo: Empresa::clientes()
    public function scopeClientes(Builder $query): Builder
    {
        return $query->conRol(RolEmpresa::Cliente);
    }
    // Grupo de empresas con el que comparte el crédito de formación (si lo hay)
    public function grupoMercantil(): BelongsTo
    {
        return $this->belongsTo(GrupoMercantil::class, 'grupo_mercantil_id', 'id');
    }

    // Se creó ese año: su crédito es de nueva creación (65 € por trabajador nuevo)
    public function esDeNuevaCreacion(int $anio): bool
    {
        return $this->fecha_creacion !== null && $this->fecha_creacion->year === $anio;
    }

    // Una empresa tiene muchos centros
    public function centros(): HasMany
    {
        return $this->hasMany(Centro::class, 'empresa_id', 'id');
    }

    // Una empresa tiene muchos créditos formativos
    public function creditosFormativos(): HasMany
    {
        return $this->hasMany(CreditoFormativo::class, 'empresa_id', 'id');
    }

    // persona ya no tiene empresa_id: la empresa va en curso_alumno / curso_docente
    public function cursoAlumnos(): HasMany
    {
        return $this->hasMany(CursoAlumno::class, 'empresa_id', 'id');
    }

    public function cursoDocentes(): HasMany
    {
        return $this->hasMany(CursoDocente::class, 'empresa_id', 'id');
    }

    // Personas que han sido alumnos de esta empresa
    public function alumnos(): BelongsToMany
    {
        return $this->belongsToMany(Persona::class, 'curso_alumno', 'empresa_id', 'persona_id')->distinct();
    }

    // Cursos del grupo (tabla grupo_empresa)
    public function cursosGrupo(): BelongsToMany
    {
        return $this->belongsToMany(Curso::class, 'grupo_empresa', 'empresa_id', 'curso_id');
    }

    // Coste de formación de la empresa en cada curso (tabla coste)
    public function costes(): HasMany
    {
        return $this->hasMany(Coste::class, 'empresa_id', 'id');
    }

    // Informes de la representación legal de los trabajadores (tabla empresa_rlt)
    // Cuentas de cotización a la Seguridad Social
    public function ccc(): HasMany
    {
        return $this->hasMany(EmpresaCcc::class, 'empresa_id', 'id')->orderBy('ccc');
    }

    public function informesRlt(): HasMany
    {
        return $this->hasMany(EmpresaRLT::class, 'empresa_id', 'id');
    }

    // --- Roles: FORMADORA, CLIENTE, PROVEEDOR (tabla intermedia rol_empresa → rol.rol_empresa) ---
    
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'rol_empresa', 'empresa_id', 'rol_id');
    }

    public function scopeConRol(Builder $query, RolEmpresa $rol): Builder
    {
        return $query->whereHas('roles', fn($q) => $q->where('rol.rol_empresa', $rol->value));
    }

    // --- Comercial ---

    public function contactos(): HasMany
    {
        return $this->hasMany(EmpresaContacto::class, 'empresa_id', 'id')->orderByDesc('principal')->orderBy('nombre');
    }

    public function accionesComerciales(): HasMany
    {
        return $this->hasMany(AccionComercial::class, 'empresa_id', 'id');
    }

    public function presupuestos(): HasMany
    {
        return $this->hasMany(Presupuesto::class, 'empresa_id', 'id');
    }

    // Comercial que lleva la cuenta
    public function comercial(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'comercial_id', 'id');
    }

    // Contrato de encomienda firmado y no rescindido
    public function tieneEncomienda(): bool
    {
        return $this->encomienda_fecha !== null && ($this->encomienda_baja === null || $this->encomienda_baja->gt(today()));
    }

    // La empresa propia: emite facturas y albaranes y es dueña del material (config/empresa.php)
    public static function propia(): ?self
    {
        $cif = config('empresa.cif');

        return ($cif ? static::where('cif', $cif)->first() : null)
            ?? static::conRol(RolEmpresa::Formadora)->orderBy('empresa.id')->first();
    }

    public function tieneRol(RolEmpresa $rol): bool
    {
        return $this->roles()->where('rol.rol_empresa', $rol->value)->exists();
    }


    // --- Qué empresas ve cada rol de persona ---
    //   ADMINISTRADOR: todas (también las que no tienen tipo)
    //   COORDINADOR:   formadoras y clientes
    //   COMERCIAL:     clientes
    //   LOGISTA:       proveedores
    public const TIPOS_POR_ROL = [
        'COORDINADOR' => ['FORMADORA', 'CLIENTE'],
        'COMERCIAL'   => ['CLIENTE'],
        'LOGISTA'     => ['PROVEEDOR'],
    ];

    // Tipos de empresa (RolEmpresa) que puede ver y asignar quien tiene ese rol
    public static function tiposVisiblesPara(?string $rol): array
    {
        if ($rol === 'ADMINISTRADOR') {
            return array_map(fn(RolEmpresa $r) => $r->value, RolEmpresa::cases());
        }

        return self::TIPOS_POR_ROL[$rol] ?? [];
    }

    // Empresa::visiblesPara($rol)->orderBy('nombre')->get()
    public function scopeVisiblesPara(Builder $query, ?string $rol): Builder
    {
        if ($rol === 'ADMINISTRADOR') {
            return $query;
        }

        $tipos = self::tiposVisiblesPara($rol);

        return $tipos
            ? $query->whereHas('roles', fn(Builder $q) => $q->whereIn('rol.rol_empresa', $tipos))
            : $query->whereRaw('1 = 0'); // sin rol conocido no ve ninguna
    }

    // ¿La puede ver quien tiene ese rol?
    public function esVisiblePara(?string $rol): bool
    {
        return static::whereKey($this->getKey())->visiblesPara($rol)->exists();
    }

    // --- Facturación ---

    // Facturas que le emitimos (como CLIENTE)
    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class, 'empresa_id', 'id');
    }

    // Facturas que nos emite (como PROVEEDOR / FORMADORA)
    public function facturasProveedora(): HasMany
    {
        return $this->hasMany(FacturaEmpresaProveedora::class, 'empresa_id', 'id');
    }

    // --- Almacén ---

    // Artículos de los que es proveedor habitual
    public function articulos(): HasMany
    {
        return $this->hasMany(Articulo::class, 'proveedor_habitual_id', 'id');
    }

    // Entradas de almacén por compras a esta empresa
    public function movimientosAlmacen(): HasMany
    {
        return $this->hasMany(MovimientoAlmacen::class, 'proveedor_id', 'id');
    }

    public function cursos(): HasMany
    {
        return $this->hasMany(Curso::class, 'empresa_id', 'id');
    }
}
