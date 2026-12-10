<?php

namespace App\Services;

use App\Models\Coste;
use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\CursoDocente;
use App\Models\CursoDocumento;
use App\Models\Empresa;
use App\Models\EmpresaRLT;
use App\Models\Enums\EstadoCurso;
use App\Models\GrupoEmpresa;
use App\Models\RecibiMaterial;
use Illuminate\Support\Facades\DB;

/**
 * Expediente del grupo: lo que hay que tener guardado para justificar la bonificación
 * (se conserva 4 años desde que termina la acción).
 *
 * Cada punto: ['titulo', 'estado' (ok | aviso | falta | no_aplica), 'detalle', 'pestana'].
 */
class ExpedienteService
{
    public function __construct(
        private AsistenciaService $asistencia,
        private BonificacionService $bonificacion,
        private LimitesImparticionService $limites,
    ) {}

    public function comprobar(Curso $curso): array
    {
        $estado = $curso->estado();
        if ($estado === EstadoCurso::Cancelado) {
            return [$this->punto('Curso cancelado', 'no_aplica', 'Solo hace falta la comunicación de cancelación (si el inicio se había comunicado).', 'fundae')];
        }

        $empezado = $estado !== EstadoCurso::NoIniciado;
        $cerrado = $curso->estaCerrado();
        $alumnos = CursoAlumno::with(['persona', 'empresaCcc'])->where('curso_id', $curso->id)->get();
        $empresas = Empresa::whereIn('id', GrupoEmpresa::where('curso_id', $curso->id)->select('empresa_id'))->orderBy('nombre')->get();
        $coms = $curso->comunicacionesFundae()->get();
        $puntos = [];

        // 0. El grupo coincide con su acción formativa (modalidad, nivel y horas)
        $formacion = $curso->formacion;
        if ($formacion && ! $formacion->coincideCon($curso)) {
            $puntos[] = $this->punto('Grupo y acción formativa', 'falta',
                'El grupo es ' . mb_strtolower($formacion->describir($curso)) . ' y la acción, ' . mb_strtolower($formacion->describir())
                . '. En FUNDAE son acciones distintas: crea otra acción para este grupo.', 'informacion');
        }

        // 1. Encomienda de cada empresa
        $sinEncomienda = $empresas->reject->tieneEncomienda()->pluck('nombre');
        $puntos[] = $empresas->isEmpty()
            ? $this->punto('Contrato de encomienda', 'falta', 'El curso no tiene empresas.', 'empresas')
            : $this->punto('Contrato de encomienda', $sinEncomienda->isEmpty() ? 'ok' : 'falta',
                $sinEncomienda->isEmpty() ? 'Firmado por todas las empresas.' : 'Falta: ' . $sinEncomienda->implode(', ') . '.', 'empresas');

        // 2. RLT de cada empresa
        $rlts = EmpresaRLT::where('curso_id', $curso->id)->get()->keyBy('empresa_id');
        $sinRlt = $empresas->filter(fn ($e) => ! $rlts->has($e->id))->pluck('nombre');
        $desfav = $empresas->filter(fn ($e) => ($r = $rlts->get($e->id)) && $r->valor_informe?->value === 'D' && $r->resuelto_15?->value !== 'SI')->pluck('nombre');
        $puntos[] = $this->punto('Información a la RLT',
            $sinRlt->isNotEmpty() ? 'falta' : ($desfav->isNotEmpty() ? 'aviso' : 'ok'),
            $sinRlt->isNotEmpty() ? 'Sin indicar: ' . $sinRlt->implode(', ') . '.' : ($desfav->isNotEmpty() ? 'Informe desfavorable sin resolver: ' . $desfav->implode(', ') . '.' : 'Indicada para todas las empresas.'),
            'empresas');

        // 2b. Costes dentro de los límites de FUNDAE (con el grupo cerrado, con los alumnos que finalizan)
        $puntos[] = $this->puntoCostes($curso, $empresas, $cerrado);

        // 3. Datos de los participantes
        $incompletos = $alumnos->filter(fn ($a) => $a->datosQueFaltan());
        $puntos[] = $alumnos->isEmpty()
            ? $this->punto('Datos de los participantes', 'falta', 'No hay alumnos matriculados.', 'alumnos')
            : $this->punto('Datos de los participantes', $incompletos->isEmpty() ? 'ok' : 'falta',
                $incompletos->isEmpty() ? 'Completos para FUNDAE.' : $incompletos->count() . ' con datos sin rellenar (ver pestaña FUNDAE).', 'fundae');

        // 3b. Límites de impartición (duración, horas por día, participantes)
        $problemas = $this->limites->problemas($curso);
        $puntos[] = $this->punto('Límites de impartición', $problemas ? 'falta' : 'ok',
            $problemas ? implode(' ', $problemas) : 'Duración, horas por día y participantes dentro de lo que admite FUNDAE.', 'calendario');

        // 4. Comunicaciones
        $inicio = $coms->firstWhere('tipo.value', 'INICIO');
        $puntos[] = $this->punto('Comunicación de inicio',
            $inicio?->enviada() ? ($inicio->justificante ? 'ok' : 'aviso') : 'falta',
            ! $inicio ? 'No hay comunicación de inicio.' : ($inicio->enviada()
                ? 'Enviada el ' . $inicio->fecha_envio->format('d/m/Y') . ($inicio->justificante ? ', con justificante.' : '. Falta subir el justificante.')
                : 'Sin enviar; fecha límite ' . $inicio->fecha_limite?->format('d/m/Y') . '.'),
            'fundae');
        $modPend = $coms->filter(fn ($c) => $c->tipo?->value === 'MODIFICACION' && ! $c->enviada());
        if ($coms->contains(fn ($c) => $c->tipo?->value === 'MODIFICACION')) {
            $puntos[] = $this->punto('Modificaciones', $modPend->isEmpty() ? 'ok' : 'falta',
                $modPend->isEmpty() ? 'Todas comunicadas.' : $modPend->count() . ' sin comunicar.', 'fundae');
        }

        // 5. Asistencia y hojas de firmas
        if ($empezado && ($curso->modalidad?->value ?? 'PRESENCIAL') !== 'TELEFORMACION') {
            $res = $this->asistencia->resumen($curso);
            $pasadas = $res['sesiones']->filter(fn ($s) => $s->fecha->lte(today()));
            $sinFirmas = $pasadas->filter(fn ($s) => ! $s->firmas_documento)->count()
                && ! CursoDocumento::where('curso_id', $curso->id)->where('tipo', 'FIRMAS')->exists();
            $puntos[] = $this->punto('Control de asistencia',
                $res['sin_lista']->isNotEmpty() ? 'falta' : ($sinFirmas ? 'aviso' : 'ok'),
                $res['sin_lista']->isNotEmpty()
                    ? $res['sin_lista']->count() . ' sesiones pasadas sin pasar lista.'
                    : ($sinFirmas ? 'Lista pasada; faltan hojas de firmas escaneadas.' : 'Lista pasada y hojas de firmas guardadas.'),
                'asistencia');
        }

        // 5b. Teleformación y aula virtual: datos de la plataforma, registro de conexiones, acceso y tutorías
        $aula = $curso->aulaVirtual;
        if ($curso->tieneTeleformacion()) {
            $horasTele = (float) $curso->horas_teleformacion;
            if ($empezado && $alumnos->isNotEmpty()) {
                $sinDato = $alumnos->filter(fn ($a) => $this->asistencia->teleformacion($a, $horasTele)['sin_dato'])->count();
                $terminado = $estado === EstadoCurso::Finalizado;
                $puntos[] = $this->punto('Seguimiento en la plataforma',
                    $sinDato ? ($terminado ? 'falta' : 'aviso') : 'ok',
                    $sinDato ? "$sinDato de {$alumnos->count()} alumnos sin actividades u horas de conexión." : 'Actividades y horas de conexión de todos los alumnos.',
                    'asistencia');
            }

            // Teleformación: tutoría registrada (correo, foro, videoconferencia…)
            $conTutoria = DB::table('docente_tutoria as t')->join('curso_docente as d', 'd.id', '=', 't.curso_docente_id')
                ->where('d.curso_id', $curso->id)->exists();
            $puntos[] = $this->punto('Tutorías', $conTutoria ? 'ok' : 'falta',
                $conTutoria ? 'Hay tutoría registrada.' : 'Ningún tutor tiene registrada la tutoría (medio y horario de atención). FUNDAE la exige en teleformación.', 'docentes');
        }
        if ($curso->tieneTeleformacion() || $aula) {
            $puntos[] = $this->punto('Acceso a la plataforma', $aula?->accesoCompleto() ? 'ok' : 'aviso',
                $aula?->accesoCompleto() ? 'Dirección y usuario para los controles guardados.' : 'Falta la dirección o el usuario para que FUNDAE pueda entrar en un control.', 'asistencia');

            if ($empezado) {
                $conexiones = CursoDocumento::where('curso_id', $curso->id)->where('tipo', 'CONEXIONES')->exists();
                $puntos[] = $this->punto('Registro de conexiones', $conexiones ? 'ok' : ($estado === EstadoCurso::Finalizado ? 'falta' : 'aviso'),
                    $conexiones ? 'Informe de conexiones subido.' : 'Sube el informe de conexiones de la plataforma (tipo «Registro de conexiones»).', 'expediente');
            }
        }

        // 6. Recibí del material que se queda el alumno
        $conMaterial = app(MaterialAlumnosService::class)->material($curso)->isNotEmpty();
        if ($conMaterial) {
            $recibi = RecibiMaterial::where('curso_id', $curso->id)->exists();
            $puntos[] = $this->punto('Recibí del material', $recibi ? 'ok' : ($empezado ? 'falta' : 'aviso'),
                $recibi ? 'Recibí firmado subido.' : 'Falta el recibí firmado del material entregado.', 'material');
        }

        // 7. CV de los docentes
        $docentes = CursoDocente::with('persona')->where('curso_id', $curso->id)->get()->unique('persona_id');
        $cvs = CursoDocumento::where('curso_id', $curso->id)->where('tipo', 'CV_DOCENTE')->pluck('persona_id');
        $sinCv = $docentes->reject(fn ($d) => $cvs->contains($d->persona_id))->map(fn ($d) => $d->persona?->nombre . ' ' . $d->persona?->primer_apellido);
        $puntos[] = $docentes->isEmpty()
            ? $this->punto('CV de los docentes', 'falta', 'El curso no tiene docentes.', 'docentes')
            : $this->punto('CV de los docentes', $sinCv->isEmpty() ? 'ok' : 'aviso', $sinCv->isEmpty() ? 'Subidos.' : 'Falta el de: ' . $sinCv->implode(', ') . '.', 'expediente');

        if ($cerrado) {
            $fin = $alumnos->where('finalizado', 'SI');

            // 8. Cuestionarios de calidad
            $sinCuest = $fin->whereNull('cuestionario_recibido')->count();
            $puntos[] = $this->punto('Cuestionarios de calidad', $sinCuest ? 'falta' : 'ok',
                $sinCuest ? "Faltan $sinCuest de " . $fin->count() . ' participantes que finalizan.' : 'Recogidos de todos los que finalizan.', 'cierre');

            // 9. Diplomas
            $sinDiploma = $fin->whereNull('diploma_entregado')->count();
            $limite = $curso->fecha_fin?->copy()->addDays((int) config('fundae.dias_entregar_diploma', 60));
            $puntos[] = $this->punto('Diplomas o certificados', $sinDiploma ? ($limite && $limite->lt(today()) ? 'falta' : 'aviso') : 'ok',
                $sinDiploma ? "$sinDiploma sin entregar" . ($limite ? ' (como tarde el ' . $limite->format('d/m/Y') . ').' : '.') : 'Entregados.', 'cierre');

            // 10. Comunicación de finalización
            $final = $coms->firstWhere('tipo.value', 'FINALIZACION');
            $puntos[] = $this->punto('Comunicación de finalización', $final?->enviada() ? ($final->justificante ? 'ok' : 'aviso') : 'falta',
                $final?->enviada() ? 'Enviada el ' . $final->fecha_envio->format('d/m/Y') . ($final->justificante ? '.' : '. Falta el justificante.') : 'Sin enviar (antes del recibo de diciembre).', 'fundae');

            // 11. Facturas a cada empresa
            $facturadas = DB::table('factura_linea')->join('factura', 'factura.id', '=', 'factura_linea.factura_id')
                ->where('factura_linea.curso_id', $curso->id)->where('factura.estado', '!=', 'BORRADOR')->distinct()->pluck('factura.empresa_id');
            $sinFactura = $empresas->reject(fn ($e) => $facturadas->contains($e->id))->pluck('nombre');
            $puntos[] = $this->punto('Facturas a las empresas', $sinFactura->isEmpty() ? 'ok' : 'aviso',
                $sinFactura->isEmpty() ? 'Emitidas.' : 'Sin factura: ' . $sinFactura->implode(', ') . '.', null);
        } elseif ($estado === EstadoCurso::Finalizado) {
            $puntos[] = $this->punto('Cierre del grupo', 'falta', 'El curso ha terminado: ciérralo para fijar quién finaliza y generar la comunicación de fin.', 'cierre');
        }

        return $puntos;
    }

    // Errores (no se puede declarar así) → falta; bonificación recortada por módulos, cofinanciación o crédito → aviso
    private function puntoCostes(Curso $curso, $empresas, bool $cerrado): array
    {
        if ($empresas->isEmpty()) {
            return $this->punto('Costes dentro de los límites', 'falta', 'El curso no tiene empresas.', 'empresas');
        }

        $calculos = $this->bonificacion->calcularCurso($curso, $cerrado);
        $sinPrecio = $empresas->filter(fn ($e) => ($calculos[$e->id]['coste'] ?? 0) <= 0)->pluck('nombre');
        $conErrores = $empresas->filter(fn ($e) => ! empty($calculos[$e->id]['errores']))->pluck('nombre');
        $recortadas = $empresas->filter(fn ($e) => isset($calculos[$e->id])
            && array_intersect(['modulos', 'cofinanciacion', 'credito'], $calculos[$e->id]['limitado_por']))->pluck('nombre');

        // Con el grupo cerrado, el reparto por meses tiene que sumar lo bonificado
        $periodosMal = collect();
        if ($cerrado) {
            $periodosMal = Coste::with(['empresa', 'periodos'])->where('curso_id', $curso->id)->get()
                ->filter(fn ($c) => $c->periodos->isNotEmpty()
                    && abs((float) $c->periodos->sum('importe') - (float) $c->bonificacion) > 0.005)
                ->map(fn ($c) => $c->empresa?->nombre);
        }

        if ($conErrores->isNotEmpty() || $sinPrecio->isNotEmpty()) {
            $detalle = collect([
                $conErrores->isNotEmpty() ? 'Indirectos u organización por encima del límite: ' . $conErrores->implode(', ') . '.' : null,
                $sinPrecio->isNotEmpty() ? 'Sin precio: ' . $sinPrecio->implode(', ') . '.' : null,
            ])->filter()->implode(' ');

            return $this->punto('Costes dentro de los límites', 'falta', $detalle, 'empresas');
        }
        if ($recortadas->isNotEmpty() || $periodosMal->isNotEmpty()) {
            $detalle = collect([
                $recortadas->isNotEmpty() ? 'Bonificación recortada (módulos, cofinanciación o crédito): ' . $recortadas->implode(', ') . '.' : null,
                $periodosMal->isNotEmpty() ? 'El reparto por meses no suma lo bonificado: ' . $periodosMal->implode(', ') . '.' : null,
            ])->filter()->implode(' ');

            return $this->punto('Costes dentro de los límites', 'aviso', $detalle, 'empresas');
        }

        $total = collect($calculos)->sum('bonificable');

        return $this->punto('Costes dentro de los límites', 'ok',
            ($cerrado ? 'Bonificación fijada: ' : 'Bonificable estimado: ') . number_format($total, 2, ',', '.') . ' €.', 'empresas');
    }

    // [ok, total] contando solo lo que aplica
    public function progreso(array $puntos): array
    {
        $aplican = collect($puntos)->where('estado', '!=', 'no_aplica');

        return [$aplican->where('estado', 'ok')->count(), $aplican->count()];
    }

    private function punto(string $titulo, string $estado, string $detalle, ?string $pestana): array
    {
        return compact('titulo', 'estado', 'detalle', 'pestana');
    }
}