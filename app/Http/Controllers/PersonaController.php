<?php

namespace App\Http\Controllers;

use App\Models\Curso;
use App\Models\Enums\Genero;
use App\Models\Enums\LOPD;
use App\Models\Enums\TipoRol;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\PersonaService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Throwable;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PersonaController extends Controller
{
    public function __construct(private PersonaService $personaService) {}

    /* =========================================================
     *  FORMULARIO Y TABLA (web)
     * ========================================================= */

    public function index(Request $request)
    {
        try {
            $acceso = $this->personaService->datosAcceso(Auth::user()->persona_id);

            if (! $acceso) {
                return $this->expulsar($request);
            }

            $filtros = $this->personaService->filtrosDe($request);

            return view('persona.index', ['personas' => $this->personaService->listado($filtros)] + $acceso + $filtros + $this->personaService->opcionesFiltro());
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el listado de personas.');
        }
    }

    // Muestra el formulario de alta
    public function create(Request $request)
    {
        try {
            $acceso = $this->personaService->datosAcceso(Auth::user()->persona_id);

            if (! $acceso) {
                return $this->expulsar($request);
            }

            $volver = $request->old('volver', url()->previous());

            return view('persona.formulario', $this->personaService->datosAlta($acceso['rol']) + $acceso + compact('volver'));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario de la persona.');
        }
    }

    // Guarda lo enviado desde el formulario y vuelve con mensaje
    public function store(Request $request)
    {
        $this->normalizarDocumento($request);
        $this->limitarAccesoAlAdmin($request);

        $datos = $request->validate(
            array_merge($this->reglas(), $this->reglasUsuario()),
            $this->mensajesConUsuario()
        );

        try {
            $conUsuario = $request->boolean('es_usuario');
            $this->personaService->crearConAcceso($this->personaService->soloPersona($datos), $conUsuario ? $datos : null);

            return redirect()
                ->route('persona.create')
                ->withInput($request->only('volver'))
                ->with('ok', $conUsuario ? 'Persona y usuario guardados correctamente.' : 'Persona guardada correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar la persona.');
        }
    }
    public function visualizarPersona(Persona $persona)
    {
        $conectadoId = Auth::user()?->persona_id;

        abort_unless($this->personaService->puedeVerPersonas($conectadoId), 403);

        return view('persona.visualizar', $this->personaService->datosVisualizar($persona, $conectadoId));
    }

    // Muestra el formulario con los datos de la persona para editarla
    public function editarFormulario(Request $request, $id)
    {
        $persona = Persona::with('usuario')->findOrFail($id);

        try {
            // Al volver de un error de validación se conserva a dónde había que regresar
            $volver = $request->old('volver', url()->previous());

            return view('persona.formulario', $this->personaService->datosEdicion($persona, Auth::user()->persona_id) + compact('volver'));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario de la persona.');
        }
    }

    // Guarda los cambios del formulario de edición y vuelve a donde estaba
    public function update(Request $request, $id)
    {
        $persona       = Persona::with('usuario')->findOrFail($id);
        $usuarioActual = $persona->usuario;

        $this->normalizarDocumento($request);

        // Solo el administrador gestiona el acceso, y nunca el de otro administrador
        $gestionaAcceso = $this->personaService->esAdmin(Auth::user()->persona_id)
            && ! $this->personaService->esAdmin($persona->id);

        // Reglas del bloque de usuario: solo se aplican si es_usuario = 1
        $reglasUsuario = $gestionaAcceso ? $this->reglasAcceso($usuarioActual) : [];

        $datos = $request->validate(array_merge($this->reglas($persona->id), $reglasUsuario), $this->mensajesConUsuario());

        try {
            $acceso = $gestionaAcceso && $request->boolean('es_usuario') ? $datos : null;

            $datosPersona = $this->personaService->soloPersona($datos);
            $datosPersona['persona_id'] = isset($datos['persona_id']) ? (int) $datos['persona_id'] : null;

            $this->personaService->actualizarConAcceso($persona, $datosPersona, $gestionaAcceso, $acceso);

            return redirect($this->urlVolver($request, route('persona.index')))
                ->with('ok', 'Persona actualizada correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido actualizar la persona.');
        }
    }

    public function bajaUsuario(Request $request, $id)
    {
        $persona = Persona::with('usuario')->findOrFail($id);

        // Que nadie se dé de baja a sí mismo y se quede sin acceso
        if ($persona->id === Auth::user()->persona_id) {
            return back()->with('error', 'No puedes darte de baja a ti mismo.');
        }

        try {
            $this->personaService->darDeBaja($persona);

            return back()->with('ok', $persona->usuario
                ? 'Persona y usuario dados de baja correctamente.'
                : 'Persona dada de baja correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido dar de baja a la persona.');
        }
    }
    public function eliminarPersona($id)
    {
        $persona = Persona::findOrFail($id);

        try {
            $this->personaService->eliminar($persona, (int) Auth::user()->persona_id);

            return back()->with('ok', 'Persona eliminada correctamente.');
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        } catch (QueryException $e) {
            // Sigue enlazada a otras tablas (cursos, presupuestos...) con claves foráneas
            report($e);

            return back()->with('error', 'No se puede eliminar: esta persona tiene cursos, presupuestos u otros datos asociados.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido eliminar la persona.');
        }
    }

    /* =========================================================
     *  API (JSON)
     * ========================================================= */

    public function crearRol(Request $request, $id)
    {
        $persona = Persona::findOrFail($id);

        $datos = $request->validate([
            'rol' => ['required', Rule::enum(TipoRol::class)],
        ], [
            'rol.required' => 'Debes seleccionar un rol.',
            'rol.enum'     => 'El rol seleccionado no es válido.',
        ]);

        try {
            $this->personaService->asignarRol($persona, $datos['rol']);

            return back()->with('ok', 'Rol asignado correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido asignar el rol.');
        }
    }

    public function listarPersona()
    {
        try {
            return response()->json($this->personaService->listar());
        } catch (Throwable $e) {
            return $this->errorJson($e, 'No se ha podido obtener el listado de personas.');
        }
    }

    public function obtenerUsuarioPorID($id)
    {
        $persona = Persona::findOrFail($id);

        return response()->json($persona);
    }

    public function crearConAcceso(array $datosPersona, ?array $acceso): Persona
    {
        return DB::transaction(function () use ($datosPersona, $acceso) {
            $this->comprobarDocumentoUnico($datosPersona);

            if ($acceso && Usuario::where('usuario', $acceso['usuario'])->exists()) {
                throw ValidationException::withMessages(['usuario' => 'Ese nombre de usuario ya está en uso.']);
            }

            // La nueva persona guarda la id del coordinador/comercial elegido
            $persona = $this->crear($datosPersona);

            // Y el elegido guarda la id de la nueva persona
            if (! empty($datosPersona['persona_id'])) {
                Persona::whereKey($datosPersona['persona_id'])
                    ->update(['persona_id' => $persona->id]);
            }

            if ($acceso) {
                Usuario::crearParaPersona($persona, $acceso['usuario'], $acceso['contrasena'], $acceso['rol_usuario']);
            }

            return $persona;
        });
    }

    public function agregarPersonaPorAlumno(Request $request, Curso $curso)
    {
        $this->normalizarDocumento($request);

        $datos = $request->validate($this->reglas(), $this->mensajes());

        try {
            $this->personaService->crear($datos);

            return redirect("/curso/{$curso->id}/alumnos")->with('ok', 'Persona guardada correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar la persona.');
        }
    }

    public function actualizarPersona(Request $request, $id)
    {
        $persona = Persona::findOrFail($id);

        $this->normalizarDocumento($request);

        $datos = $request->validate($this->reglas($persona->getKey()), $this->mensajes());

        try {
            return response()->json($this->personaService->actualizar($persona, $datos), 200);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            return $this->errorJson($e, 'No se ha podido actualizar la persona.');
        }
    }
    public function altaUsuario(Request $request, $id)
{
    $persona = Persona::with('usuario')->findOrFail($id);

    try {
        $this->personaService->darDeAlta($persona);

        return back()->with('ok', $persona->usuario
            ? 'Persona y usuario dados de alta correctamente.'
            : 'Persona dada de alta correctamente.');
    } catch (Throwable $e) {
        return $this->errorAtras($e, 'No se ha podido dar de alta a la persona.');
    }
}
    /* =========================================================
     *  VALIDACIÓN
     * ========================================================= */

    private function reglas(?int $ignorarId = null): array
    {
        return [
            'nombre'                  => 'required|string|max:45',
            'primer_apellido'         => 'required|string|max:45',
            'segundo_apellido'        => 'nullable|string|max:45',
            'fecha_nacimiento'        => 'required|date|before_or_equal:today',
            'genero'                  => ['required', Rule::enum(Genero::class)],
            'nacionalidad'            => 'required|string|max:45',
            'telefono'                => 'required|string|max:20',
            'direccion'               => 'required|string|max:150',
            'email'                   => 'required|email|max:100',
            // Solo uno de los dos: DNI o NIE
            'DNI' => [
                'nullable',
                'required_without:NIE',
                'prohibits:NIE',
                'max:15',
                'regex:/^\d{8}[A-Z]$/',
                Rule::unique('persona', 'DNI')->ignore($ignorarId),
            ],
            'NIE' => [
                'nullable',
                'required_without:DNI',
                'max:15',
                'regex:/^[XYZ]\d{7}[A-Z]$/',
                Rule::unique('persona', 'NIE')->ignore($ignorarId),
            ],
                'numero_seguridad_social' => [
                'required',
                'string',
                'max:20',
                function (string $atributo, mixed $valor, \Closure $fail) use ($ignorarId) {
                    // Se compara solo con los dígitos, así "28 1234..." y "28/1234..." cuentan igual
                    $limpio = preg_replace('/\D/', '', $valor);
                    if ($limpio === '') {
                        return;
                    }

                    $existente = Persona::query()
                        ->whereRaw("REPLACE(REPLACE(REPLACE(numero_seguridad_social, ' ', ''), '/', ''), '-', '') = ?", [$limpio])
                        ->when($ignorarId, fn ($q) => $q->where('id', '!=', $ignorarId))
                        ->first();

                    if ($existente) {
                        $nombre = trim($existente->nombre . ' ' . $existente->primer_apellido . ' ' . $existente->segundo_apellido);
                        $documento = $existente->NIE ? 'NIE ' . $existente->NIE : ($existente->DNI ? 'DNI ' . $existente->DNI : 'sin documento');
                        $consejo = $existente->NIE ? 'Verifica si ha cambiado de NIE a DNI.' : 'Verifica si es la misma persona.';

                        $fail("Esta persona ya está en la base de datos: {$nombre} ({$documento}). {$consejo}");
                    }
                },
            ],
            'LOPD'                    => ['required', Rule::enum(LOPD::class)],
            'persona_id'              => 'nullable|integer|exists:persona,id',
        ];
    }

    private function reglasUsuario(): array
    {
        return [
            'es_usuario'  => ['nullable', 'boolean'],
            'usuario'     => ['exclude_unless:es_usuario,1', 'required', 'string', 'max:45', Rule::unique('usuario', 'usuario')],
            'contrasena'  => ['exclude_unless:es_usuario,1', 'required', 'string', 'min:8', 'confirmed'],
            'rol_usuario' => ['exclude_unless:es_usuario,1', 'required', Rule::in($this->personaService->rolesAsignables())],
        ];
    }

    private function mensajes(): array
    {
        return [
            'required'                         => 'Este campo es obligatorio.',
            'max'                              => 'Máximo :max caracteres.',
            'email'                            => 'El email no es válido.',
            'date'                             => 'La fecha no es válida.',
            'enum'                             => 'El valor elegido no es válido.',
            'empresa_id.exists'                => 'La empresa elegida no existe.',
            'fecha_nacimiento.before_or_equal' => 'La fecha de nacimiento no puede ser futura.',
            'DNI.required_without'             => 'Debes indicar el DNI o el NIE.',
            'DNI.unique' => 'Ya existe una persona con ese DNI.',
            'NIE.unique' => 'Ya existe una persona con ese NIE.',
            'NIE.required_without'             => 'Debes indicar el DNI o el NIE.',
            'DNI.prohibits'                    => 'Indica solo el DNI o el NIE, no los dos.',
            'DNI.regex'                        => 'El DNI debe tener 8 números y una letra.',
            'NIE.regex'                        => 'El NIE debe empezar por X, Y o Z, seguido de 7 números y una letra.',
        ];
    }

    // Bloque de usuario: solo se aplica si es_usuario = 1.
    // $usuarioActual: si ya tiene usuario, la contraseña es opcional (vacía = se mantiene)
    private function reglasAcceso(?Usuario $usuarioActual): array
    {
        return [
            'es_usuario'  => ['nullable', 'boolean'],
            'usuario'     => ['exclude_unless:es_usuario,1', 'required', 'string', 'max:45', Rule::unique('usuario', 'usuario')->ignore($usuarioActual?->id)],
            'contrasena'  => ['exclude_unless:es_usuario,1', $usuarioActual ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
            'rol_usuario' => ['exclude_unless:es_usuario,1', 'required', Rule::in($this->personaService->rolesAsignables())],
        ];
    }

    private function mensajesConUsuario(): array
    {
        return array_merge($this->mensajes(), [
            'usuario.unique'       => 'Ese nombre de usuario ya existe.',
            'contrasena.confirmed' => 'Las contraseñas no coinciden.',
        ]);
    }

    /* =========================================================
     *  AUXILIARES
     * ========================================================= */

    // Solo el administrador puede dar acceso a la aplicación
    private function limitarAccesoAlAdmin(Request $request): void
    {
        if (! $this->personaService->esAdmin(Auth::user()->persona_id)) {
            $request->merge(['es_usuario' => 0]);
        }
    }

    private function expulsar(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['usuario' => 'No tienes acceso a la página.']);
    }

    // URL a la que volver tras guardar (campo oculto "volver" del formulario).
    // Solo se aceptan URLs de este mismo sitio, para evitar redirecciones a webs externas.
    private function urlVolver(Request $request, string $porDefecto): string
    {
        $volver = $request->input('volver');
        $host   = parse_url((string) $volver, PHP_URL_HOST);

        $esInterna = is_string($volver)
            && $volver !== ''
            && ($host === null || $host === $request->getHost())
            && ! str_starts_with($volver, '//');

        return $esInterna ? $volver : $porDefecto;
    }

    // DNI/NIE en mayúsculas y sin espacios; vacío => null
    private function normalizarDocumento(Request $request): void
    {
        $request->merge([
            'DNI' => $request->filled('DNI') ? strtoupper(trim($request->DNI)) : null,
            'NIE' => $request->filled('NIE') ? strtoupper(trim($request->NIE)) : null,
        ]);
    }

    private function errorAtras(Throwable $e, string $mensaje): RedirectResponse
    {
        report($e);

        return back()->withInput()->with('error', $mensaje);
    }

    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }

    private function errorJson(Throwable $e, string $mensaje): JsonResponse
    {
        report($e);

        return response()->json(['mensaje' => $mensaje], 500);
    }
}
