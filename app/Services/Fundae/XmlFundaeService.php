<?php

namespace App\Services\Fundae;

use App\Models\ComunicacionFundae;
use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\CursoDocente;
use App\Models\DocenteTutoria;
use App\Models\EmpresaRLT;
use App\Models\Formacion;
use App\Models\Persona;
use BackedEnum;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Ficheros XML para la carga masiva en la aplicación de FUNDAE (perfil entidad organizadora, esquemas 2026):
 *  - acciones: alta de acciones formativas (AAFF_Inicio.xsd)
 *  - inicio:   comunicación de inicio de grupos (InicioGrupos_Organizadora.xsd)
 *  - fin:      finalización de grupos con participantes y costes (FinalizacionGrupo_Organizadora.xsd)
 *
 * Cada tipo tiene comprobar…() (lo que falta para poder generarlo, en frases para el coordinador)
 * y generar…() (el XML). validar() lo pasa por el XSD de resources/fundae/xsd/{año}.
 * Solo lee datos: no cambia cursos, alumnos ni costes.
 */
class XmlFundaeService
{
    public const TIPOS = [
        'acciones' => 'Acciones formativas',
        'inicio'   => 'Inicio de grupos',
        'fin'      => 'Finalización de grupos',
    ];

    private const ESQUEMAS = [
        'acciones' => 'AAFF_Inicio.xsd',
        'inicio'   => 'InicioGrupos_Organizadora.xsd',
        'fin'      => 'FinalizacionGrupo_Organizadora.xsd',
    ];

    // Códigos de FUNDAE
    private const NIVEL_ESTUDIOS = [
        'MENOS_PRIMARIA' => 1, 'PRIMARIA' => 2, 'ESO_EGB' => 3, 'BACHILLERATO_FP_MEDIO' => 4, 'CP_NIVEL_3' => 5,
        'FP_SUPERIOR' => 6, 'GRADO_DIPLOMATURA' => 7, 'LICENCIATURA_MASTER' => 8, 'DOCTORADO' => 9, 'OTRAS' => 10,
    ];
    private const CATEGORIA = [
        'DIRECTIVO' => 1, 'MANDO_INTERMEDIO' => 2, 'TECNICO' => 3, 'TRABAJADOR_CUALIFICADO' => 4, 'TRABAJADOR_BAJA_CUALIFICACION' => 5,
    ];
    private const TUTORIA = ['CORREO_ELECTRONICO' => 1, 'VIDEOCONFERENCIA' => 2, 'FORO' => 3, 'OTRAS' => 4];
    private const DIAS = [1 => 'L', 2 => 'M', 3 => 'X', 4 => 'J', 5 => 'V', 6 => 'S', 7 => 'D'];

    private const PATRON_TELEFONO = '/^[0-9]{9,12}$/';
    private const PATRON_EMAIL = "/^[A-Za-z0-9_]+([-+.'][A-Za-z0-9_]+)*@[A-Za-z0-9_]+([-.][A-Za-z0-9_]+)*\\.[A-Za-z0-9_]+([-.][A-Za-z0-9_]+)*$/";
    private const PATRON_CIF = '/^([A-HJ-NP-SUVW][0-9]{7}[A-J0-9]|[0-9XYZKLM][0-9]{7}[A-Z])$/i';

    /* ================================================================== */
    /*  Comprobaciones: lista de frases con lo que falta (vacía = listo)   */
    /* ================================================================== */

    public function comprobarAccion(Formacion $f): array
    {
        $e = [];
        if (! preg_match('/^[0-9]{1,5}$/', (string) $f->codigo_accion)) {
            $e[] = 'El código de acción tiene que ser un número de hasta 5 cifras.';
        }
        if (! preg_match('/^[0-9]{3}-[0-9]{2}$/', (string) $f->grupo_accion)) {
            $e[] = 'Falta el grupo de acciones de FUNDAE (formato 000-00) en la ficha de la acción.';
        }
        if (! $this->valor($f->modalidad)) {
            $e[] = 'Falta la modalidad de la acción.';
        }
        foreach (['horas_presenciales' => 'presenciales', 'horas_teleformacion' => 'de teleformación'] as $campo => $texto) {
            $h = (float) $f->$campo;
            if ($h > 0 && floor($h) != $h) {
                $e[] = "FUNDAE solo admite horas enteras en la acción: revisa las horas $texto.";
            }
        }
        if (blank($f->objetivos) || blank($f->contenidos)) {
            $e[] = 'Faltan los objetivos o los contenidos de la acción.';
        }

        return $e;
    }

    public function comprobarInicio(Curso $c): array
    {
        $c->loadMissing(['formacion', 'centro.empresa', 'calendario', 'docentes.persona', 'empresas', 'alumnos', 'aulaVirtual']);
        $e = $this->comprobarIdentificacion($c);
        $modalidad = $this->valor($c->modalidad);

        if ($c->alumnos->isEmpty()) {
            $e[] = 'El grupo no tiene alumnos.';
        }
        if ($c->empresas->isEmpty()) {
            $e[] = 'El grupo no tiene empresas participantes.';
        }
        foreach ($c->empresas as $emp) {
            if (! preg_match(self::PATRON_CIF, (string) $emp->cif)) {
                $e[] = "El CIF de {$emp->nombre} no tiene un formato válido.";
            }
        }
        [$responsable, $telefono] = $this->responsable($c);
        if (! $responsable || ! preg_match(self::PATRON_TELEFONO, $telefono)) {
            $e[] = 'Falta el responsable del grupo con un teléfono de 9 a 12 cifras (coordinador del curso o FUNDAE_RESPONSABLE en el .env).';
        }

        if (in_array($modalidad, ['PRESENCIAL', 'MIXTA'], true)) {
            $centro = $c->centro;
            if (! $centro) {
                $e[] = 'Falta el centro de impartición.';
            } else {
                if (! preg_match(self::PATRON_CIF, (string) $centro->empresa?->cif)) {
                    $e[] = "El centro {$centro->nombre} no tiene una empresa con CIF válido.";
                }
                if (blank($centro->direccion) || ! preg_match('/^[0-9]{5}$/', (string) $centro->codigo_postal) || blank($centro->municipio)) {
                    $e[] = "Faltan la dirección, el código postal o el municipio del centro {$centro->nombre}.";
                }
            }
            if ($c->calendario->isEmpty()) {
                $e[] = 'El grupo no tiene calendario.';
            }
            $e = array_merge($e, $this->comprobarTutores($c, 'presencial'));
        }
        if (in_array($modalidad, ['TELEFORMACION', 'MIXTA'], true)) {
            $e = array_merge($e, $this->comprobarTutores($c, 'tele'));
        }

        $aula = $c->aulaVirtual;
        if ($modalidad === 'PRESENCIAL' && $aula && filled($aula->telefono) && ! preg_match('/^[0-9]{9}$/', (string) $aula->telefono)) {
            $e[] = 'El teléfono del aula virtual tiene que tener 9 cifras.';
        }

        return array_values(array_unique($e));
    }

    public function comprobarFin(Curso $c): array
    {
        $c->loadMissing(['formacion', 'alumnos.persona', 'costes.empresa', 'costes.periodos']);
        $e = $this->comprobarIdentificacion($c);

        if (! $c->estaCerrado()) {
            $e[] = 'El grupo no está cerrado (pestaña Cierre del curso).';
        }
        $finalizados = $c->alumnos->filter(fn ($a) => $this->valor($a->finalizado) === 'SI');
        if ($finalizados->isEmpty()) {
            $e[] = 'Ningún alumno ha finalizado.';
        }
        foreach ($finalizados as $a) {
            $quien = $this->nombre($a->persona);
            $faltan = [];
            if (! $this->documento($a->persona)) $faltan[] = 'DNI/NIE';
            if (! preg_match(self::PATRON_EMAIL, (string) $a->persona?->email)) $faltan[] = 'email válido';
            if (! preg_match(self::PATRON_TELEFONO, $this->soloCifras($a->persona?->telefono))) $faltan[] = 'teléfono';
            if (! isset(self::CATEGORIA[$this->valor($a->categoria_profesional)])) $faltan[] = 'categoría profesional';
            if (! isset(self::NIVEL_ESTUDIOS[$this->valor($a->nivel_estudio)])) $faltan[] = 'nivel de estudios';
            if ($faltan) {
                $e[] = "$quien: falta " . implode(', ', $faltan) . '.';
            }
        }

        if ($c->costes->isEmpty()) {
            $e[] = 'El grupo no tiene costes.';
        }
        foreach ($c->costes as $coste) {
            $emp = $coste->empresa?->nombre ?? 'Empresa';
            if (! preg_match(self::PATRON_CIF, (string) $coste->empresa?->cif)) {
                $e[] = "$emp: el CIF no tiene un formato válido.";
            }
            // Los meses de bonificación tienen que sumar lo bonificado
            if ($coste->periodos->isNotEmpty()) {
                $suma = round((float) $coste->periodos->sum('importe'), 2);
                $bonif = $coste->bonificacion !== null ? round((float) $coste->bonificacion, 2) : null;
                if ($bonif !== null && abs($suma - $bonif) > 0.01) {
                    $e[] = "$emp: los meses de bonificación suman " . $this->euros($suma) . ' y lo bonificado es ' . $this->euros($bonif) . '.';
                }
                if ($coste->periodos->contains(fn ($p) => (int) $p->mes < 1 || (int) $p->mes > 12)) {
                    $e[] = "$emp: hay un mes de bonificación fuera de 1 a 12.";
                }
            }
        }

        return array_values(array_unique($e));
    }

    /* ================================================================== */
    /*  Generación                                                         */
    /* ================================================================== */

    public function generarAcciones(Collection $formaciones): string
    {
        [$doc, $raiz] = $this->documento_('AccionesFormativas');

        foreach ($formaciones as $f) {
            $f->loadMissing('areaProfesional');
            $a = $this->hijo($doc, $raiz, 'AccionFormativa');
            $this->hijo($doc, $a, 'codAccion', (string) $f->codigo_accion);
            $this->hijo($doc, $a, 'nombreAccion', mb_substr($f->nombre, 0, 255));
            $this->hijo($doc, $a, 'codGrupoAccion', $f->grupo_accion);
            if ($f->areaProfesional && mb_strlen($f->areaProfesional->codigo) === 4) {
                $this->hijo($doc, $a, 'codAreaProfesional', $f->areaProfesional->codigo);
            }

            $pr = (int) $f->horas_presenciales;
            $te = (int) $f->horas_teleformacion;
            switch ($this->valor($f->modalidad)) {
                case 'TELEFORMACION':
                    $m = $this->hijo($doc, $a, 'modalidadTeleformacion');
                    if ($pr > 0) $this->hijo($doc, $m, 'horasPr', $pr);
                    $this->hijo($doc, $m, 'horasTe', $te);
                    break;
                case 'MIXTA':
                    $m = $this->hijo($doc, $a, 'modalidadMixta');
                    $this->hijo($doc, $m, 'horasPr', $pr);
                    $this->hijo($doc, $m, 'horasTe', $te);
                    break;
                default:
                    $m = $this->hijo($doc, $a, 'modalidadPresencial');
                    $this->hijo($doc, $m, 'horasPr', $pr);
            }

            // 0 = básico, 1 = superior
            $this->hijo($doc, $a, 'nivelFormacion', $this->valor($f->nivel) === 'SUPERIOR' ? '1' : '0');
            $this->hijo($doc, $a, 'objetivos', $this->texto($f->objetivos));
            $this->hijo($doc, $a, 'contenidos', $this->texto($f->contenidos));

            // Empresas con informe de la RLT en grupos de esta acción (el más reciente de cada una)
            $rlt = EmpresaRLT::whereIn('curso_id', Curso::where('formacion_id', $f->id)->select('id'))
                ->orderByDesc('id')->get()->unique('empresa_id');
            $cifs = \App\Models\Empresa::whereIn('id', $rlt->pluck('empresa_id'))->pluck('cif', 'id');
            foreach ($rlt as $r) {
                $cif = strtoupper(trim((string) ($cifs[$r->empresa_id] ?? '')));
                if (! preg_match(self::PATRON_CIF, $cif)) {
                    continue;
                }
                $ep = $this->hijo($doc, $a, 'empParticipantes');
                $this->hijo($doc, $ep, 'cif', $cif);
                $inf = $this->hijo($doc, $ep, 'infRLT');
                $informa = $this->valor($r->informe_rlt) === 'SI';
                $this->hijo($doc, $inf, 'informaRLT', $informa ? 'S' : 'N');
                if ($informa && in_array($this->valor($r->valor_informe), ['F', 'D'], true)) {
                    $i = $this->hijo($doc, $inf, 'informe');
                    $this->hijo($doc, $i, 'valorinf', $this->valor($r->valor_informe));
                    if ($this->valor($r->valor_informe) === 'D' && $r->fecha_dis) {
                        $d = $this->hijo($doc, $i, 'discrepancia');
                        $this->hijo($doc, $d, 'fechaDis', \Carbon\Carbon::parse($r->fecha_dis)->format('d/m/Y'));
                        $this->hijo($doc, $d, 'resuelto15', $this->valor($r->resuelto_15) === 'SI' ? 'S' : 'N');
                    }
                }
            }
        }

        return $doc->saveXML();
    }

    public function generarInicio(Collection $cursos): string
    {
        [$doc, $raiz] = $this->documento_('grupos');

        foreach ($cursos as $c) {
            $c->loadMissing(['formacion', 'centro.empresa', 'calendario', 'docentes.persona', 'empresas', 'alumnos', 'aulaVirtual']);
            $modalidad = $this->valor($c->modalidad);
            $g = $this->hijo($doc, $raiz, 'grupo');

            $this->hijo($doc, $g, 'idAccion', $this->idAccion($c));
            $this->hijo($doc, $g, 'idGrupo', (string) (int) $c->codigo_grupo);
            $this->hijo($doc, $g, 'descripcion', mb_substr($c->formacion?->nombre ?? 'Grupo ' . $c->codigo_grupo, 0, 100));
            $this->hijo($doc, $g, 'NumeroParticipante', $c->alumnos->count());
            $this->hijo($doc, $g, 'fechaInicio', $c->fecha_inicio->format('d/m/Y'));
            $this->hijo($doc, $g, 'fechaFin', $c->fecha_fin->format('d/m/Y'));
            [$responsable, $telefono] = $this->responsable($c);
            $this->hijo($doc, $g, 'responsable', mb_substr($responsable, 0, 100));
            $this->hijo($doc, $g, 'telefonoContacto', $telefono);

            // Curso mixto: cada día del calendario es presencial o de teleformación (curso_calendario.modalidad)
            $sesionesPresenciales = $c->calendario->reject(fn ($d) => $d->esTeleformacion($c));
            $sesionesTele = $modalidad === 'MIXTA' ? $c->calendario->filter(fn ($d) => $d->esTeleformacion($c)) : collect();
            // (en teleformación pura todos los días son de teleformación: los días de la semana salen de todo el calendario)
            $dias = $modalidad === 'TELEFORMACION' ? $this->dias($c) : $this->dias($c, $sesionesPresenciales);

            if (in_array($modalidad, ['PRESENCIAL', 'MIXTA'], true)) {
                $p = $this->hijo($doc, $g, 'jornadaPresencial');
                $centro = $c->centro;
                $ce = $this->hijo($doc, $p, 'centro');
                $this->hijo($doc, $ce, 'cif', strtoupper((string) $centro->empresa?->cif));
                $this->datosCentro($doc, $ce, $centro, $centro->nombre);

                $lugar = $this->hijo($doc, $p, 'lugarImparticion');
                $this->datosCentro($doc, $lugar, $centro, trim($centro->nombre . ($c->aula ? ' - ' . $c->aula : '')));

                $this->horario($doc, $p, (float) $c->horas_presenciales, $c, $dias);

                // Solo los días presenciales: los de teleformación no tienen lugar de impartición
                foreach ($sesionesPresenciales->sortBy('fecha') as $dia) {
                    $cal = $this->hijo($doc, $p, 'calendario');
                    $this->hijo($doc, $cal, 'fecha_imparticion', $dia->fecha->format('d/m/Y'));
                    foreach (['hora_inicio1' => 'horario_inicio_tramo1', 'hora_fin1' => 'horario_fin_tramo1', 'hora_inicio2' => 'horario_inicio_tramo2', 'hora_fin2' => 'horario_fin_tramo2'] as $campo => $etiqueta) {
                        if ($h = $this->hora($dia->$campo)) {
                            $this->hijo($doc, $cal, $etiqueta, $h);
                        }
                    }
                }

                foreach ($this->tutores($c, 'presencial') as [$cd, $horas]) {
                    $this->tutor($doc, $this->hijo($doc, $p, 'Tutor'), $cd, $horas);
                }
            }

            if (in_array($modalidad, ['TELEFORMACION', 'MIXTA'], true)) {
                $t = $this->hijo($doc, $g, 'distanciaTeleformacion');
                $diasTele = $sesionesTele->isNotEmpty() ? $this->dias($c, $sesionesTele) : $dias;
                $this->horario($doc, $t, (float) $c->horas_teleformacion, $c, $diasTele ?: 'LMXJV');
                $tutorias = DocenteTutoria::whereIn('curso_docente_id', $c->docentes->pluck('id'))->get()->groupBy('curso_docente_id');
                foreach ($this->tutores($c, 'tele') as [$cd, $horas]) {
                    $tu = $this->hijo($doc, $t, 'Tutor');
                    $this->tutor($doc, $tu, $cd, $horas);
                    foreach ($tutorias[$cd->id] ?? [] as $tt) {
                        $nodo = $this->hijo($doc, $tu, 'tutoria');
                        $tipo = $this->hijo($doc, $nodo, 'tipoTutoria');
                        $this->hijo($doc, $tipo, 'tutorias', self::TUTORIA[$this->valor($tt->tipo_tutoria)] ?? 4);
                        $this->hijo($doc, $nodo, 'descripcion', mb_substr((string) $tt->descripcion, 0, 50));
                    }
                }
            }

            // Aula virtual: solo en presencial (en teleformación la tabla guarda la plataforma, que no va aquí)
            $aula = $c->aulaVirtual;
            if ($modalidad === 'PRESENCIAL' && $aula) {
                $av = $this->hijo($doc, $g, 'aulaVirtual');
                if (filled($aula->medio)) $this->hijo($doc, $av, 'medio', mb_substr($aula->medio, 0, 100));
                $conexion = $aula->url_plataforma ?: $aula->conexion;
                if (filled($conexion)) $this->hijo($doc, $av, 'conexion', mb_substr($conexion, 0, 100));
                if (filled($aula->contacto)) $this->hijo($doc, $av, 'contacto', mb_substr($aula->contacto, 0, 100));
                if (preg_match('/^[0-9]{9}$/', (string) $aula->telefono)) $this->hijo($doc, $av, 'telefono', $aula->telefono);
                $this->hijo($doc, $av, 'bimodal', $this->valor($aula->bimodal) === 'SI' ? 'true' : 'false');
                $this->hijo($doc, $av, 'sinParticipantesEnCentro', $this->valor($aula->sin_participantes_en_centro) === 'SI' ? 'true' : 'false');
                $this->hijo($doc, $av, 'sinDocentesEnCentro', $this->valor($aula->sin_docentes_en_centro) === 'SI' ? 'true' : 'false');
            }

            // Empresas: jornadaLaboral = la formación es (al menos en parte) dentro de la jornada de sus alumnos
            $eps = $this->hijo($doc, $g, 'EmpresasParticipantes');
            foreach ($c->empresas as $emp) {
                $e = $this->hijo($doc, $eps, 'empresa');
                $this->hijo($doc, $e, 'cifEmpresaParticipante', strtoupper($emp->cif));
                $enJornada = $c->alumnos->where('empresa_id', $emp->id)->contains(fn ($a) => $this->valor($a->jornada_laboral) === 'SI');
                $this->hijo($doc, $e, 'jornadaLaboral', $enJornada ? 'true' : 'false');
            }

            if (filled($c->observaciones)) {
                $this->hijo($doc, $g, 'observaciones', mb_substr($c->observaciones, 0, 4000));
            }
        }

        return $doc->saveXML();
    }

    public function generarFin(Collection $cursos): string
    {
        [$doc, $raiz] = $this->documento_('grupos');

        foreach ($cursos as $c) {
            $c->loadMissing(['formacion', 'alumnos.persona', 'costes.empresa', 'costes.periodos']);
            $g = $this->hijo($doc, $raiz, 'grupo');
            $this->hijo($doc, $g, 'idAccion', $this->idAccion($c));
            $this->hijo($doc, $g, 'idGrupo', (string) (int) $c->codigo_grupo);

            $ps = $this->hijo($doc, $g, 'participantes');
            foreach ($c->alumnos->filter(fn ($a) => $this->valor($a->finalizado) === 'SI') as $a) {
                $p = $this->hijo($doc, $ps, 'participante');
                [$numero, $tipo] = $this->documento($a->persona);
                $this->hijo($doc, $p, 'nif', $numero);
                $this->hijo($doc, $p, 'N_TIPO_DOCUMENTO', $tipo);
                $this->hijo($doc, $p, 'ERTE_RD_ley', $this->siNo($a->erte));
                $this->hijo($doc, $p, 'email', trim($a->persona->email));
                $this->hijo($doc, $p, 'telefono', $this->soloCifras($a->persona->telefono));
                $this->hijo($doc, $p, 'discapacidad', $this->siNo($a->certificado_discapacidad));
                $this->hijo($doc, $p, 'afectadosTerrorismo', $this->siNo($a->certificado_afectado_terrorismo));
                $this->hijo($doc, $p, 'afectadosViolenciaGenero', $this->siNo($a->certificado_afectado_violencia_genero));
                $this->hijo($doc, $p, 'categoriaprofesional', self::CATEGORIA[$this->valor($a->categoria_profesional)]);
                $this->hijo($doc, $p, 'nivelestudios', self::NIVEL_ESTUDIOS[$this->valor($a->nivel_estudio)]);
                $this->hijo($doc, $p, 'DiplomaAcreditativo', $this->valor($a->diploma) === 'SI' ? 'S' : 'N');
                $this->hijo($doc, $p, 'fijoDiscontinuo', $this->siNo($a->fijo_discontinuo));
            }

            $cs = $this->hijo($doc, $g, 'costes');
            foreach ($c->costes as $coste) {
                $n = $this->hijo($doc, $cs, 'coste');
                $this->hijo($doc, $n, 'cifagrupada', strtoupper((string) $coste->empresa?->cif));
                foreach (['directos', 'indirectos', 'organizacion', 'salariales'] as $campo) {
                    $this->hijo($doc, $n, $campo, $this->importe($coste->$campo));
                }
                if ($coste->periodos->isNotEmpty()) {
                    $pers = $this->hijo($doc, $n, 'periodos');
                    foreach ($coste->periodos->sortBy('mes') as $per) {
                        $pe = $this->hijo($doc, $pers, 'periodo');
                        $this->hijo($doc, $pe, 'mes', (int) $per->mes);
                        $this->hijo($doc, $pe, 'importe', $this->importe($per->importe));
                    }
                }
            }
        }

        return $doc->saveXML();
    }

    /* ================================================================== */
    /*  Validación con el XSD y archivo                                    */
    /* ================================================================== */

    // Errores del XSD (vacío = válido). Usa el esquema del año o, si FUNDAE aún no ha publicado el
    // de ese año, el más reciente anterior que haya en resources/fundae/xsd.
    public function validar(string $xml, string $tipo, int $anio): array
    {
        $xsd = $this->esquema($tipo, $anio);
        if (! $xsd) {
            return ['No hay ningún esquema de FUNDAE (' . self::ESQUEMAS[$tipo] . ') en resources/fundae/xsd: no se ha podido validar.'];
        }

        $previo = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $doc = new DOMDocument();
        $doc->loadXML($xml);
        $ok = $doc->schemaValidate($xsd);
        $errores = $ok ? [] : collect(libxml_get_errors())
            ->map(fn ($e) => 'Línea ' . $e->line . ': ' . trim($e->message))
            ->unique()->take(20)->values()->all();
        libxml_clear_errors();
        libxml_use_internal_errors($previo);

        return $errores;
    }

    // Ruta del XSD del año (o del último año anterior disponible)
    public function esquema(string $tipo, int $anio): ?string
    {
        $anios = collect(glob(resource_path('fundae/xsd/*'), GLOB_ONLYDIR))
            ->map(fn ($d) => (int) basename($d))->filter(fn ($a) => $a > 0 && $a <= $anio)->sortDesc();
        foreach ($anios as $a) {
            $ruta = resource_path("fundae/xsd/$a/" . self::ESQUEMAS[$tipo]);
            if (is_file($ruta)) {
                return $ruta;
            }
        }

        return null;
    }

    /**
     * Guarda una copia del fichero (FUNDAE pide conservar la documentación 4 años).
     * Si lleva varios grupos, además guarda en cada curso su propio fichero, para que cada uno tenga sus XML.
     * Devuelve la ruta del fichero completo.
     */
    public function archivar(string $xml, string $tipo, Collection $cursos): string
    {
        $ruta = 'fundae/xml/' . now()->format('Y') . '/' . now()->format('Ymd_His') . "_$tipo.xml";
        Storage::disk('local')->put($ruta, $xml);

        if ($tipo !== 'acciones') {
            foreach ($cursos as $c) {
                $propio = $cursos->count() === 1 ? $xml
                    : ($tipo === 'inicio' ? $this->generarInicio(collect([$c])) : $this->generarFin(collect([$c])));
                $this->archivarCurso($c, $tipo, $propio);
            }
        }

        return $ruta;
    }

    /**
     * Guarda el fichero en la carpeta del curso y lo apunta en su comunicación de inicio o finalización.
     * $tipo: acciones (el de su acción formativa), inicio o fin.
     */
    public function archivarCurso(Curso $c, string $tipo, string $xml): string
    {
        $ruta = $this->carpetaCurso($c) . '/' . now()->format('Ymd_His') . "_$tipo.xml";
        Storage::disk('local')->put($ruta, $xml);

        $tipoCom = ['inicio' => 'INICIO', 'fin' => 'FINALIZACION'][$tipo] ?? null;
        if ($tipoCom) {
            ComunicacionFundae::where('curso_id', $c->id)->where('tipo', $tipoCom)
                ->update(['xml_ruta' => $ruta, 'xml_generado_at' => now()]);
        }

        return $ruta;
    }

    // Ficheros XML guardados de un curso, del más reciente al más antiguo
    public function historial(Curso $c): Collection
    {
        return collect(Storage::disk('local')->files($this->carpetaCurso($c)))
            ->filter(fn ($f) => preg_match('/(\d{8}_\d{6})_(acciones|inicio|fin)\.xml$/', $f))
            ->map(function ($f) {
                preg_match('/(\d{8}_\d{6})_(acciones|inicio|fin)\.xml$/', $f, $m);

                return (object) [
                    'nombre' => basename($f),
                    'ruta'   => $f,
                    'tipo'   => $m[2],
                    'texto'  => ['acciones' => 'Acción formativa', 'inicio' => 'Inicio del grupo', 'fin' => 'Finalización del grupo'][$m[2]],
                    'fecha'  => \Carbon\Carbon::createFromFormat('Ymd_His', $m[1]),
                ];
            })
            ->sortByDesc('nombre')->values();
    }

    public function carpetaCurso(Curso $c): string
    {
        return 'fundae/xml/cursos/' . $c->id;
    }

    // Con curso, el nombre lleva la acción y el grupo: InicioGrupos_1001-1_20261204_101500.xml
    public function nombreFichero(string $tipo, ?Curso $curso = null): string
    {
        $base = ['acciones' => 'AAFF', 'inicio' => 'InicioGrupos', 'fin' => 'FinGrupos'][$tipo];
        $grupo = $curso ? '_' . $this->idAccion($curso) . ($tipo === 'acciones' ? '' : '-' . $curso->codigo_grupo) : '';

        return $base . $grupo . '_' . now()->format('Ymd_His') . '.xml';
    }

    /* ================================================================== */
    /*  Auxiliares                                                         */
    /* ================================================================== */

    private function comprobarIdentificacion(Curso $c): array
    {
        $e = [];
        if (! preg_match('/^[0-9]{1,5}$/', $this->idAccion($c))) {
            $e[] = 'El código de acción tiene que ser un número de hasta 5 cifras.';
        }
        if (! preg_match('/^[0-9]{1,5}$/', (string) $c->codigo_grupo)) {
            $e[] = 'El código de grupo tiene que ser un número de hasta 5 cifras.';
        }
        if (! $c->fecha_inicio || ! $c->fecha_fin) {
            $e[] = 'Faltan las fechas del grupo.';
        }
        if ($c->formacion && ! $c->formacion->coincideCon($c)) {
            $e[] = 'El grupo no coincide con su acción formativa (modalidad, nivel u horas): FUNDAE lo rechazaría.';
        }

        return $e;
    }

    private function comprobarTutores(Curso $c, string $parte): array
    {
        $e = [];
        $tutores = $this->tutores($c, $parte);
        $nombreParte = $parte === 'tele' ? 'la parte de teleformación' : 'la parte presencial';
        if (! $tutores) {
            return ["No hay docentes con horas en $nombreParte."];
        }
        $tutorias = $parte === 'tele'
            ? DocenteTutoria::whereIn('curso_docente_id', $c->docentes->pluck('id'))->pluck('curso_docente_id')->unique()
            : collect();
        foreach ($tutores as [$cd, $horas]) {
            $quien = $this->nombre($cd->persona);
            $faltan = [];
            if (! $this->documento($cd->persona)) $faltan[] = 'DNI/NIE';
            if (! preg_match(self::PATRON_TELEFONO, $this->soloCifras($cd->persona?->telefono))) $faltan[] = 'teléfono';
            if (! preg_match(self::PATRON_EMAIL, (string) $cd->persona?->email)) $faltan[] = 'email válido';
            if (blank($cd->persona?->primer_apellido)) $faltan[] = 'primer apellido';
            if ($parte === 'tele' && ! $tutorias->contains($cd->id)) $faltan[] = 'tutoría (pestaña Docentes)';
            if ($faltan) {
                $e[] = "Docente $quien: falta " . implode(', ', $faltan) . '.';
            }
        }

        return $e;
    }

    // [[CursoDocente, horas], ...] de la parte presencial o de teleformación (horas ≥ 1)
    private function tutores(Curso $c, string $parte): array
    {
        $modalidad = $this->valor($c->modalidad);

        return $c->docentes->map(function (CursoDocente $cd) use ($parte, $modalidad) {
            $horas = $parte === 'tele' ? (float) $cd->horas_virtuales : (float) $cd->horas_presenciales;
            // Si no está repartido, en modalidades puras valen las horas del docente
            if ($horas <= 0 && $modalidad !== 'MIXTA') {
                $horas = (float) $cd->numero_horas;
            }

            return [$cd, round($horas, 2)];
        })->filter(fn ($t) => $t[1] >= 1)->values()->all();
    }

    private function tutor(DOMDocument $doc, DOMElement $nodo, CursoDocente $cd, float $horas): void
    {
        $p = $cd->persona;
        [$numero, $tipo] = $this->documento($p);
        $this->hijo($doc, $nodo, 'numeroHoras', $this->importe($horas));
        $this->hijo($doc, $nodo, 'tipoDocumento', $tipo);
        $this->hijo($doc, $nodo, 'documento', $numero);
        $this->hijo($doc, $nodo, 'nombre', mb_substr(trim($p->nombre), 0, 30));
        $this->hijo($doc, $nodo, 'apellido1', mb_substr(trim($p->primer_apellido), 0, 30));
        if (filled($p->segundo_apellido)) {
            $this->hijo($doc, $nodo, 'apellido2', mb_substr(trim($p->segundo_apellido), 0, 30));
        }
        $this->hijo($doc, $nodo, 'telefono', $this->soloCifras($p->telefono));
        $this->hijo($doc, $nodo, 'correoElectronico', trim($p->email));
    }

    private function horario(DOMDocument $doc, DOMElement $padre, float $horas, Curso $c, string $dias): void
    {
        $h = $this->hijo($doc, $padre, 'horario');
        $this->hijo($doc, $h, 'horaTotales', $this->importe($horas));
        if (($ini = $this->hora($c->hora_inicio)) && ($fin = $this->hora($c->hora_final))) {
            $this->hijo($doc, $h, 'horaInicioTramo1', $ini);
            $this->hijo($doc, $h, 'horaFinTramo1', $fin);
        }
        $this->hijo($doc, $h, 'dias', $dias);
    }

    private function datosCentro(DOMDocument $doc, DOMElement $nodo, $centro, string $nombre): void
    {
        $this->hijo($doc, $nodo, 'nombreCentro', mb_substr($nombre, 0, 100));
        $this->hijo($doc, $nodo, 'direccionDetallada', mb_substr((string) $centro->direccion, 0, 100));
        $this->hijo($doc, $nodo, 'codPostal', (string) $centro->codigo_postal);
        $this->hijo($doc, $nodo, 'localidad', mb_substr((string) $centro->municipio, 0, 75));
    }

    // Días de la semana con sesión, en el orden de FUNDAE (LMXJVSD)
    private function dias(Curso $c, ?\Illuminate\Support\Collection $sesiones = null): string
    {
        return ($sesiones ?? $c->calendario)->map(fn ($d) => $d->fecha->dayOfWeekIso)->unique()->sort()
            ->map(fn ($n) => self::DIAS[$n])->implode('');
    }

    // Responsable del grupo: el coordinador del curso o, si no hay, el de la configuración
    private function responsable(Curso $c): array
    {
        $contacto = $c->contactos()->with('persona')->first();
        $persona = $contacto?->persona;
        $nombre = $persona ? $this->nombre($persona) : (string) config('fundae.entidad.responsable');
        $telefono = $this->soloCifras($persona?->telefono ?: config('fundae.entidad.telefono'));

        return [trim($nombre), $telefono];
    }

    private function idAccion(Curso $c): string
    {
        return (string) ($c->formacion?->codigo_accion ?? $c->codigo_accion);
    }

    // [número, tipo FUNDAE] (10 = NIF, 60 = NIE) o null si no tiene
    private function documento(?Persona $p): ?array
    {
        if (! $p) return null;
        if (filled($p->DNI)) return [strtoupper(trim($p->DNI)), 10];
        if (filled($p->NIE)) return [strtoupper(trim($p->NIE)), 60];

        return null;
    }

    private function nombre(?Persona $p): string
    {
        return $p ? trim($p->nombre . ' ' . $p->primer_apellido . ' ' . $p->segundo_apellido) : '—';
    }

    private function documento_(string $raiz): array
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->xmlStandalone = true;
        $doc->formatOutput = true;
        $nodo = $doc->createElement($raiz);
        $doc->appendChild($nodo);

        return [$doc, $nodo];
    }

    private function hijo(DOMDocument $doc, DOMElement $padre, string $nombre, $valor = null): DOMElement
    {
        $n = $doc->createElement($nombre);
        if ($valor !== null) {
            $n->appendChild($doc->createTextNode((string) $valor));
        }
        $padre->appendChild($n);

        return $n;
    }

    private function valor($v): ?string
    {
        return $v instanceof BackedEnum ? (string) $v->value : ($v === null ? null : (string) $v);
    }

    private function siNo($v): string
    {
        return $this->valor($v) === 'SI' ? 'true' : 'false';
    }

    private function hora($h): ?string
    {
        if (blank($h)) return null;
        $t = substr((string) $h, 0, 5);

        return preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $t) ? $t : null;
    }

    private function importe($n): string
    {
        $s = number_format(round((float) $n, 2), 2, '.', '');

        return rtrim(rtrim($s, '0'), '.') ?: '0';
    }

    private function texto(?string $t): string
    {
        return trim(preg_replace('/[^\P{C}\n\t]/u', '', (string) $t));
    }

    private function soloCifras($t): string
    {
        return preg_replace('/\D/', '', (string) $t);
    }

    private function euros(float $n): string
    {
        return number_format($n, 2, ',', '.') . ' €';
    }
}
