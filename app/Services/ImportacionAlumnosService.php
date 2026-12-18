<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\Empresa;
use App\Models\Enums\AreaFuncional;
use App\Models\Enums\CategoriaProfesional;
use App\Models\Enums\NivelEstudio;
use App\Models\Persona;
use App\Models\Rol;
use App\Support\LectorHojaCalculo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Matricula alumnos en un curso a partir de un Excel (.xlsx) o CSV.
 * Cada fila es un alumno: se busca por DNI/NIE y, si no existe, se crea en `persona`.
 * La empresa de cada alumno se busca por CIF o por nombre.
 * Todo o nada: si una fila tiene un error no se guarda ninguna.
 */
class ImportacionAlumnosService
{
    private const MAX_ERRORES = 50;

    // Columna => otras formas de escribir su cabecera (ya normalizadas)
    private const COLUMNAS = [
        'dni_nie'                               => ['dni', 'nie', 'documento', 'dni_o_nie', 'nif'],
        'nombre'                                => [],
        'primer_apellido'                       => ['apellido_1', 'apellido1', '1_apellido', 'apellidos'],
        'segundo_apellido'                      => ['apellido_2', 'apellido2', '2_apellido'],
        'fecha_nacimiento'                      => ['fecha_de_nacimiento', 'nacimiento', 'fecha_nacimiento_dd_mm_aaaa'],
        'genero'                                => ['sexo', 'genero_hombre_mujer'],
        'nacionalidad'                          => [],
        'telefono'                              => ['movil', 'telefono_movil'],
        'direccion'                             => ['domicilio'],
        'email'                                 => ['correo', 'correo_electronico', 'e_mail'],
        'numero_seguridad_social'               => ['nss', 'n_seguridad_social', 'num_seguridad_social', 'seguridad_social', 'numero_de_seguridad_social', 'n_seg_social', 'n_de_la_seguridad_social', 'no_seguridad_social', 'no_seg_social', 'num_ss', 'n_ss'],
        'lopd'                                  => ['acepta_lopd', 'lopd_si_no'],
        'empresa'                               => ['cif_empresa', 'empresa_cif', 'cif', 'empresa_cif_o_nombre'],
        'categoria_profesional'                 => ['categoria'],
        'nivel_estudio'                         => ['nivel_estudios', 'nivel_de_estudios', 'estudios'],
        'jornada_laboral'                       => ['en_jornada_laboral', 'dentro_de_jornada'],
        'horas_en_jornada'                      => ['horas_dentro_de_jornada'],
        'erte'                                  => ['en_erte'],
        'fijo_discontinuo'                      => [],
        'excedencia'                            => ['en_excedencia'],
        'diploma'                               => [],
        'certificado_discapacidad'              => ['discapacidad'],
        'certificado_afectado_terrorismo'       => ['afectado_terrorismo', 'terrorismo', 'victima_terrorismo'],
        'certificado_afectado_violencia_genero' => ['afectado_violencia_genero', 'violencia_genero', 'victima_violencia_genero'],
        'grupo_cotizacion'                      => ['grupo_de_cotizacion'],
        'area_funcional'                        => ['area'],
    ];

    // Obligatorios solo si la persona es nueva
    private const DATOS_PERSONA = [
        'nombre'                  => 'el nombre',
        'primer_apellido'         => 'el primer apellido',
        'fecha_nacimiento'        => 'la fecha de nacimiento',
        'genero'                  => 'el género',
        'nacionalidad'            => 'la nacionalidad',
        'telefono'                => 'el teléfono',
        'direccion'               => 'la dirección',
        'email'                   => 'el email',
        'numero_seguridad_social' => 'el nº de la Seguridad Social',
        'lopd'                    => 'la LOPD (SI/NO)',
    ];

    private const SI_NO = [
        'erte', 'fijo_discontinuo', 'excedencia', 'diploma', 'certificado_discapacidad',
        'certificado_afectado_terrorismo', 'certificado_afectado_violencia_genero',
    ];

    public function __construct(
        private CursoService $cursos,
        private LimitesImparticionService $limites,
        private LectorHojaCalculo $lector,
    ) {}

    /**
     * @return array{nuevas: int, matriculados: int, ya_estaban: int}
     * @throws ValidationException con la lista de errores por fila (clave "excel")
     * @throws \DomainException por reglas del curso (plazas FUNDAE, curso cerrado, persona de baja...)
     */
    public function importar(Curso $curso, UploadedFile $archivo, int $personaId): array
    {
        try {
            $filas = $this->lector->leer($archivo->getRealPath(), $archivo->getClientOriginalExtension());
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['excel' => $e->getMessage()]);
        }

        $filas = array_map(fn($f) => $this->renombrarColumnas($f), $filas);
        if ($filas === []) {
            throw ValidationException::withMessages(['excel' => 'El archivo no tiene alumnos (la fila 1 son las cabeceras).']);
        }
        if (! array_key_exists('dni_nie', reset($filas)) || ! array_key_exists('empresa', reset($filas))) {
            throw ValidationException::withMessages(['excel' => 'Faltan las columnas "DNI/NIE" y "Empresa". Usa la plantilla.']);
        }

        $empresas = Empresa::visiblesPara(Rol::principal($personaId))->get(['id', 'cif', 'nombre']);
        $horasCurso = $this->limites->horasTotales($curso);
        $yaMatriculadas = CursoAlumno::where('curso_id', $curso->id)->pluck('persona_id')->map(fn($id) => (int) $id)->all();

        $errores = [];
        $preparadas = [];  // [fila, persona existente|null, datos persona nueva, datos matrícula]
        $vistos = [];      // documento/NSS => fila, para pillar duplicados dentro del Excel

        foreach ($filas as $numero => $fila) {
            $erroresFila = [];

            [$campoDoc, $documento] = $this->documento($fila['dni_nie'] ?? '');
            if ($documento === '') {
                $erroresFila[] = 'falta el DNI/NIE';
            } elseif (isset($vistos['doc:' . $documento])) {
                $erroresFila[] = "el DNI/NIE {$documento} ya está en la fila {$vistos['doc:' . $documento]}";
            } else {
                $vistos['doc:' . $documento] = $numero;
            }

            $persona = $documento !== '' ? Persona::where($campoDoc, $documento)->first() : null;
            $datosPersona = null;

            if (! $persona && $documento !== '') {
                [$datosPersona, $erroresPersona] = $this->datosPersonaNueva($fila, $campoDoc, $documento);
                $erroresFila = [...$erroresFila, ...$erroresPersona];

                $nss = preg_replace('/\D/', '', $datosPersona['numero_seguridad_social'] ?? '');
                if ($nss !== '' && isset($vistos['nss:' . $nss])) {
                    $erroresFila[] = "el nº de la Seguridad Social ya está en la fila {$vistos['nss:' . $nss]}";
                } elseif ($nss !== '') {
                    $vistos['nss:' . $nss] = $numero;
                }
            }

            [$matricula, $erroresMatricula] = $this->datosMatricula($fila, $empresas, $horasCurso);
            $erroresFila = [...$erroresFila, ...$erroresMatricula];

            if ($erroresFila) {
                $nombre = trim(($fila['nombre'] ?? '') . ' ' . ($fila['primer_apellido'] ?? '')) ?: ($persona?->nombre ?? '');
                $errores[] = "Fila {$numero}" . ($nombre !== '' ? " ({$nombre})" : '') . ': ' . implode('; ', $erroresFila) . '.';
                if (count($errores) >= self::MAX_ERRORES) {
                    $errores[] = 'Hay más errores; corrige estos y vuelve a subir el archivo.';
                    break;
                }
                continue;
            }

            $preparadas[] = [$numero, $persona, $datosPersona, $matricula];
        }

        if ($errores) {
            throw ValidationException::withMessages(['excel' => $errores]);
        }

        // Personas nuevas + matrícula en una sola transacción: si falla la matrícula no queda ninguna persona suelta
        return DB::transaction(function () use ($preparadas, $curso, $personaId, $yaMatriculadas) {
            $alumnos = [];
            $nuevas = 0;
            $yaEstaban = 0;

            foreach ($preparadas as [$numero, $persona, $datosPersona, $matricula]) {
                if (! $persona) {
                    $persona = Persona::create($datosPersona);
                    $nuevas++;
                } elseif (in_array((int) $persona->id, $yaMatriculadas, true)) {
                    $yaEstaban++;
                    continue;
                }
                $alumnos[] = ['persona_id' => $persona->id] + $matricula;
            }

            $matriculados = $alumnos ? $this->cursos->matricularAlumnos($curso, $alumnos, $personaId) : 0;

            return ['nuevas' => $nuevas, 'matriculados' => $matriculados, 'ya_estaban' => $yaEstaban];
        });
    }

    /* ------------------------------------------------------------------ */

    // Pasa las cabeceras alternativas a su nombre de columna ("NSS" → numero_seguridad_social)
    private function renombrarColumnas(array $fila): array
    {
        $resultado = [];
        foreach ($fila as $cabecera => $valor) {
            foreach (self::COLUMNAS as $columna => $alias) {
                if ($cabecera === $columna || in_array($cabecera, $alias, true)) {
                    $resultado[$columna] = $valor;
                    continue 2;
                }
            }
        }

        return $resultado;
    }

    // ['DNI'|'NIE', '12345678Z']
    private function documento(string $valor): array
    {
        $doc = strtoupper(preg_replace('/[\s.\-\/]/', '', $valor));

        return [preg_match('/^[XYZ]/', $doc) ? 'NIE' : 'DNI', $doc];
    }

    /** @return array{0: array, 1: string[]} */
    private function datosPersonaNueva(array $fila, string $campoDoc, string $documento): array
    {
        $errores = [];

        $faltan = array_values(array_filter(self::DATOS_PERSONA, fn($texto, $campo) => ($fila[$campo] ?? '') === '', ARRAY_FILTER_USE_BOTH));
        if ($faltan) {
            $errores[] = 'no está en la base de datos y falta ' . $this->enumerar($faltan);
        }

        $patron = $campoDoc === 'NIE' ? '/^[XYZ]\d{7}[A-Z]$/' : '/^\d{8}[A-Z]$/';
        if (! preg_match($patron, $documento)) {
            $errores[] = $campoDoc === 'NIE'
                ? "el NIE {$documento} debe ser X, Y o Z + 7 números + letra"
                : "el DNI {$documento} debe tener 8 números y una letra";
        } elseif ('TRWAGMYFPDXBNJZSQVHLCKE'[(int) strtr(substr($documento, 0, 8), 'XYZ', '012') % 23] !== $documento[8]) {
            $errores[] = "la letra del {$campoDoc} {$documento} no es correcta";
        }

        $fecha = null;
        if (($fila['fecha_nacimiento'] ?? '') !== '') {
            $fecha = $this->fecha($fila['fecha_nacimiento']);
            if (! $fecha) {
                $errores[] = 'la fecha de nacimiento no es válida (usa dd/mm/aaaa)';
            } elseif ($fecha->isFuture()) {
                $errores[] = 'la fecha de nacimiento no puede ser futura';
            }
        }

        $genero = null;
        if (($fila['genero'] ?? '') !== '') {
            $genero = match ($this->clave($fila['genero'])) {
                'H', 'HOMBRE', 'V', 'VARON', 'MASCULINO' => 'HOMBRE',
                'M', 'MUJER', 'FEMENINO'                 => 'MUJER',
                default                                  => null,
            };
            if (! $genero) {
                $errores[] = 'el género tiene que ser HOMBRE o MUJER';
            }
        }

        $lopd = ($fila['lopd'] ?? '') !== '' ? $this->siNo($fila['lopd']) : null;
        if (($fila['lopd'] ?? '') !== '' && ! $lopd) {
            $errores[] = 'la LOPD tiene que ser SI o NO';
        }

        $email = $fila['email'] ?? '';
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errores[] = "el email {$email} no es válido";
        }

        foreach (['nombre' => 45, 'primer_apellido' => 45, 'segundo_apellido' => 45, 'nacionalidad' => 45, 'telefono' => 20, 'direccion' => 150, 'email' => 100, 'numero_seguridad_social' => 20] as $campo => $max) {
            if (mb_strlen($fila[$campo] ?? '') > $max) {
                $errores[] = str_replace('_', ' ', $campo) . " pasa de {$max} caracteres";
            }
        }

        // Igual que en el alta manual: el NSS no puede ser de otra persona
        $nss = preg_replace('/\D/', '', $fila['numero_seguridad_social'] ?? '');
        if ($nss !== '') {
            $otra = Persona::whereRaw("REPLACE(REPLACE(REPLACE(numero_seguridad_social, ' ', ''), '/', ''), '-', '') = ?", [$nss])->first();
            if ($otra) {
                $docOtra = $otra->DNI ?: $otra->NIE ?: 'sin documento';
                $errores[] = "su nº de la Seguridad Social ya es de {$otra->nombre} {$otra->primer_apellido} ({$docOtra}); revisa el DNI/NIE";
            }
        }

        $datos = [
            'nombre'                  => $fila['nombre'] ?? '',
            'primer_apellido'         => $fila['primer_apellido'] ?? '',
            'segundo_apellido'        => ($fila['segundo_apellido'] ?? '') ?: null,
            'fecha_nacimiento'        => $fecha?->toDateString(),
            'genero'                  => $genero,
            'nacionalidad'            => $fila['nacionalidad'] ?? '',
            'telefono'                => $fila['telefono'] ?? '',
            'direccion'               => $fila['direccion'] ?? '',
            'email'                   => $email,
            'DNI'                     => $campoDoc === 'DNI' ? $documento : null,
            'NIE'                     => $campoDoc === 'NIE' ? $documento : null,
            'numero_seguridad_social' => $fila['numero_seguridad_social'] ?? '',
            'LOPD'                    => $lopd,
        ];

        return [$datos, $errores];
    }

    /** @return array{0: array, 1: string[]} */
    private function datosMatricula(array $fila, Collection $empresas, float $horasCurso): array
    {
        $errores = [];
        $datos = [];

        // Empresa: por CIF y, si no, por nombre exacto (sin distinguir mayúsculas)
        $valorEmpresa = trim($fila['empresa'] ?? '');
        if ($valorEmpresa === '') {
            $errores[] = 'falta la empresa (CIF o nombre)';
        } else {
            $cif = strtoupper(preg_replace('/[\s.\-]/', '', $valorEmpresa));
            $empresa = $empresas->first(fn($e) => strtoupper(preg_replace('/[\s.\-]/', '', (string) $e->cif)) === $cif)
                ?? $empresas->first(fn($e) => mb_strtolower(trim($e->nombre)) === mb_strtolower($valorEmpresa));
            if ($empresa) {
                $datos['empresa_id'] = $empresa->id;
            } else {
                $errores[] = "no se encuentra la empresa \"{$valorEmpresa}\" (créala antes o revisa el CIF)";
            }
        }

        $categoria = CategoriaProfesional::tryFrom($this->clave($fila['categoria_profesional'] ?? ''));
        if ($categoria) {
            $datos['categoria_profesional'] = $categoria->value;
        } else {
            $errores[] = ($fila['categoria_profesional'] ?? '') === '' ? 'falta la categoría profesional' : 'la categoría profesional no es válida';
        }

        $nivel = NivelEstudio::tryFrom($this->clave($fila['nivel_estudio'] ?? ''));
        if ($nivel) {
            $datos['nivel_estudio'] = $nivel->value;
        } else {
            $errores[] = ($fila['nivel_estudio'] ?? '') === '' ? 'falta el nivel de estudios' : 'el nivel de estudios no es válido';
        }

        // Sí/No: vacío = NO
        foreach ([...self::SI_NO, 'jornada_laboral'] as $campo) {
            $valor = $fila[$campo] ?? '';
            $siNo = $valor === '' ? 'NO' : $this->siNo($valor);
            if ($siNo) {
                $datos[$campo] = $siNo;
            } else {
                $errores[] = str_replace('_', ' ', $campo) . ' tiene que ser SI o NO';
            }
        }

        $horas = str_replace(',', '.', $fila['horas_en_jornada'] ?? '');
        if ($horas !== '') {
            if (! is_numeric($horas) || $horas < 0) {
                $errores[] = 'las horas en jornada tienen que ser un número';
            } elseif ((float) $horas > $horasCurso + 0.001) {
                $errores[] = "las horas en jornada ({$horas}) pasan de las del curso ({$horasCurso})";
            }
        }
        $datos['horas_en_jornada'] = $horas;

        $grupo = $fila['grupo_cotizacion'] ?? '';
        if ($grupo !== '') {
            $grupo = (int) $grupo; // "5 · Oficiales administrativos" → 5
            if ($grupo >= 1 && $grupo <= 11) {
                $datos['grupo_cotizacion'] = $grupo;
            } else {
                $errores[] = 'el grupo de cotización va del 1 al 11';
            }
        }

        if (($fila['area_funcional'] ?? '') !== '') {
            $area = AreaFuncional::tryFrom($this->clave($fila['area_funcional']));
            if ($area) {
                $datos['area_funcional'] = $area->value;
            } else {
                $errores[] = 'el área funcional no es válida';
            }
        }

        return [$datos, $errores];
    }

    // "Mando intermedio" → MANDO_INTERMEDIO, "ESO/EGB" → ESO_EGB, "Sí" → SI
    private function clave(string $valor): string
    {
        return trim(preg_replace('/[^A-Z0-9]+/', '_', Str::upper(Str::ascii(trim($valor)))), '_');
    }

    private function siNo(string $valor): ?string
    {
        return match ($this->clave($valor)) {
            'SI', 'S', 'X', '1', 'YES', 'TRUE', 'VERDADERO' => 'SI',
            'NO', 'N', '0', 'FALSE', 'FALSO'               => 'NO',
            default                                        => null,
        };
    }

    // Excel guarda las fechas como número de días desde 1899-12-30; en texto se aceptan dd/mm/aaaa, dd-mm-aa y aaaa-mm-dd
    private function fecha(string $valor): ?Carbon
    {
        $valor = trim($valor);
        if (is_numeric($valor)) {
            return Carbon::create(1899, 12, 30)->addDays((int) floor((float) $valor));
        }

        $valor = str_replace(['-', '.'], '/', preg_replace('/\s.*$/', '', $valor)); // sin la hora, si la trae
        if (preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $valor, $m)) {
            [$a, $mes, $dia] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{2}|\d{4})$#', $valor, $m)) {
            [$dia, $mes, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            if (strlen($m[3]) === 2) {
                $a += $a > (int) date('y') ? 1900 : 2000;
            }
        } else {
            return null;
        }

        return checkdate($mes, $dia, $a) ? Carbon::create($a, $mes, $dia)->startOfDay() : null;
    }

    private function enumerar(array $textos): string
    {
        $ultimo = array_pop($textos);

        return $textos ? implode(', ', $textos) . ' y ' . $ultimo : $ultimo;
    }
}
