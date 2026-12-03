<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\Enums\LOPD;
use App\Models\PeticionProducto;
use App\Models\RecibiMaterial;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Material que se queda el alumno (manuales, cuadernos, kits).
 *
 * El material sale de los pedidos del curso: líneas NO retornables ya servidas.
 * FUNDAE pide el registro de la recepción: se marca qué alumno lo ha recibido
 * y se guarda la hoja de recibí firmada.
 */
class MaterialAlumnosService
{
    // [['nombre', 'codigo', 'servido']] del material no retornable servido para el curso
    public function material(Curso $curso): Collection
    {
        return PeticionProducto::with('articulo')
            ->whereHas('peticionLogistica', fn ($q) => $q->where('curso_id', $curso->id)
                ->whereNull('almacen_destino_id')->where('estado', '!=', 'CANCELADA'))
            ->where('cantidad_servida', '>', 0)
            ->where(fn ($q) => $q->whereNull('articulo_id')
                ->orWhereHas('articulo', fn ($a) => $a->where('retornable', LOPD::No->value)))
            ->get()
            ->groupBy(fn ($l) => $l->articulo_id ?? 'p:' . mb_strtolower($l->producto))
            ->map(fn ($g) => [
                'nombre'  => $g->first()->articulo?->nombre ?? $g->first()->producto,
                'codigo'  => $g->first()->articulo?->codigo,
                'servido' => (int) $g->sum('cantidad_servida'),
            ])
            ->sortBy('nombre')->values();
    }

    // Alumnos matriculados (con persona y empresa), por apellidos
    public function alumnos(Curso $curso): Collection
    {
        return CursoAlumno::with(['persona', 'empresa'])->where('curso_id', $curso->id)->get()
            ->filter(fn ($a) => $a->persona)
            ->sortBy(fn ($a) => mb_strtolower($a->persona->primer_apellido . ' ' . $a->persona->segundo_apellido . ' ' . $a->persona->nombre))
            ->values();
    }

    // Situación de varios cursos de una vez: [curso_id => ['alumnos', 'entregados', 'recibis']]
    public function situacion(Collection $cursoIds): array
    {
        $alumnos = DB::table('curso_alumno')->whereIn('curso_id', $cursoIds)->selectRaw('curso_id, COUNT(*) AS n')->groupBy('curso_id')->pluck('n', 'curso_id');
        $entregados = DB::table('entrega_material as e')
            ->join('curso_alumno as ca', fn ($j) => $j->on('ca.curso_id', '=', 'e.curso_id')->on('ca.persona_id', '=', 'e.persona_id'))
            ->whereIn('e.curso_id', $cursoIds)->selectRaw('e.curso_id, COUNT(DISTINCT e.persona_id) AS n')->groupBy('e.curso_id')->pluck('n', 'e.curso_id');
        $recibis = RecibiMaterial::whereIn('curso_id', $cursoIds)->selectRaw('curso_id, COUNT(*) AS n')->groupBy('curso_id')->pluck('n', 'curso_id');

        return $cursoIds->mapWithKeys(fn ($id) => [$id => [
            'alumnos'    => (int) ($alumnos[$id] ?? 0),
            'entregados' => (int) ($entregados[$id] ?? 0),
            'recibis'    => (int) ($recibis[$id] ?? 0),
        ]])->all();
    }

    // Cursos a los que se ha servido material no retornable
    public function cursosConMaterial(): Collection
    {
        $ids = PeticionProducto::where('cantidad_servida', '>', 0)
            ->where(fn ($q) => $q->whereNull('articulo_id')->orWhereHas('articulo', fn ($a) => $a->where('retornable', LOPD::No->value)))
            ->join('peticiones_logistica as p', 'p.id', '=', 'peticion_producto.peticiones_logistica_id')
            ->whereNotNull('p.curso_id')->whereNull('p.almacen_destino_id')->where('p.estado', '!=', 'CANCELADA')
            ->distinct()->pluck('p.curso_id');

        return Curso::with('formacion')->whereIn('id', $ids)->orderByDesc('fecha_inicio')->get();
    }

    /* ------------------------------------------------------------------ */
    /*  Barra de filtros del listado                                       */
    /* ------------------------------------------------------------------ */

    // Filtros de la barra, ya limpios (las fechas solo se aceptan en formato AAAA-MM-DD)
    public function filtrosDe(Request $request): array
    {
        $fecha = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';

        return [
            'fInicio'         => $fecha($request->query('fecha_inicio')),
            'fFin'            => $fecha($request->query('fecha_fin')),
            'formacionNombre' => trim((string) $request->query('formacion_nombre', '')),
            'codigoAccion'    => trim((string) $request->query('codigo_accion', '')),
            'codigoGrupo'     => trim((string) $request->query('codigo_grupo', '')),
            'entregas'        => in_array($request->query('entregas'), ['completas', 'parciales', 'ninguna'], true) ? $request->query('entregas') : '',
            'hoja'            => in_array($request->query('hoja'), ['si', 'falta'], true) ? $request->query('hoja') : '',
        ];
    }

    // Cursos de cursosConMaterial() que cumplen los filtros (la lista no está paginada)
    public function filtrar(Collection $cursos, array $situacion, array $f): Collection
    {
        $contiene = fn ($texto, $buscado) => $buscado === '' || mb_stripos((string) $texto, $buscado) !== false;

        return $cursos->filter(function ($c) use ($situacion, $contiene, $f) {
            $s = $situacion[$c->id];

            // Mismo criterio de fechas que en Cursos: el curso se solapa con el periodo
            if ($f['fInicio'] !== '' && $c->fecha_fin?->toDateString() < $f['fInicio']) return false;
            if ($f['fFin'] !== '' && $c->fecha_inicio?->toDateString() > $f['fFin']) return false;

            if (! $contiene($c->formacion?->nombre, $f['formacionNombre'])) return false;
            if (! $contiene($c->codigo_accion, $f['codigoAccion'])) return false;
            if (! $contiene($c->codigo_grupo, $f['codigoGrupo'])) return false;

            if ($f['entregas'] === 'completas' && ! ($s['alumnos'] && $s['entregados'] >= $s['alumnos'])) return false;
            if ($f['entregas'] === 'parciales' && ! ($s['entregados'] > 0 && $s['entregados'] < $s['alumnos'])) return false;
            if ($f['entregas'] === 'ninguna' && $s['entregados'] > 0) return false;

            if ($f['hoja'] === 'si' && $s['recibis'] === 0) return false;
            if ($f['hoja'] === 'falta' && $s['recibis'] > 0) return false;

            return true;
        })->values();
    }
}
