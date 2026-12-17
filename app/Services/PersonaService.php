<?php

namespace App\Services;

use App\Models\CreditoFormativo;
use App\Models\Curso;
use App\Models\CursoContacto;
use App\Support\Paginacion;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

use App\Models\Empresa;
use App\Models\Enums\EstadoCurso;
use App\Models\Enums\EstadoRol;
use App\Models\Enums\EstadoUsuario;
use App\Models\Enums\Genero;
use App\Models\Enums\LOPD;
use App\Models\Enums\TipoRegistro;
use App\Models\Enums\TipoRol;
use App\Models\Persona;
use App\Models\PresupuestoPersona;
use App\Models\Rol;
use App\Models\RolPersona;
use App\Models\Usuario;
use App\Models\UsuarioPersonaRegistro;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PersonaService
{
    /* ------------------------------------------------------------------ */
    /*  Usuario conectado                                                  */
    /* ------------------------------------------------------------------ */

    public function rol(?int $personaId): ?string
    {
        return $personaId ? Rol::principal($personaId) : null;
    }

    public function esAdmin(?int $personaId): bool
    {
        return $this->rol($personaId) === TipoRol::Administrador->value;
    }

    public function nombreCompleto(?int $personaId): string
    {
        $persona = $personaId ? Persona::select('nombre', 'primer_apellido', 'segundo_apellido')->find($personaId) : null;

        return collect([$persona?->nombre, $persona?->primer_apellido, $persona?->segundo_apellido])
            ->filter()
            ->implode(' ');
    }

    // ['rol', 'nombre'] o null si la persona no tiene rol o no existe
    public function datosAcceso(?int $personaId): ?array
    {
        $rol = $this->rol($personaId);

        if (! $rol || ! Persona::whereKey($personaId)->exists()) {
            return null;
        }

        return ['rol' => $rol, 'nombre' => $this->nombreCompleto($personaId)];
    }
    // Solo administrador y coordinador ven los datos personales (igual que en la vista de curso)
    public function puedeVerPersonas(?int $personaId): bool
    {
        return in_array($this->rol($personaId), [TipoRol::Administrador->value,TipoRol::SuperAdministrador->value, TipoRol::Coordinador->value], true);
    }

    // Datos de la vista persona.visualizar
    public function datosVisualizar(Persona $persona, ?int $conectadoId): array
    {
        $persona->load([
            'usuario',
            'roles',
            'cursoAlumno.curso.formacion',
            'cursoDocentes.curso.formacion',
        ]);

        return [
            'persona' => $persona,
            'rol'     => $this->rol($conectadoId),
            'nombre'  => $this->nombreCompleto($conectadoId),
        ];
    }
    /* ------------------------------------------------------------------ */
    /*  Consultas y formularios                                            */
    /* ------------------------------------------------------------------ */

    public function listar(): Collection
    {
        return Persona::all();
    }

    // Listado de la vista persona.indice con los filtros de la barra (sigue sin paginar, como antes).
    // listar() se queda igual porque también lo usa la API.
    public function listado(array $filtros = []): LengthAwarePaginator
    {
        $f = $filtros + ['buscar' => '', 'rolFiltro' => '', 'acceso' => '', 'genero' => '', 'lopd' => ''];

        return Persona::query()
            // Persona: nombre, apellidos, nombre completo, DNI, NIE o email
            ->when($f['buscar'] !== '', fn($q) => $q->where(fn($w) => $w
                ->where('nombre', 'like', "%{$f['buscar']}%")
                ->orWhere('primer_apellido', 'like', "%{$f['buscar']}%")
                ->orWhere('segundo_apellido', 'like', "%{$f['buscar']}%")
                ->orWhereRaw("CONCAT_WS(' ', nombre, primer_apellido, segundo_apellido) LIKE ?", ["%{$f['buscar']}%"])
                ->orWhere('DNI', 'like', "%{$f['buscar']}%")
                ->orWhere('NIE', 'like', "%{$f['buscar']}%")
                ->orWhere('email', 'like', "%{$f['buscar']}%")))
            ->when($f['rolFiltro'] !== '', fn($q) => $q->whereHas('roles', fn($r) => $r->where('rol.rol', $f['rolFiltro'])))
            // Acceso: si tiene usuario para entrar en el ERP
            ->when($f['acceso'] === 'si', fn($q) => $q->whereHas('usuario'))
            ->when($f['acceso'] === 'no', fn($q) => $q->whereDoesntHave('usuario'))
            ->when($f['genero'] !== '', fn($q) => $q->where('genero', $f['genero']))
            ->when($f['lopd'] !== '', fn($q) => $q->where('LOPD', $f['lopd']))
            ->orderBy('primer_apellido')->orderBy('segundo_apellido')->orderBy('nombre')
            ->paginate(Paginacion::POR_PAGINA)
            ->withQueryString();
    }

    // Filtros de la barra del listado, ya limpios (lo que no es válido se ignora)
    public function filtrosDe(Request $request): array
    {
        return [
            'buscar'    => trim((string) $request->query('buscar', '')),
            'rolFiltro' => TipoRol::tryFrom((string) $request->query('rol', ''))?->value ?? '',
            'acceso'    => in_array($request->query('acceso'), ['si', 'no'], true) ? $request->query('acceso') : '',
            'genero'    => Genero::tryFrom((string) $request->query('genero', ''))?->value ?? '',
            'lopd'      => LOPD::tryFrom((string) $request->query('lopd', ''))?->value ?? '',
        ];
    }

    // Opciones de los desplegables de la barra de filtros
    public function opcionesFiltro(): array
    {
        return [
            'rolesFiltro'   => collect(TipoRol::cases())->mapWithKeys(fn($r) => [$r->value => ucfirst(strtolower($r->value))]),
            'generosFiltro' => collect(Genero::cases())->mapWithKeys(fn($g) => [$g->value => ucfirst(strtolower($g->value))]),
        ];
    }

    // Desplegables del formulario de alta
    public function datosAlta(string $rol): array
    {
        return $this->opcionesFormulario() + $this->listasVinculo() + [
            'empresas' => Empresa::visiblesPara($rol)->orderBy('nombre')->pluck('nombre', 'id'),
        ];
    }

    private function listaNombres($query)
    {
        return $query->orderBy('nombre')->orderBy('primer_apellido')
            ->get(['id', 'nombre', 'primer_apellido', 'segundo_apellido'])
            ->mapWithKeys(fn(Persona $p) => [$p->id => $p->nombre_completo]);
    }

    // Datos del formulario de edición de una persona
    public function datosEdicion(Persona $persona, ?int $conectadoId): array
    {
        $rol = $this->rol($conectadoId);
        $rolUsuario = Rol::principal($persona->id);

        return $this->opcionesFormulario() + $this->listasVinculo($persona) + [
            'persona'       => $persona,
            'rol'           => $rol,
            'nombre'        => $this->nombreCompleto($conectadoId),
            'esAdmin'       => $rol === TipoRol::Administrador->value,
            'usuarioActual' => $persona->usuario,
            'rolUsuario'    => $rolUsuario,
            'editandoAdmin' => $rolUsuario === TipoRol::Administrador->value,
        ];
    }
    private function listasVinculo(?Persona $persona = null): array
    {
        $actual = $persona?->persona_id; // al editar: la persona que ya tiene asignada
        $propia = $persona?->id;         // al editar: que no se ofrezca a sí misma
        $baja   = EstadoRol::Baja->value;
        $anteriorId = Persona::find($datosPersona['persona_id'] ?? null)?->persona_id;

        if ($anteriorId && $anteriorId != $persona->id) {
            $this->traspasarContactos($anteriorId, $persona->id);
        }
        return [
            // Coordinadores sin id en persona_id
            'coordinadoresLibres' => $this->listaNombres(
                Persona::conRol(TipoRol::Coordinador->value)
                    ->when($propia, fn($q) => $q->whereKeyNot($propia))
                    ->where(fn($q) => $q->whereNull('persona_id')
                        ->when($actual, fn($q) => $q->orWhere('id', $actual)))
            ),

            // Comerciales sin persona_id, o cuyo coordinador está de baja o no les tiene en su persona_id
            'comercialesLibres' => $this->listaNombres(
                Persona::conRol(TipoRol::Comercial->value)
                    ->when($propia, fn($q) => $q->whereKeyNot($propia))
                    ->where(fn($q) => $q->whereNull('persona_id')
                        ->orWhereNotExists(fn($sub) => $sub
                            ->from('persona as c')
                            ->whereColumn('c.id', 'persona.persona_id')
                            ->whereColumn('c.persona_id', 'persona.id')
                            ->whereExists(fn($r) => $r
                                ->from('rol_persona as rp')
                                ->whereColumn('rp.persona_id', 'c.id')
                                ->where('rp.estado', '!=', $baja)))
                        ->when($actual, fn($q) => $q->orWhere('id', $actual)))
            ),
        ];
    }
    private function traspasarContactos(int $anteriorId, int $nuevoId): void
    {
        $yaTieneNuevo = CursoContacto::where('persona_id', $nuevoId)
            ->whereNull('baja')
            ->pluck('curso_id');

        CursoContacto::where('persona_id', $anteriorId)
            ->whereNull('baja')
            ->whereNotIn('curso_id', $yaTieneNuevo)
            ->whereHas('curso', fn($q) => $q->where(
                fn($w) => $w
                    ->enEstado(EstadoCurso::NoIniciado)
                    ->orWhere(fn($x) => $x->enEstado(EstadoCurso::EnProceso))
            ))
            ->get()
            ->each(fn(CursoContacto $c) => $c->replicate()
                ->fill(['persona_id' => $nuevoId, 'baja' => null])
                ->save());

        CursoContacto::where('persona_id', $anteriorId)
            ->whereNull('baja')
            ->update(['baja' => today()]);

        CreditoFormativo::where('persona_id', $anteriorId)
            ->where('año', today()->year)
            ->update(['persona_id' => $nuevoId]);

        $presupuestosNuevo = PresupuestoPersona::where('persona_id', $nuevoId)
            ->whereNull('baja')
            ->pluck('presupuesto_id');

        // Presupuestos cuyo curso ya está finalizado o cancelado: no se heredan
        $presupuestosCerrados = Curso::whereNotNull('presupuesto_id')
            ->where(fn($w) => $w
                ->enEstado(EstadoCurso::Finalizado)
                ->orWhere(fn($x) => $x->enEstado(EstadoCurso::Cancelado)))
            ->pluck('presupuesto_id');

        PresupuestoPersona::where('persona_id', $anteriorId)
            ->whereNull('baja')
            ->whereNotIn('presupuesto_id', $presupuestosNuevo)
            ->whereNotIn('presupuesto_id', $presupuestosCerrados)
            ->get()
            ->each(fn(PresupuestoPersona $p) => $p->replicate()
                ->fill(['persona_id' => $nuevoId, 'baja' => null])
                ->save());

        PresupuestoPersona::where('persona_id', $anteriorId)
            ->whereNull('baja')
            ->update(['baja' => today()]);
    }
    private function opcionesFormulario(): array
    {
        $opciones = fn(array $casos) => collect($casos)->mapWithKeys(fn($c) => [$c->value => ucfirst(strtolower($c->value))]);

        return [
            'generos' => $opciones(Genero::cases()),
            'lopd'    => $opciones(LOPD::cases()),
        ];
    }

    // Roles que se pueden asignar (todos los de acceso menos administrador)
    public function rolesAsignables(): array
    {
        return array_values(array_diff(Rol::ROLES_DE_ACCESO, [TipoRol::Administrador->value]));
    }

    /* ------------------------------------------------------------------ */
    /*  Crear, actualizar y eliminar                                       */
    /* ------------------------------------------------------------------ */

    // Persona sin acceso a la aplicación
    public function crear(array $datos): Persona
    {
        return Persona::create($datos);
    }

    // Alta desde el formulario. $acceso: ['usuario', 'contrasena', 'rol_usuario'] o null
    public function crearConAcceso(array $datosPersona, ?array $acceso): Persona
    {
        return DB::transaction(function () use ($datosPersona, $acceso) {
            $this->comprobarDocumentoUnico($datosPersona);

            if ($acceso && Usuario::where('usuario', $acceso['usuario'])->exists()) {
                throw ValidationException::withMessages(['usuario' => 'Ese nombre de usuario ya está en uso.']);
            }

            $persona   = $this->crear($datosPersona);
            $vinculoId = $datosPersona['persona_id'] ?? null;

            if ($vinculoId) {
                // Coordinador nuevo vinculado a un comercial: hereda lo del coordinador anterior del comercial.
                // Tiene que ir ANTES de actualizar el persona_id del comercial.
                if (($acceso['rol_usuario'] ?? null) === TipoRol::Coordinador->value) {
                    $anteriorId = Persona::whereKey($vinculoId)->value('persona_id');

                    if ($anteriorId && $anteriorId != $persona->id) {
                        $this->traspasarContactos($anteriorId, $persona->id);
                    }
                }

                // El elegido guarda la id de la nueva persona
                Persona::whereKey($vinculoId)->update(['persona_id' => $persona->id]);
            }

            if ($acceso) {
                Usuario::crearParaPersona($persona, $acceso['usuario'], $acceso['contrasena'], $acceso['rol_usuario']);
            }

            return $persona;
        });
    }

    // Actualiza solo los datos de la persona
    public function actualizar(Persona $persona, array $datos): Persona
    {
        $this->comprobarDocumentoUnico($datos, $persona);
        $persona->update($datos);

        return $persona;
    }

    // Actualiza la persona y, si se gestiona su acceso, su usuario y su rol de acceso.
    // $acceso: datos del usuario, o null si se le quita el acceso
    public function actualizarConAcceso(Persona $persona, array $datosPersona, bool $gestionaAcceso, ?array $acceso): void
    {
        DB::transaction(function () use ($persona, $datosPersona, $gestionaAcceso, $acceso) {
            $usuarioActual = $persona->usuario;
            $nuevoId = $datosPersona['persona_id'] ?? null;

            // Si es un comercial que cambia de coordinador, sus cursos abiertos y créditos del año pasan al nuevo
            $this->traspasarAlNuevoCoordinador($persona, $nuevoId);

            // Primero el vínculo comercial ↔ coordinador, con el persona_id anterior aún en $persona
            $this->actualizarVinculo($persona, $nuevoId);

            $this->actualizar($persona, $datosPersona);
            UsuarioPersonaRegistro::create([
                'tipo_registro' => TipoRegistro::Modificacion,
                'fecha'         => now()->toDateString(),
                'tiempo'        => now()->format('H:i:s'),
                'usuario_id'    => Auth::id(),      // quién hace el cambio
                'persona_id'    => $persona->id,    // a quién se modifica
            ]);
            
            if (! $gestionaAcceso) {
                return;
            }

            if ($acceso) {
                $datosUsuario = ['usuario' => $acceso['usuario']];
                if (! empty($acceso['contrasena'])) {
                    $datosUsuario['contrasena'] = $acceso['contrasena']; // el cast 'hashed' la cifra
                }

                Usuario::updateOrCreate(['persona_id' => $persona->id], $datosUsuario);

                // Sustituye su rol de acceso por el elegido
                $this->quitarRolesDeAcceso($persona);
                RolPersona::create([
                    'persona_id' => $persona->id,
                    'rol_id'     => Rol::idDePersona($acceso['rol_usuario']),
                ]);
            } elseif ($usuarioActual) {
                // Ha pasado a "No": se le quita el acceso
                $usuarioActual->delete();
                $this->quitarRolesDeAcceso($persona);
            }
        });
    }
    private function actualizarVinculo(Persona $persona, ?int $nuevoId): void
    {
        $anteriorId = Persona::find($datosPersona['persona_id'] ?? null)?->persona_id;

        if ($anteriorId && $anteriorId != $persona->id) {
            $this->traspasarContactos($anteriorId, $persona->id);
        }

        // Soltar a la persona con la que estaba vinculada
        if ($anteriorId) {
            Persona::whereKey($anteriorId)
                ->where('persona_id', $persona->id)
                ->update(['persona_id' => null]);
        }

        // Guardar el nuevo valor (o null) en la persona editada
        $persona->update(['persona_id' => $nuevoId]);

        if ($nuevoId) {
            // Si alguien más apuntaba a la nueva persona, se le suelta
            Persona::where('persona_id', $nuevoId)
                ->whereKeyNot($persona->id)
                ->update(['persona_id' => null]);

            // La nueva persona guarda la id de la editada
            Persona::whereKey($nuevoId)->update(['persona_id' => $persona->id]);
        }
    }
    private function traspasarAlNuevoCoordinador(Persona $persona, ?int $nuevoId): void
    {
        if (! $nuevoId || $persona->persona_id == $nuevoId) {
            return;
        }

        $persona->loadMissing('roles');
        $esComercial   = $persona->roles->contains(fn($r) => $r->rol === TipoRol::Comercial);
        $esCoordinador = $persona->roles->contains(fn($r) => $r->rol === TipoRol::Coordinador);

        if ($esComercial) {
            // Comercial: pasa de su coordinador actual al elegido
            $anteriorId  = $persona->persona_id;
            $coordinador = $nuevoId;
        } elseif ($esCoordinador) {
            // Coordinador: hereda del coordinador que tenía el comercial elegido
            $anteriorId  = Persona::whereKey($nuevoId)->value('persona_id');
            $coordinador = $persona->id;
        } else {
            return;
        }

        if (! $anteriorId || $anteriorId == $coordinador) {
            return;
        }

        $this->traspasarContactos($anteriorId, $coordinador);
    }
    // Lanza DomainException si no está permitido (y QueryException si tiene datos asociados)
    public function eliminar(Persona $persona, int $conectadoId): void
    {
        if ((int) $persona->id === $conectadoId) {
            throw new \DomainException('No puedes eliminar tu propia persona.');
        }

        if ($this->esAdmin($persona->id)) {
            throw new \DomainException('No se puede eliminar a un administrador.');
        }

        DB::transaction(function () use ($persona) {
            $persona->usuario()?->delete();
            RolPersona::where('persona_id', $persona->id)->delete();
            $persona->delete();
        });
    }

    // Se añade a los que ya tenga (tabla rol_persona); no se repite
    public function asignarRol(Persona $persona, string $rol): void
    {
        $persona->roles()->syncWithoutDetaching([Rol::idDePersona($rol)]);
    }

    // Separa los campos del usuario de los de la persona
    public function soloPersona(array $datos): array
    {
        return Arr::except($datos, ['es_usuario', 'usuario', 'contrasena', 'rol_usuario']);
    }

    // DOCENTE y ALUMNO no se tocan
    private function quitarRolesDeAcceso(Persona $persona): void
    {
        $ids = Rol::whereIn('rol', Rol::ROLES_DE_ACCESO)->pluck('id');

        RolPersona::where('persona_id', $persona->id)->whereIn('rol_id', $ids)->delete();
    }
    private function comprobarDocumentoUnico(array $datos, ?Persona $persona = null): void
    {
        foreach (['DNI', 'NIE'] as $campo) {
            if (empty($datos[$campo])) {
                continue;
            }

            $existe = Persona::where($campo, $datos[$campo])
                ->when($persona, fn($q) => $q->whereKeyNot($persona->getKey()))
                ->exists();

            if ($existe) {
                throw ValidationException::withMessages([$campo => "Ya existe una persona con ese {$campo}."]);
            }
        }
    }
    public function darDeBaja(Persona $persona, ?int $usuarioId = null): void
    {
        $persona->loadMissing('roles');

        $esCoordinador = $persona->roles->contains(fn($r) => $r->rol === TipoRol::Coordinador);
        $esComercial   = $persona->roles->contains(fn($r) => $r->rol === TipoRol::Comercial);

        // Quien ejecuta la baja (por defecto, el usuario autenticado)
        $usuarioId ??= Auth::id();

        DB::transaction(function () use ($persona, $esCoordinador, $esComercial, $usuarioId) {
            RolPersona::where('persona_id', $persona->id)
                ->update(['estado' => EstadoRol::Baja->value]);

            $persona->usuario?->update(['estado_usuario' => EstadoUsuario::Baja]);

            if ($esComercial) {
                $this->quitarVinculo($persona, ambosLados: true);
            } elseif ($esCoordinador) {
                $this->quitarVinculo($persona, ambosLados: false);
                $this->darDeBajaEnCursosCerrados($persona);
            }

            UsuarioPersonaRegistro::create([
                'tipo_registro' => 'baja',          // o tu enum/constante, p. ej. TipoRegistro::Baja->value
                'fecha'         => now()->toDateString(),
                'tiempo'        => now()->format('H:i:s'),
                'usuario_id'    => $usuarioId,      // quién realiza la baja
                'persona_id'    => $persona->id,    // a quién se da de baja
            ]);
        });
    }


    private function quitarVinculo(Persona $persona, bool $ambosLados): void
    {
        if ($ambosLados) {
            Persona::where('persona_id', $persona->id)->update(['persona_id' => null]);
        }

        if ($persona->persona_id !== null) {
            $persona->update(['persona_id' => null]);
        }
    }
    private function darDeBajaEnCursosCerrados(Persona $persona): void
    {
        CursoContacto::where('persona_id', $persona->id)
            ->whereNull('baja')
            ->whereHas('curso', fn($q) => $q
                ->where(fn($w) => $w->enEstado(EstadoCurso::Finalizado))
                ->orWhere(fn($w) => $w->enEstado(EstadoCurso::Cancelado)))
            ->update(['baja' => today()]);
    }
    public function darDeAlta(Persona $persona, ?int $usuarioId = null): void
    {
        // Quien ejecuta el alta (por defecto, el usuario autenticado)
        $usuarioId ??= Auth::id();

        DB::transaction(function () use ($persona, $usuarioId) {
            RolPersona::where('persona_id', $persona->id)
                ->update(['estado' => EstadoRol::Alta->value]);

            $persona->usuario?->update(['estado_usuario' => EstadoUsuario::Alta]);

            UsuarioPersonaRegistro::create([
                'tipo_registro' => 'alta',          // o tu enum/constante, p. ej. TipoRegistro::Alta->value
                'fecha'         => now()->toDateString(),
                'tiempo'        => now()->format('H:i:s'),
                'usuario_id'    => $usuarioId,      // quién realiza el alta
                'persona_id'    => $persona->id,    // a quién se da de alta
            ]);
        });
    }
}
