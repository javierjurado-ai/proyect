<?php

namespace App\Http\Controllers;

use App\Models\Curso;
use App\Models\Formacion;
use App\Services\Fundae\XmlFundaeService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Exportación XML para la carga masiva en FUNDAE: el coordinador elige los grupos (o las acciones),
 * descarga el fichero y lo sube a la aplicación de FUNDAE.
 */
class FundaeExportacionController extends Controller
{
    public function __construct(private XmlFundaeService $xml) {}

    // ?tipo=inicio|fin|acciones&anio=2026
    public function indice(Request $request)
    {
        $tipo = array_key_exists($request->query('tipo'), XmlFundaeService::TIPOS) ? $request->query('tipo') : 'inicio';
        $anio = (int) ($request->query('anio') ?: today()->year);

        try {
            $filas = $tipo === 'acciones'
                ? Formacion::with('areaProfesional')->where('activo', true)->orderBy('codigo_accion')->get()
                    ->map(fn ($f) => (object) ['id' => $f->id, 'modelo' => $f, 'errores' => $this->xml->comprobarAccion($f)])
                : $this->cursos($tipo, $anio)
                    ->map(fn ($c) => (object) ['id' => $c->id, 'modelo' => $c, 'errores' => $tipo === 'inicio' ? $this->xml->comprobarInicio($c) : $this->xml->comprobarFin($c)]);

            $anios = Curso::whereNotNull('fecha_inicio')->pluck('fecha_inicio')->map(fn ($f) => $f->year)
                ->push(today()->year)->unique()->sortDesc()->values();

            return view('fundae.exportar', [
                'tipo'  => $tipo,
                'tipos' => XmlFundaeService::TIPOS,
                'anio'  => $anio,
                'anios' => $anios,
                'filas' => $filas,
            ]);
        } catch (Throwable $e) {
            report($e);
            abort(500, 'No se ha podido preparar la exportación a FUNDAE.');
        }
    }

    public function descargar(Request $request)
    {
        $datos = $request->validate([
            'tipo'  => 'required|in:' . implode(',', array_keys(XmlFundaeService::TIPOS)),
            'anio'  => 'required|integer|min:2000|max:2100',
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer',
        ], ['ids.required' => 'Marca al menos uno.']);
        $tipo = $datos['tipo'];
        $volver = redirect()->route('fundae.exportar', ['tipo' => $tipo, 'anio' => $datos['anio']]);

        try {
            if ($tipo === 'acciones') {
                $elegidos = Formacion::whereIn('id', $datos['ids'])->orderBy('codigo_accion')->get();
                $conErrores = $elegidos->filter(fn ($f) => $this->xml->comprobarAccion($f));
            } else {
                $elegidos = Curso::whereIn('id', $datos['ids'])->orderBy('codigo_accion')->orderBy('codigo_grupo')->get();
                $conErrores = $elegidos->filter(fn ($c) => $tipo === 'inicio' ? $this->xml->comprobarInicio($c) : $this->xml->comprobarFin($c));
            }
            if ($conErrores->isNotEmpty()) {
                return $volver->with('error', 'Hay ' . $conErrores->count() . ' con datos pendientes: corrígelos o desmárcalos.');
            }

            $contenido = match ($tipo) {
                'acciones' => $this->xml->generarAcciones($elegidos),
                'inicio'   => $this->xml->generarInicio($elegidos),
                'fin'      => $this->xml->generarFin($elegidos),
            };

            $erroresXsd = $this->xml->validar($contenido, $tipo, (int) $datos['anio']);
            if ($erroresXsd) {
                return $volver->with('error', 'El fichero no cumple el esquema de FUNDAE.')->with('erroresXsd', $erroresXsd);
            }

            $this->xml->archivar($contenido, $tipo, $tipo === 'acciones' ? collect() : $elegidos);

            return response($contenido, 200, [
                'Content-Type'        => 'application/xml; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $this->xml->nombreFichero($tipo) . '"',
            ]);
        } catch (Throwable $e) {
            report($e);

            return $volver->with('error', 'No se ha podido generar el fichero.');
        }
    }

    /**
     * XML de un solo curso, desde su pestaña FUNDAE. $tipo: acciones (su acción formativa), inicio o fin.
     * Se guarda en la carpeta del curso y se descarga.
     */
    public function descargarCurso(Curso $curso, string $tipo)
    {
        abort_unless(array_key_exists($tipo, XmlFundaeService::TIPOS), 404);
        $volver = redirect()->route('curso.visualizar', ['curso' => $curso->id, 'pestana' => 'fundae']);

        try {
            if ($tipo === 'acciones') {
                $formacion = $curso->formacion;
                $errores = $formacion ? $this->xml->comprobarAccion($formacion) : ['El curso no tiene acción formativa.'];
            } else {
                $errores = $tipo === 'inicio' ? $this->xml->comprobarInicio($curso) : $this->xml->comprobarFin($curso);
            }
            if ($errores) {
                return $volver->with('error', 'Faltan datos para el fichero de ' . mb_strtolower(XmlFundaeService::TIPOS[$tipo]) . ': ' . implode(' ', $errores));
            }

            $contenido = match ($tipo) {
                'acciones' => $this->xml->generarAcciones(collect([$formacion])),
                'inicio'   => $this->xml->generarInicio(collect([$curso])),
                'fin'      => $this->xml->generarFin(collect([$curso])),
            };

            $anio = ($curso->fecha_inicio ?? today())->year;
            $erroresXsd = $this->xml->validar($contenido, $tipo, $anio);
            if ($erroresXsd) {
                return $volver->with('error', 'El fichero no cumple el esquema de FUNDAE.')->with('erroresXsd', $erroresXsd);
            }

            $this->xml->archivarCurso($curso, $tipo, $contenido);

            return response($contenido, 200, [
                'Content-Type'        => 'application/xml; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $this->xml->nombreFichero($tipo, $curso) . '"',
            ]);
        } catch (Throwable $e) {
            report($e);

            return $volver->with('error', 'No se ha podido generar el fichero.');
        }
    }

    // Vuelve a descargar un XML ya guardado del curso
    public function archivoCurso(Curso $curso, string $nombre)
    {
        abort_unless(preg_match('/^\d{8}_\d{6}_(acciones|inicio|fin)\.xml$/', $nombre), 404);
        $ruta = $this->xml->carpetaCurso($curso) . '/' . $nombre;
        abort_unless(\Illuminate\Support\Facades\Storage::disk('local')->exists($ruta), 404);

        // Mismo nombre que al generarlo: InicioGrupos_1001-1_20261204_101500.xml
        [$fecha, $hora, $tipo] = explode('_', basename($nombre, '.xml'));
        $descarga = preg_replace('/\d{8}_\d{6}\.xml$/', "{$fecha}_{$hora}.xml", $this->xml->nombreFichero($tipo, $curso));

        return \Illuminate\Support\Facades\Storage::disk('local')->download($ruta, $descarga, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    // Grupos del año que pueden ir en cada fichero: inicio = no cancelados; fin = ya terminados
    private function cursos(string $tipo, int $anio): Collection
    {
        return Curso::with('formacion')
            ->whereYear('fecha_inicio', $anio)
            ->whereNull('cancelado_at')
            ->when($tipo === 'fin', fn ($q) => $q->whereDate('fecha_fin', '<=', today()))
            ->orderByDesc('fecha_inicio')
            ->get();
    }
}
