<?php

namespace App\Http\Controllers;

use App\Models\ContratoDocente;
use App\Models\CursoDocente;
use App\Models\CursoDocenteModificacion;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\Enums\TipoRol;
use Illuminate\Support\Facades\DB;
use App\Services\ContratoDocenteService;
use App\Services\DocenteService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\EstadoRolService;
use Throwable;
use Illuminate\Routing\Controller;

class DocenteController extends Controller
{
    public function __construct(
        private DocenteService $docenteService,
        private ContratoDocenteService $contratos,
    ) {}


    public function indice(Request $request)
    {
        $this->soloAdministradorYCoordinador();

        $personaId = Auth::user()->persona_id;
        $coordinadorId = \App\Models\Rol::principal($personaId) === 'COORDINADOR' ? $personaId : null;

        try {
            return view('docente.indice', $this->docenteService->datosindice(
                trim((string) $request->query('buscar', '')),
                $request->integer('curso') ?: null,
                $this->docenteService->filtrosDe($request),
                $coordinadorId
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el listado de docentes.');
        }
    }

    public function visualizar(Persona $persona)
    {
        $this->soloAdministradorYCoordinador();

        $personaId = Auth::user()->persona_id;
        $coordinadorId = \App\Models\Rol::principal($personaId) === 'COORDINADOR' ? $personaId : null;

        try {
            $datos = $this->docenteService->datosVisualizar($persona, $coordinadorId);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la ficha del docente.');
        }

        // Si el docente no está en ningún curso del coordinador, da 404
        abort_if($datos['asignaciones']->isEmpty(), 404);

        $actuales = $datos['asignaciones']->filter(fn($a) => $a->fecha_fin->gte(today()));

        $datos['bajaEnMisCursos'] = $coordinadorId && $actuales->isNotEmpty()
            && $actuales->every(fn($a) => $a->baja_docente === 'SI');

        return view('docente.visualizar', $datos);
    }



    /* ------------------------------------------------------------------ */
    /*  Contratos: modificar horas                                         */
    /* ------------------------------------------------------------------ */

    // Cambiar las horas de uno de los cursos de un contrato
    public function modificarContrato(Persona $persona, CursoDocente $asignacion)
    {
        $this->soloAdministradorYCoordinador();
        abort_unless((int) $asignacion->persona_id === (int) $persona->id, 404);

        try {
            $datos = $this->contratos->datosModificar($asignacion);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el contrato.');
        }

        return view('docente.modificarContrato', $datos);
    }

    public function guardarModificacion(Request $request, Persona $persona, CursoDocente $asignacion): RedirectResponse
    {
        $this->soloAdministradorYCoordinador();
        abort_unless((int) $asignacion->persona_id === (int) $persona->id, 404);

        $dia   = '(LUNES|MARTES|MIERCOLES|JUEVES|VIERNES|SABADO|DOMINGO)';
        $datos = $request->validate([
            'fecha_efecto'       => ['required', 'date'],
            'fecha_fin'          => ['required', 'date'],
            'horas_presenciales' => ['required', 'numeric', 'min:0', 'max:9999'],
            'horas_virtuales'    => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'horario_dias'       => ['required', 'string', "regex:/^{$dia}(,{$dia})*$/"],
            'horario_inicio'     => ['required', 'date_format:H:i'],
            'horario_fin'        => ['required', 'date_format:H:i', 'after:horario_inicio'],
            'motivo'             => ['required', 'string', 'min:5', 'max:500'],
            'anexo'              => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], [
            'fecha_efecto.required'       => 'Indica desde qué fecha se aplica el cambio.',
            'fecha_fin.required'          => 'Indica la fecha de fin del contrato.',
            'horas_presenciales.required' => 'Indica las horas presenciales (0 si no tiene).',
            'horas_presenciales.*'        => 'Las horas presenciales no son válidas.',
            'horas_virtuales.*'           => 'Las horas virtuales no son válidas.',
            'horario_dias.required'       => 'Elige al menos un día de clase.',
            'horario_dias.regex'          => 'Los días del horario no son válidos.',
            'horario_fin.after'           => 'La hora de fin del horario tiene que ser posterior a la de inicio.',
            'horario_inicio.*'            => 'La hora de inicio del horario no es válida.',
            'horario_fin.*'               => 'La hora de fin del horario no es válida.',
            'motivo.required'             => 'Explica el motivo del cambio.',
            'motivo.min'                  => 'Explica el motivo del cambio con un poco más de detalle.',
            'anexo.mimes'                 => 'El anexo tiene que ser un PDF o una imagen.',
            'anexo.max'                   => 'El anexo no puede pasar de 10 MB.',
        ]);

        try {
            $this->contratos->modificar($asignacion, $datos, $request->file('anexo'), (int) Auth::user()->persona_id);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'No se ha podido guardar la modificación del contrato.');
        }

        return redirect()->route('docente.visualizar', $persona)
            ->with('exito', 'Contrato modificado: ahora tiene ' . rtrim(rtrim(number_format((float) $asignacion->fresh()->numero_horas, 2, ',', '.'), '0'), ',') . ' h.');
    }

    public function descargarAnexo(CursoDocenteModificacion $modificacion)
    {
        $this->soloAdministradorYCoordinador();

        return $this->contratos->descargarAnexo($modificacion);
    }

    // Contrato para imprimir o guardar como PDF y dárselo al docente (como los recibís y las facturas)
    public function imprimirContrato(Persona $persona, ContratoDocente $contrato)
    {
        $this->soloAdministradorYCoordinador();
        abort_unless((int) $contrato->persona_id === (int) $persona->id, 404);

        try {
            $datos = $this->contratos->datosImprimir($contrato);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido preparar el contrato para imprimir.');
        }

        abort_if($datos['contrato']->cursos->isEmpty(), 404);

        return view('docente.contratoImprimir', $datos);
    }

    // Anexo de una modificación de horas, para imprimir y firmar
    public function imprimirAnexo(CursoDocenteModificacion $modificacion)
    {
        $this->soloAdministradorYCoordinador();

        $modificacion->load(['cursoDocente.persona', 'cursoDocente.empresa', 'cursoDocente.curso.formacion']);
        abort_if($modificacion->cursoDocente === null, 404);

        // Que el anexo siempre diga a qué contrato modifica
        $this->contratos->asegurarContrato($modificacion->cursoDocente);
        $modificacion->cursoDocente->load('contrato');

        return view('docente.anexoImprimir', ['modificacion' => $modificacion, 'asignacion' => $modificacion->cursoDocente]);
    }


    /* ------------------------------------------------------------------ */
    /*  Alta y baja (se puede dar de baja en cualquier momento)            */
    /* ------------------------------------------------------------------ */

    public function darDeBaja(Persona $persona, EstadoRolService $estados): RedirectResponse
    {
        $this->soloAdministradorYCoordinador();
        $coordinadorId = $this->coordinadorId();

        return $this->cambiarEstado(
            fn() => $coordinadorId
                ? $this->marcarEnMisCursos($persona, $coordinadorId, 'SI')
                : $estados->darDeBaja($persona, TipoRol::Docente),
            $coordinadorId ? 'Docente dado de baja en tus cursos.' : 'Docente dado de baja.'
        );
    }

    public function reactivar(Persona $persona, EstadoRolService $estados): RedirectResponse
    {
        $this->soloAdministradorYCoordinador();
        $coordinadorId = $this->coordinadorId();

        return $this->cambiarEstado(
            fn() => $coordinadorId
                ? $this->marcarEnMisCursos($persona, $coordinadorId, 'NO')
                : $estados->darDeAlta($persona, TipoRol::Docente),
            $coordinadorId ? 'Docente dado de alta en tus cursos.' : 'Docente dado de alta de nuevo.'
        );
    }
    private function marcarEnMisCursos(Persona $persona, int $coordinadorId, string $baja): void
    {
        $cambiadas = CursoDocente::where('persona_id', $persona->id)
            ->whereDate('fecha_fin', '>=', today()) // en marcha o previstas
            ->whereHas('curso', fn($c) => $c->vigentes()
                ->whereHas('contactos', fn($x) => $x->where('persona_id', $coordinadorId)))
            ->update(['baja_docente' => $baja]);

        if ($cambiadas === 0) {
            throw new \DomainException('No hay cursos en marcha o previstos que cambiar.');
        }
    }
    private function cambiarEstado(\Closure $accion, string $ok): RedirectResponse
    {
        try {
            $accion();

            return back()->with('ok', $ok);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'No se ha podido cambiar el estado.');
        }
    }

    private function soloAdministradorYCoordinador(): void
    {
        $rol = Rol::principal(Auth::user()->persona_id);
        abort_unless(in_array($rol, ['ADMINISTRADOR', 'COORDINADOR','SUPERADMINISTRADOR'], true), 403, 'No tienes acceso a los datos de los docentes.');
    }

    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
    private function coordinadorId(): ?int
    {
        $personaId = Auth::user()->persona_id;

        return Rol::principal($personaId) === 'COORDINADOR' ? $personaId : null;
    }
}
