<?php

namespace App\Services;

use App\Support\Paginacion;
use App\Models\CursoAlumno;
use App\Models\Empresa;
use App\Models\EmpresaCcc;
use App\Models\EmpresaPersonaRegistro;
use App\Models\GrupoMercantil;
use App\Models\Enums\RolEmpresa;
use App\Models\Enums\TipoAccionComercial;
use App\Models\Enums\TipoRegistro;
use App\Models\Enums\TipoRol;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Enums\EstadoUsuario;
use App\Notifications\EmpresaPendienteDeCompletar;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmpresaService
{
    public function __construct(private ComercialService $comercial) {}

    /* ------------------------------------------------------------------ */
    /*  Usuario                                                            */
    /* ------------------------------------------------------------------ */

    public function rol(?int $personaId): ?string
    {
        return $personaId ? Rol::principal($personaId) : null;
    }

    // ['rol', 'nombre'] o null si la persona no tiene rol o no existe
    public function datosAcceso(?int $personaId): ?array
    {
        $rol = $this->rol($personaId);
        $persona = $personaId ? Persona::select('nombre', 'primer_apellido', 'segundo_apellido')->find($personaId) : null;

        if (! $rol || ! $persona) {
            return null;
        }

        $nombre = collect([$persona->nombre, $persona->primer_apellido, $persona->segundo_apellido])
            ->filter()
            ->implode(' ');

        return compact('rol', 'nombre');
    }

    /* ------------------------------------------------------------------ */
    /*  Listado y ficha                                                    */
    /* ------------------------------------------------------------------ */

    // Cada rol solo ve su tipo de empresa (ver Empresa::visiblesPara)
    // $filtros (opcional) sale de filtrosDe(): nombre, CIF, provincia, municipio y estado
    public function listado(string $rol, string $tipo, int $porPagina = Paginacion::POR_PAGINA, array $filtros = []): LengthAwarePaginator
    {
        $tipos = $this->tiposConTexto($rol);
        $f     = $filtros + ['empresaNombre' => '', 'cif' => '', 'provincia' => '', 'municipio' => '', 'activo' => ''];

        return Empresa::visiblesPara($rol)
            ->with('roles')
            ->when(array_key_exists($tipo, $tipos), fn($q) => $q->conRol(RolEmpresa::from($tipo)))
            ->when($f['empresaNombre'] !== '', fn($q) => $q->where('nombre', 'like', "%{$f['empresaNombre']}%"))
            ->when($f['cif'] !== '', fn($q) => $q->where('cif', 'like', "%{$f['cif']}%"))
            ->when($f['provincia'] !== '', fn($q) => $q->where('provincia', 'like', "%{$f['provincia']}%"))
            ->when($f['municipio'] !== '', fn($q) => $q->where('municipio', 'like', "%{$f['municipio']}%"))
            ->when($f['activo'] !== '', fn($q) => $q->where('activo', (int) $f['activo']))
            ->orderBy('nombre')
            ->paginate($porPagina)
            ->withQueryString();
    }
    public function crearRapida(array $datos, ?int $personaId = null): Empresa
    {
        $personaId ??= Auth::user()?->persona_id;

        $empresa = $this->crear([
            'nombre'        => $datos['nombre'],
            'direccion'     => $datos['direccion'] ?? null,
            'codigo_postal' => $datos['codigo_postal'] ?? null,
            'telefono'      => $datos['telefono'] ?? null,
            'roles'         => [RolEmpresa::Cliente->value],
        ], $personaId);

        // Si la crea un comercial, se avisa a los administradores para que terminen de rellenarla
        if (Rol::principal($personaId) === TipoRol::Comercial->value) {
            $this->avisarEmpresaPorCompletar($empresa, $personaId);
        }

        return $empresa;
    }

    // Manda el aviso a todos los administradores con el usuario de alta
    public function avisarEmpresaPorCompletar(Empresa $empresa, ?int $personaId): void
    {
        $creadaPor = $personaId ? Persona::find($personaId)?->nombre_completo : null;

        Notification::send($this->administradores(), new EmpresaPendienteDeCompletar($empresa, $creadaPor));
    }

    // Usuarios de alta cuyo rol principal es ADMINISTRADOR
    public function administradores(): Collection
    {
        return Usuario::where('estado_usuario', EstadoUsuario::Alta)->get()
            ->filter(fn (Usuario $u) => Rol::principal($u->persona_id) === TipoRol::Administrador->value)
            ->values();
    }

    // El administrador ya ha completado la empresa: sus avisos pendientes (de todos los admins) se dan por leídos
    public function marcarEmpresaCompletada(Empresa $empresa): int
    {
        return DatabaseNotification::query()
            ->where('type', EmpresaPendienteDeCompletar::class)
            ->whereNull('read_at')
            ->where('data->empresa_id', $empresa->id)
            ->update(['read_at' => now()]);
    }
    // Filtros nuevos de la barra (tipo ya lo recibe listado), ya limpios
    public function filtrosDe(Request $request): array
    {
        return [
            'empresaNombre' => trim((string) $request->query('empresa', '')),
            'cif'           => trim((string) $request->query('cif', '')),
            'provincia'     => trim((string) $request->query('provincia', '')),
            'municipio'     => trim((string) $request->query('municipio', '')),
            'activo'        => in_array($request->query('activo'), ['1', '0'], true) ? $request->query('activo') : '',
        ];
    }

    // Opciones de los desplegables: solo de las empresas que este rol puede ver
    public function opcionesFiltro(string $rol): array
    {
        $visibles = fn() => Empresa::visiblesPara($rol);

        return [
            'empresasFiltro'   => $visibles()->orderBy('nombre')->pluck('nombre'),
            'provinciasFiltro' => $visibles()->whereNotNull('provincia')->where('provincia', '!=', '')->distinct()->orderBy('provincia')->pluck('provincia'),
            'municipiosFiltro' => $visibles()->whereNotNull('municipio')->where('municipio', '!=', '')->distinct()->orderBy('municipio')->pluck('municipio'),
        ];
    }

    // Todos los datos de la vista empresa.visualizar
    public function datosVisualizacion(Empresa $empresa, ?string $rol): array
    {
        $empresa->load([
            'roles',
            'grupoMercantil.empresas',
            'centros',
            'creditosFormativos' => fn($q) => $q->orderByDesc('año'),
            'cursosGrupo'        => fn($q) => $q->with('formacion')->orderByDesc('fecha_inicio'),
            'costes.curso.formacion',
            'informesRlt',
            'ccc' => fn($q) => $q->withCount('alumnos'),
        ]);

        // Los datos personales de los alumnos solo los ven administrador y coordinador
        $puedeVerAlumnos = in_array($rol, [TipoRol::Administrador->value, TipoRol::Coordinador->value], true);
        $alumnos = $puedeVerAlumnos ? $this->alumnosDeEmpresa($empresa) : collect();

        // Crédito del año en curso
        $creditoActual = $empresa->creditosFormativos->firstWhere('año', today()->year);

        // Parte comercial: solo para clientes y para quien vende o administra
        $esCliente = $empresa->tieneRol(RolEmpresa::Cliente);
        $verComercial = $esCliente && in_array($rol, ['ADMINISTRADOR', 'COMERCIAL', 'COORDINADOR','SUPERADMINISTRADOR'], true);
        $puedeEditarComercial = $esCliente && in_array($rol, ['ADMINISTRADOR', 'COMERCIAL','SUPERADMINISTRADOR'], true);
        $comercial = $verComercial ? $this->datosComerciales($empresa) : [];

        // Cuentas de cotización: las gestionan quienes preparan la formación bonificada de los clientes
        $puedeEditarCcc = $esCliente && in_array($rol, ['ADMINISTRADOR', 'COORDINADOR', 'COMERCIAL','SUPERADMINISTRADOR'], true);

        return compact('empresa', 'alumnos', 'puedeVerAlumnos', 'creditoActual', 'verComercial', 'puedeEditarComercial', 'comercial', 'puedeEditarCcc');
    }

    /* ------------------------------------------------------------------ */
    /*  Cuentas de cotización                                              */
    /* ------------------------------------------------------------------ */

    // $datos: ccc, provincia, alta_fundae. Lanza DomainException si el CCC no es válido o ya existe
    public function guardarCcc(Empresa $empresa, array $datos): EmpresaCcc
    {
        $ccc = EmpresaCcc::normalizar($datos['ccc']);
        if ($ccc === null) {
            throw new \DomainException('El código de cuenta de cotización no es válido: son 11 dígitos (provincia, número y 2 de control).');
        }
        if (EmpresaCcc::where('ccc', $ccc)->exists()) {
            throw new \DomainException('Esa cuenta de cotización ya está dada de alta' . (EmpresaCcc::where('ccc', $ccc)->value('empresa_id') == $empresa->id ? ' en esta empresa.' : ' en otra empresa.'));
        }

        return DB::transaction(function () use ($empresa, $ccc, $datos) {
            $cuenta = $empresa->ccc()->create([
                'ccc'         => $ccc,
                'provincia'   => $datos['provincia'] ?? null,
                'alta_fundae' => ($datos['alta_fundae'] ?? 'NO') === 'SI' ? 'SI' : 'NO',
                'activo'      => true,
            ]);

            // Si es la única cuenta, se asigna a los alumnos de la empresa que aún no tenían
            if ($empresa->ccc()->where('activo', true)->count() === 1) {
                CursoAlumno::where('empresa_id', $empresa->id)->whereNull('empresa_ccc_id')->update(['empresa_ccc_id' => $cuenta->id]);
            }

            return $cuenta;
        });
    }

    // Marca la cuenta como dada (o no) de alta en la aplicación de FUNDAE
    public function altaFundaeCcc(EmpresaCcc $cuenta, bool $alta): void
    {
        $cuenta->update(['alta_fundae' => $alta ? 'SI' : 'NO']);
    }

    // Lanza DomainException si algún alumno la usa
    public function borrarCcc(EmpresaCcc $cuenta): void
    {
        if ($cuenta->alumnos()->exists()) {
            throw new \DomainException('No se puede borrar: la usan ' . $cuenta->alumnos()->count() . ' alumnos.');
        }
        $cuenta->delete();
    }

    private function alumnosDeEmpresa(Empresa $empresa): Collection
    {
        return CursoAlumno::where('empresa_id', $empresa->id)->with(['persona', 'curso.formacion'])->get()
            ->sortBy(fn($a) => $a->persona?->primer_apellido . ' ' . $a->persona?->nombre)
            ->values();
    }

    private function datosComerciales(Empresa $empresa): array
    {
        $empresa->load([
            'contactos',
            'comercial',
            'accionesComerciales' => fn($q) => $q->with(['persona', 'contacto'])->orderByDesc('fecha')->limit(50),
        ]);

        return [
            'credito'      => $this->comercial->credito($empresa, today()->year),
            'presupuestos' => $empresa->presupuestos()->with('formacion:id,nombre')->orderByDesc('id')->limit(30)->get(),
            'facturacion'  => $this->facturacion($empresa->id),
            'tipos'        => TipoAccionComercial::opciones(),
        ];
    }

    // [persona_id => nombre] de quienes tienen rol comercial
    public function comerciales(): Collection
    {
        return Persona::whereIn('id', Rol::where('rol', 'COMERCIAL')->join('rol_persona', 'rol_persona.rol_id', '=', 'rol.id')->select('rol_persona.persona_id'))
            ->orderBy('nombre')
            ->get()
            ->mapWithKeys(fn($p) => [$p->id => trim($p->nombre . ' ' . $p->primer_apellido)]);
    }

    // Facturado (emitido, sin anuladas) y pendiente de cobro de una empresa o de todas: [empresa_id => [facturado, pendiente]]
    public function facturacion(?int $empresaId = null): mixed
    {
        // Las rectificativas restan (su total es negativo); las rectificadas cuentan por su importe original
        $cobrado = DB::table('cobro')->selectRaw('factura_id, SUM(importe) c')->groupBy('factura_id');
        $filas = DB::table('factura')
            ->leftJoinSub($cobrado, 'cb', 'cb.factura_id', '=', 'factura.id')
            ->where('factura.estado', '!=', 'BORRADOR')
            ->when($empresaId, fn($q) => $q->where('factura.empresa_id', $empresaId))
            ->selectRaw('factura.empresa_id, SUM(factura.total) facturado, SUM(CASE WHEN factura.estado IN (\'EMITIDA\', \'COBRADA_PARCIAL\') AND factura.total - COALESCE(cb.c, 0) > 0 THEN factura.total - COALESCE(cb.c, 0) ELSE 0 END) pendiente')
            ->groupBy('factura.empresa_id')
            ->get()
            ->keyBy('empresa_id');

        return $empresaId ? ($filas->get($empresaId) ?? (object) ['facturado' => 0, 'pendiente' => 0]) : $filas;
    }

    /* ------------------------------------------------------------------ */
    /*  Formulario                                                         */
    /* ------------------------------------------------------------------ */

    // $empresa: al editar
    public function datosFormulario(?string $rol, ?Empresa $empresa = null): array
    {
        return [
            'rolesDisponibles'   => RolEmpresa::cases(),
            // Por defecto cliente; al editar, los que ya tiene
            'rolesSeleccionados' => $empresa ? $empresa->roles->pluck('rol_empresa')->toArray() : [RolEmpresa::Cliente->value],
            'comerciales'        => $this->comerciales(),
            // Solo los tipos de empresa que puede asignar quien está conectado
            'tipos'              => $this->tiposConTexto($rol),
            'gruposMercantiles'  => GrupoMercantil::orderBy('nombre')->pluck('nombre', 'id'),
        ];
    }

    // [CLIENTE => 'Cliente', ...] con los tipos que ve el rol
    public function tiposConTexto(?string $rol): array
    {
        return collect(Empresa::tiposVisiblesPara($rol))
            ->mapWithKeys(fn($t) => [$t => ucfirst(strtolower($t))])
            ->all();
    }

    /* ------------------------------------------------------------------ */
    /*  Crear, actualizar y eliminar                                       */
    /* ------------------------------------------------------------------ */

    public function crear(array $datos, ?int $personaId = null): Empresa
    {
        $personaId ??= Auth::user()?->persona_id;

        return DB::transaction(function () use ($datos, $personaId) {
            $datos = $this->conGrupo($datos);
            $empresa = Empresa::create(collect($datos)->except('roles')->all());
            $this->sincronizarRoles($empresa, $datos['roles']);

            EmpresaPersonaRegistro::create([
                'tipo_registro' => TipoRegistro::Alta,
                'fecha'         => now()->toDateString(),
                'tiempo'        => now()->format('H:i:s'),
                'empresa_id'    => $empresa->id,
                'persona_id'    => $personaId,
            ]);

            return $empresa;
        });
    }

    public function actualizar(Empresa $empresa, array $datos, ?string $rol, ?int $personaId = null): void
    {
        $personaId ??= Auth::user()?->persona_id;

        DB::transaction(function () use ($empresa, $datos, $rol, $personaId) {
            $roles = $this->rolesFinales($empresa, $datos['roles'], $rol);
            $grupoAnterior = $empresa->grupo_mercantil_id;
            $datos = $this->conGrupo($datos);
            $empresa->update(collect($datos)->except('roles')->all());
            $this->sincronizarRoles($empresa, $roles);
            $this->borrarGrupoVacio($grupoAnterior);

            EmpresaPersonaRegistro::create([
                'tipo_registro' => TipoRegistro::Modificacion,
                'fecha'         => now()->toDateString(),
                'tiempo'        => now()->format('H:i:s'),
                'empresa_id'    => $empresa->id,
                'persona_id'    => $personaId,
            ]);

            if ($rol === TipoRol::Administrador->value) {
                $this->marcarEmpresaCompletada($empresa);
            }
        });
    }

    // Grupo de empresas elegido: 'nuevo' + grupo_nuevo crea el grupo (o usa uno con ese nombre si ya existe)
    private function conGrupo(array $datos): array
    {
        if (! array_key_exists('grupo_mercantil_id', $datos)) {
            return $datos; // alta rápida o API: no se toca
        }
        if ($datos['grupo_mercantil_id'] === 'nuevo') {
            $nombre = trim((string) ($datos['grupo_nuevo'] ?? ''));
            $datos['grupo_mercantil_id'] = GrupoMercantil::firstOrCreate(['nombre' => $nombre])->id;
        }
        $datos['grupo_mercantil_id'] = $datos['grupo_mercantil_id'] ? (int) $datos['grupo_mercantil_id'] : null;
        unset($datos['grupo_nuevo']);

        return $datos;
    }

    // Un grupo sin empresas no sirve para nada
    private function borrarGrupoVacio(?int $grupoId): void
    {
        if ($grupoId && ! Empresa::where('grupo_mercantil_id', $grupoId)->exists()) {
            GrupoMercantil::whereKey($grupoId)->delete();
        }
    }

    // Lanza DomainException si es además de un tipo que quien borra no ve
    // (y QueryException si tiene datos relacionados)
    public function eliminar(Empresa $empresa, ?string $rol): void
    {
        $ocultos = $this->tiposQueNoVe($empresa, $rol);

        // No se borra: se quedaría sin ella otro departamento. Eso lo decide el administrador.
        if ($ocultos) {
            throw new \DomainException(
                'No se puede eliminar «' . $empresa->nombre . '»: también es ' . mb_strtolower(implode(' y ', $ocultos)) . '. Pídeselo al administrador.'
            );
        }

        DB::transaction(function () use ($empresa) {
            // Los roles no son datos: se quitan para que no impidan borrar la empresa
            $empresa->roles()->detach();
            $grupo = $empresa->grupo_mercantil_id;
            $empresa->delete();
            $this->borrarGrupoVacio($grupo);
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Roles de empresa                                                   */
    /* ------------------------------------------------------------------ */

    // Tipos que tiene la empresa y que el rol no ve
    private function tiposQueNoVe(Empresa $empresa, ?string $rol): array
    {
        $visibles = Empresa::tiposVisiblesPara($rol);

        return $empresa->roles->pluck('rol_empresa')->filter()
            ->map(fn($r) => $r->value)
            ->reject(fn($t) => in_array($t, $visibles, true))
            ->values()
            ->all();
    }

    // Lo marcado sustituye a los tipos que ve, y se conservan los que no ve
    private function rolesFinales(Empresa $empresa, array $marcados, ?string $rol): array
    {
        return array_values(array_unique(array_merge($marcados, $this->tiposQueNoVe($empresa, $rol))));
    }

    // Deja a la empresa exactamente con los roles indicados (tabla rol_empresa)
    private function sincronizarRoles(Empresa $empresa, array $roles): void
    {
        $empresa->roles()->sync(
            collect($roles)->map(fn($rol) => Rol::idDeEmpresa($rol))->unique()->all()
        );
    }
    private const CAMPOS_REVISION = [
        'cif'                => 'CIF',
        'direccion'          => 'dirección',
        'codigo_postal'      => 'código postal',
        'municipio'          => 'municipio',
        'provincia'          => 'provincia',
        'email_facturacion'  => 'email de facturación',
        'telefono'           => 'teléfono',
        'total_trabajadores' => 'nº de trabajadores',
    ];

    // Estos son numéricos: solo cuenta como vacío si es NULL (un 0 o un '' no se comparan igual)
    private const CAMPOS_NUMERICOS = ['total_trabajadores'];

    // Empresas activas con algún campo sin rellenar: [['id', 'nombre', 'faltan' => [...]], ...]
    public function incompletas(): Collection
    {
        $campos = array_keys(self::CAMPOS_REVISION);

        return Empresa::where(fn($q) => $q->where('activo', 1)->orWhereNull('activo'))
            ->where(function ($q) use ($campos) {
                foreach ($campos as $c) {
                    $q->orWhereNull($c);
                    if (! in_array($c, self::CAMPOS_NUMERICOS, true)) {
                        $q->orWhere($c, '');
                    }
                }
            })
            ->orderBy('nombre')
            ->get(['id', 'nombre', ...$campos])
            ->map(fn($e) => [
                'id'     => $e->id,
                'nombre' => $e->nombre,
                'faltan' => collect(self::CAMPOS_REVISION)
                    ->filter(fn($texto, $campo) => blank($e->{$campo}))
                    ->values()
                    ->all(),
            ]);
    }
}