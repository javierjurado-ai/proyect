<?php

namespace App\Services;

use App\Support\Paginacion;
use App\Models\AreaProfesional;
use App\Models\ComunicacionFundae;
use App\Models\Curso;
use App\Models\Empresa;
use App\Models\Enums\Modalidad;
use App\Models\Enums\NivelFormacion;
use App\Models\Enums\TipoRegistro;
use App\Models\Formacion;
use App\Models\FormacionPersonaRegistro;
use App\Models\Persona;
use App\Models\Presupuesto;
use App\Models\Rol;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use DomainException;
use Illuminate\Support\Facades\Auth;

/**
 * Listado, alta, edición y baja de las formaciones.
 *
 * Si la BD impide borrar (cursos asociados por clave foránea), eliminar() deja pasar la QueryException.
 */
class FormacionService
{
    /* ------------------------------------------------------------------ */
    /*  Consulta                                                           */
    /* ------------------------------------------------------------------ */

    // Listado de la vista formacion.indice, con el número de cursos de cada una.
    // $filtros sale de filtrosDe(); sin filtros devuelve el listado completo, como antes.
    public function paginar(array $filtros = []): LengthAwarePaginator
    {
        $f = $filtros + [
            'formacionNombre' => '',
            'codigoAccion' => '',
            'activo' => '',
            'fInicio' => '',
            'fFin' => '',
            'empresaFormadora' => '',
            'modalidad' => ''
        ];

        // Filtros de sus cursos: sale la formación si tiene algún curso que los cumpla
        $hayFiltroCurso = $f['fInicio'] !== '' || $f['fFin'] !== '' || $f['empresaFormadora'] !== '' || $f['modalidad'] !== '';

        return Formacion::withCount('cursos')
            ->when($f['formacionNombre'] !== '', fn($q) => $q->where('nombre', 'like', "%{$f['formacionNombre']}%"))
            ->when($f['codigoAccion'] !== '', fn($q) => $q->where('codigo_accion', 'like', "%{$f['codigoAccion']}%"))
            ->when($f['activo'] !== '', fn($q) => $q->where('activo', (int) $f['activo']))
            ->when($hayFiltroCurso, fn($q) => $q->whereHas('cursos', function ($c) use ($f) {
                // Mismo criterio de fechas que en Cursos: el curso se solapa con el periodo
                $c->when($f['fInicio'] !== '', fn($s) => $s->whereDate('fecha_fin', '>=', $f['fInicio']))
                    ->when($f['fFin'] !== '', fn($s) => $s->whereDate('fecha_inicio', '<=', $f['fFin']))
                    ->when($f['empresaFormadora'] !== '', fn($s) => $s->whereHas('empresa', fn($e) => $e->where('nombre', 'like', "%{$f['empresaFormadora']}%")))
                    ->when($f['modalidad'] !== '', fn($s) => $s->where('modalidad', $f['modalidad']));
            }))
            ->orderBy('nombre')
            ->paginate(Paginacion::POR_PAGINA)
            ->withQueryString();
    }

    // Filtros de la barra del listado, ya limpios (lo que no es válido se ignora)
    public function filtrosDe(Request $request): array
    {
        return [
            'formacionNombre'  => trim((string) $request->query('formacion_nombre', '')),
            'codigoAccion'     => trim((string) $request->query('codigo_accion', '')),
            'activo'           => in_array($request->query('activo'), ['1', '0'], true) ? $request->query('activo') : '',
            'fInicio'          => trim((string) $request->query('fecha_inicio', '')),
            'fFin'             => trim((string) $request->query('fecha_fin', '')),
            'empresaFormadora' => trim((string) $request->query('empresa_formadora', '')),
            'modalidad'        => Modalidad::tryFrom((string) $request->query('modalidad', ''))?->value ?? '',
        ];
    }

    // Opciones de los desplegables de la barra de filtros
    public function opcionesFiltro(): array
    {
        return [
            'formacionesFiltro' => Formacion::orderBy('nombre')->pluck('nombre'),
            'empresasFiltro'    => Empresa::whereHas('cursos')->orderBy('nombre')->pluck('nombre'),
            'modalidadesFiltro' => collect(Modalidad::cases())
                ->mapWithKeys(fn($m) => [$m->value => ucfirst(strtolower($m->value))]),
        ];
    }

    public function listar(): Collection
    {
        return Formacion::all();
    }

    public function buscar($id): ?Formacion
    {
        return Formacion::find($id);
    }

    /**
     * Ficha de la formación: la acción con su área, sus cursos (grupos) y sus presupuestos.
     * null si no existe.
     */
    public function datosFicha($id): ?array
    {
        $formacion = Formacion::with('areaProfesional')->find($id);
        if (! $formacion) {
            return null;
        }

        $cursos = $formacion->cursos()
            ->with(['empresa:id,nombre', 'empresas:id,nombre'])
            ->orderByDesc('fecha_inicio')
            ->get();

        $presupuestos = Presupuesto::with('empresa:id,nombre')
            ->where('formacion_id', $formacion->id)
            ->orderByDesc('id')
            ->get();

        return compact('formacion', 'cursos', 'presupuestos');
    }

    // [rol, nombre completo] de quien entra; null si no tiene rol o no existe su persona
    public function rolYNombre(?int $personaId): ?array
    {
        $rol     = $personaId ? Rol::principal($personaId) : null;
        $persona = $personaId ? Persona::select('nombre', 'primer_apellido', 'segundo_apellido')->find($personaId) : null;

        if (! $rol || ! $persona) {
            return null;
        }

        $nombre = collect([$persona->nombre, $persona->primer_apellido, $persona->segundo_apellido])->filter()->implode(' ');

        return [$rol, $nombre];
    }

    /* ------------------------------------------------------------------ */
    /*  Crear, actualizar y eliminar                                       */
    /* ------------------------------------------------------------------ */

    public function crear(array $datos, ?int $personaId = null): Formacion
    {
        // Persona que crea la formación (por defecto, la del usuario autenticado)
        $personaId ??= Auth::user()?->persona?->id;

        return DB::transaction(function () use ($datos, $personaId) {
            $formacion = Formacion::create($this->normalizar($datos));

            FormacionPersonaRegistro::create([
                'tipo_registro' => TipoRegistro::Alta,              // o tu enum, p. ej. TipoRegistro::Alta->value
                'fecha'         => now()->toDateString(),
                'tiempo'        => now()->format('H:i:s'),
                'formacion_id'  => $formacion->id,
                'persona_id'    => $personaId,          // quién la crea
            ]);

            return $formacion;
        });
    }

    /**
     * Actualiza la acción y pasa sus datos a los grupos que siguen abiertos.
     * Si algún grupo ya tiene el inicio comunicado a FUNDAE, no deja cambiar el código, la modalidad,
     * el nivel ni las horas (lanza DomainException): para eso hay que crear otra acción.
     */
    public function actualizar(Formacion $formacion, array $datos, ?int $personaId = null): Formacion
    {
        $datos = $this->normalizar($datos, $formacion);

        // Persona que actualiza la formación (por defecto, la del usuario autenticado)
        $personaId ??= Auth::user()?->persona?->id;

        return DB::transaction(function () use ($formacion, $datos, $personaId) {
            // Grupos que coinciden con la acción tal como está ahora (antes del cambio)
            $abiertos = $formacion->cursos()->whereNull('cerrado_at')->whereNull('cancelado_at')->get();
            $coinciden = $abiertos->filter(fn(Curso $c) => $formacion->coincideCon($c))->pluck('id');

            $formacion->fill($datos);
            $claves = ['codigo_accion', 'modalidad', 'nivel', 'horas_presenciales', 'horas_teleformacion'];
            $cambiaClave = collect($claves)->contains(fn($c) => $formacion->isDirty($c));

            if ($cambiaClave && $this->tieneGruposComunicados($formacion)) {
                throw new DomainException('Esta acción ya tiene grupos comunicados a FUNDAE: no se puede cambiar su código, modalidad, nivel ni horas. Crea una acción nueva.');
            }

            $formacion->save();

            // Los grupos abiertos heredan los datos de la acción. Modalidad, nivel y horas solo los que ya
            // coincidían con ella: un grupo distinto (de antes de este cambio) no se transforma en silencio
            $heredados = $formacion->datosParaGrupo();
            $soloTextos = array_intersect_key($heredados, array_flip(['codigo_accion', 'objetivos', 'contenido']));
            $abiertos->each(fn(Curso $c) => $c->update($coinciden->contains($c->id) ? $heredados : $soloTextos));

            FormacionPersonaRegistro::create([
                'tipo_registro' => TipoRegistro::Modificacion,      // o tu enum, p. ej. TipoRegistro::Modificacion->value
                'fecha'         => now()->toDateString(),
                'tiempo'        => now()->format('H:i:s'),
                'formacion_id'  => $formacion->id,
                'persona_id'    => $personaId,          // quién la actualiza
            ]);

            return $formacion;
        });
    }

    public function eliminar(Formacion $formacion): void
    {
        $formacion->delete();
    }

    // Grupos de la acción con la comunicación de inicio ya enviada
    private function tieneGruposComunicados(Formacion $formacion): bool
    {
        return ComunicacionFundae::whereIn('curso_id', $formacion->cursos()->select('id'))
            ->where('tipo', 'INICIO')->whereNotNull('fecha_envio')->exists();
    }

    // Horas según la modalidad (la que no toca, vacía) y horas totales = suma
    private function normalizar(array $datos, ?Formacion $actual = null): array
    {
        $modalidad = $datos['modalidad'] ?? $actual?->modalidad?->value;
        if (array_key_exists('horas_presenciales', $datos) || array_key_exists('horas_teleformacion', $datos) || $modalidad) {
            $pres = $modalidad === Modalidad::Teleformacion->value ? null : ($datos['horas_presenciales'] ?? null);
            $tele = $modalidad === Modalidad::Presencial->value ? null : ($datos['horas_teleformacion'] ?? null);
            $datos['horas_presenciales'] = $pres !== null && $pres !== '' ? $pres : null;
            $datos['horas_teleformacion'] = $tele !== null && $tele !== '' ? $tele : null;
            if ($datos['horas_presenciales'] !== null || $datos['horas_teleformacion'] !== null) {
                $datos['horas_totales'] = (float) $datos['horas_presenciales'] + (float) $datos['horas_teleformacion'];
            }
        }
        if (array_key_exists('codigo_accion', $datos)) {
            $datos['codigo_accion'] = $datos['codigo_accion'] === null || trim((string) $datos['codigo_accion']) === '' ? null : trim((string) $datos['codigo_accion']);
        }

        return $datos;
    }

    /* ------------------------------------------------------------------ */
    /*  Validación                                                         */
    /* ------------------------------------------------------------------ */

    // Datos de la acción formativa. $ignorarId: la formación que se edita (para el código único)
    public static function reglas(?int $ignorarId = null): array
    {
        return [
            'nombre'              => 'required|string|max:100',
            'codigo_accion'       => ['nullable', 'string', 'max:45', Rule::unique('formacion', 'codigo_accion')->ignore($ignorarId)],
            'area_profesional_id' => ['required', 'integer', Rule::exists('area_profesional', 'id')],
            'grupo_accion'        => ['nullable', 'regex:/^[0-9]{3}-[0-9]{2}$/'],
            'modalidad'           => ['required', Rule::enum(Modalidad::class)],
            'nivel'               => ['required', Rule::enum(NivelFormacion::class)],
            'horas_presenciales'  => 'nullable|numeric|min:0|max:9999.99|required_if:modalidad,PRESENCIAL,MIXTA',
            'horas_teleformacion' => 'nullable|numeric|min:0|max:9999.99|required_if:modalidad,TELEFORMACION,MIXTA',
            'objetivos'           => 'required|string|max:500',
            'contenidos'          => 'required|string|max:1000',
            'activo'              => 'nullable|boolean',
        ];
    }

    public static function mensajes(): array
    {
        return [
            'codigo_accion.unique'            => 'Ya hay otra acción formativa con ese código.',
            'area_profesional_id.required'    => 'Elige el área profesional de la acción.',
            'grupo_accion.regex'              => 'El grupo de acciones tiene el formato 000-00 (tres cifras, guion y dos cifras).',
            'horas_presenciales.required_if'  => 'Indica las horas presenciales para esta modalidad.',
            'horas_teleformacion.required_if' => 'Indica las horas de teleformación para esta modalidad.',
        ];
    }

    // Opciones para el formulario: áreas profesionales, modalidades y niveles
    public function opcionesFormulario(): array
    {
        return [
            'areas'       => AreaProfesional::orderBy('codigo')->get()->mapWithKeys(fn($a) => [$a->id => $a->codigo . ' · ' . $a->descripcion])->all(),
            'modalidades' => ['PRESENCIAL' => 'Presencial', 'TELEFORMACION' => 'Teleformación', 'MIXTA' => 'Mixta'],
            'niveles'     => collect(NivelFormacion::cases())->mapWithKeys(fn($n) => [$n->value => $n->texto()])->all(),
        ];
    }
}
