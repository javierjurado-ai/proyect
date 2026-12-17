<?php

namespace App\Http\Controllers;

use App\Support\Paginacion;
use App\Http\Controllers\Concerns\DatosUsuario;
use App\Models\Curso;
use App\Models\EntregaMaterial;
use App\Models\EntregaMaterialPersonaRegistro;
use App\Models\Enums\TipoRegistro;
use App\Models\RecibiMaterial;
use App\Services\MaterialAlumnosService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Routing\Controller;

class MaterialAlumnosController extends Controller
{
    use DatosUsuario;

    private const DISCO = 'local';

    public function __construct(private MaterialAlumnosService $servicio) {}

    public function indice(Request $request)
    {
        [$rol, $nombre] = $this->rolYNombre();
        $filtro = $request->query('filtro') === 'todos' ? 'todos' : 'pendientes';

        $filtros = $this->servicio->filtrosDe($request);

        $cursos = $this->servicio->cursosConMaterial();
        $situacion = $this->servicio->situacion($cursos->pluck('id'));
        $pendiente = fn($c) => $situacion[$c->id]['entregados'] < $situacion[$c->id]['alumnos'] || $situacion[$c->id]['recibis'] === 0;

        $formacionesFiltro = $cursos->pluck('formacion.nombre')->filter()->unique()->sort()->values();
        $cursos = $this->servicio->filtrar($cursos, $situacion, $filtros);

        $pestanas = [
            'pendientes' => ['Pendientes', $cursos->filter($pendiente)->count()],
            'todos'      => ['Todos', $cursos->count()],
        ];
        if ($filtro === 'pendientes') {
            $cursos = $cursos->filter($pendiente)->values();
        }
        $cursos = Paginacion::coleccion($cursos);

        return view('materialAlumnos.indice', array_merge(
            compact('rol', 'nombre', 'cursos', 'situacion', 'filtro', 'pestanas', 'formacionesFiltro'),
            $filtros
        ));
    }

    public function ver(Curso $curso)
    {
        [$rol, $nombre] = $this->rolYNombre();
        $curso->load('formacion', 'centro');

        $material = $this->servicio->material($curso);
        $alumnos = $this->servicio->alumnos($curso);
        $entregas = EntregaMaterial::with('registradoPor')->where('curso_id', $curso->id)->get()->keyBy('persona_id');
        $recibis = RecibiMaterial::with('subidoPor')->where('curso_id', $curso->id)->orderByDesc('fecha_firma')->get();

        return view('materialAlumnos.ver', compact('rol', 'nombre', 'curso', 'material', 'alumnos', 'entregas', 'recibis'));
    }

    public function guardar(Request $request, Curso $curso)
    {
        $datos = $request->validate([
            'recibido'   => 'nullable|array',
            'recibido.*' => 'integer',
            'fecha'      => 'nullable|array',
            'fecha.*'    => 'nullable|date|before_or_equal:today',
        ], ['fecha.*.before_or_equal' => 'La fecha de entrega no puede ser futura.']);

        $matriculados = $curso->alumnos()->pluck('persona_id')->map(fn($id) => (int) $id);
        $marcados = collect($datos['recibido'] ?? [])->map(fn($id) => (int) $id)->intersect($matriculados);

        $personaActual = Auth::user()->persona_id;

        [$altas, $bajas] = DB::transaction(function () use ($curso, $datos, $marcados, $personaActual) {
            $existentes = EntregaMaterial::where('curso_id', $curso->id)->get()->keyBy('persona_id');
            $altas = 0;

            foreach ($marcados as $personaId) {
                $fecha = ! empty($datos['fecha'][$personaId]) ? $datos['fecha'][$personaId] : null;
                $entrega = $existentes->get($personaId);
                if ($entrega) {
                    if ($fecha && $entrega->fecha_entrega->toDateString() !== $fecha) {
                        $entrega->update(['fecha_entrega' => $fecha]);
                    }
                    continue;
                }
                $fecha ??= today()->toDateString();

                $nueva = EntregaMaterial::create([
                    'curso_id'       => $curso->id,
                    'persona_id'     => $personaId,
                    'fecha_entrega'  => $fecha,
                    'registrado_por' => $personaActual,
                ]);

                EntregaMaterialPersonaRegistro::create([
                    'tipo_registro'       => TipoRegistro::Entregado,
                    'fecha'               => now()->toDateString(),
                    'tiempo'              => now()->format('H:i:s'),
                    'entrega_material_id' => $nueva->id,
                    'persona_id'          => $personaActual, // quién registra la entrega
                ]);

                $altas++;
            }

            $quitar = $existentes->keys()->map(fn($id) => (int) $id)->diff($marcados);
            EntregaMaterial::where('curso_id', $curso->id)->whereIn('persona_id', $quitar)->delete();

            return [$altas, $quitar->count()];
        });

        $mensaje = 'Entregas guardadas'
            . ($altas ? ": $altas " . ($altas === 1 ? 'alumno nuevo' : 'alumnos nuevos') : '')
            . ($bajas ? ($altas ? ' y' : ':') . " $bajas " . ($bajas === 1 ? 'desmarcado' : 'desmarcados') : '') . '.';

        return back()->with('exito', $mensaje);
    }

    // Hoja de recibí para imprimir y que firmen los alumnos
    public function imprimir(Curso $curso)
    {
        $curso->load('formacion', 'centro', 'empresa');

        return view('materialAlumnos.imprimir', [
            'curso'    => $curso,
            'material' => $this->servicio->material($curso),
            'alumnos'  => $this->servicio->alumnos($curso),
        ]);
    }

    public function subirRecibi(Request $request, Curso $curso)
    {
        $datos = $request->validate([
            'documento'     => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'fecha_firma'   => 'required|date|before_or_equal:today',
            'observaciones' => 'nullable|string|max:200',
        ], [
            'documento.required'          => 'Elige el archivo de la hoja firmada.',
            'documento.mimes'             => 'La hoja firmada tiene que ser PDF, JPG o PNG.',
            'documento.max'               => 'El archivo no puede pasar de 10 MB.',
            'fecha_firma.before_or_equal' => 'La fecha de la firma no puede ser futura.',
        ]);

        $archivo = $request->file('documento');
        $personaActual = Auth::user()->persona_id;

        $ruta = $archivo->storeAs(
            'recibis/' . $curso->id,
            'recibi-' . $curso->codigo_accion . '-' . $curso->codigo_grupo . '-' . now()->format('YmdHis') . '.' . strtolower($archivo->getClientOriginalExtension()),
            self::DISCO
        );

        try {
            DB::transaction(function () use ($curso, $datos, $ruta, $personaActual) {
                $recibi = RecibiMaterial::create([
                    'curso_id'      => $curso->id,
                    'documento'     => $ruta,
                    'fecha_firma'   => $datos['fecha_firma'],
                    'observaciones' => $datos['observaciones'] ?? null,
                    'subido_por'    => $personaActual,
                    'fecha_subida'  => now(),
                ]);

                EntregaMaterialPersonaRegistro::create([
                    'tipo_registro'      => TipoRegistro::Entregado,
                    'fecha'              => now()->toDateString(),
                    'tiempo'             => now()->format('H:i:s'),
                    'recibi_material_id' => $recibi->id,
                    'persona_id'         => $personaActual,
                ]);
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISCO)->delete($ruta); // no dejar el archivo sin registro en BD
            throw $e;
        }

        return back()->with('exito', 'Hoja de recibí firmada guardada.');
    }

    public function verRecibi($id)
    {
        $recibi = RecibiMaterial::findOrFail($id);
        abort_unless(Storage::disk(self::DISCO)->exists($recibi->documento), 404);

        return Storage::disk(self::DISCO)->response($recibi->documento);
    }

    public function borrarRecibi($id)
    {
        $recibi = RecibiMaterial::findOrFail($id);
        Storage::disk(self::DISCO)->delete($recibi->documento);
        $recibi->delete();

        return back()->with('exito', 'Hoja de recibí eliminada.');
    }
}
