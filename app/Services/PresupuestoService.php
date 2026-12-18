<?php

namespace App\Services;

use App\Support\Paginacion;
use App\Models\CreditoFormativo;
use App\Models\Empresa;
use App\Models\EmpresaContacto;
use App\Models\Enums\EstadoPresupuesto;
use App\Models\Enums\Modalidad;
use App\Models\Enums\NivelFormacion;
use App\Models\Enums\RolEmpresa;
use App\Models\Enums\TipoRegistro;
use App\Models\Enums\TipoRol;
use App\Models\Formacion;
use App\Models\Persona;
use App\Models\Presupuesto;
use App\Models\PresupuestoPersona;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Enums\EstadoUsuario;
use App\Notifications\CursoPendienteDeCrear;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;

// Los métodos de estado lanzan DomainException cuando la acción no está permitida
class PresupuestoService
{
    public function __construct(private ComercialService $comercial) {}

    /* ------------------------------------------------------------------ */
    /*  Listado y ficha                                                    */
    /* ------------------------------------------------------------------ */

    // Devuelve ['presupuestos', 'pestanas', 'importeAbierto']
    // $filtros (opcional) sale de filtrosDe(): validez, número, empresa, formación y modalidad
    public function listado(?string $rol, int $personaId, string $filtro, bool $soloMios, string $buscar, array $filtros = []): array
    {
        // Coordinador cuyos presupuestos se ven: null = todos; 0 = ninguno (las ids empiezan en 1)
        $coordinadorId = match ($rol) {
            // El coordinador ve los suyos
            TipoRol::Coordinador->value => $personaId,
            // El comercial ve los de su coordinador (el que tiene la id del comercial en persona_id)
            TipoRol::Comercial->value   => Persona::conRol('Coordinador')->where('persona_id', $personaId)->value('id') ?? 0,
            // Administrador y demás: todos
            default                     => null,
        };

        $pendientes = [EstadoPresupuesto::Pendiente->value, EstadoPresupuesto::Pendiente->value];
        $fl = $filtros + ['fDesde' => '', 'fHasta' => '', 'numeroTexto' => '', 'empresaNombre' => '', 'formacionNombre' => '', 'modalidad' => ''];

        // El número (P-2026-0012) se calcula con el id: se usan los últimos dígitos escritos
        $numeroId = preg_match('/(\d+)\s*$/', $fl['numeroTexto'], $m) ? (int) $m[1] : null;

        // Lo que este usuario puede ver (sin filtros de búsqueda): también da la cabecera y las opciones de los desplegables
        $visibles = fn() => Presupuesto::query()
            // Coordinador: los suyos. Comercial: los de su coordinador. Resto: todos
            ->when($coordinadorId !== null, fn($q) => $q->whereIn('id', PresupuestoPersona::where('persona_id', $coordinadorId)->select('presupuesto_id')));

        $base = fn() => $visibles()
            ->when($soloMios, fn($q) => $q->whereIn('id', PresupuestoPersona::where('persona_id', $personaId)->select('presupuesto_id')))
            // Buscador antiguo (empresa o formación): se sigue aceptando por si algún enlace lo usa
            ->when($buscar !== '', fn($q) => $q->where(fn($w) => $w
                ->whereHas('empresa', fn($e) => $e->where('nombre', 'like', '%' . $buscar . '%'))
                ->orWhereHas('formacion', fn($f) => $f->where('nombre', 'like', '%' . $buscar . '%'))))
            ->when($fl['fDesde'] !== '', fn($q) => $q->whereDate('validez_hasta', '>=', $fl['fDesde']))
            ->when($fl['fHasta'] !== '', fn($q) => $q->whereDate('validez_hasta', '<=', $fl['fHasta']))
            ->when($fl['numeroTexto'] !== '', fn($q) => $numeroId !== null ? $q->where('id', $numeroId) : $q->whereRaw('1 = 0'))
            ->when($fl['empresaNombre'] !== '', fn($q) => $q->whereHas('empresa', fn($e) => $e->where('nombre', 'like', "%{$fl['empresaNombre']}%")))
            ->when($fl['formacionNombre'] !== '', fn($q) => $q->whereHas('formacion', fn($f) => $f->where('nombre', 'like', "%{$fl['formacionNombre']}%")))
            ->when($fl['modalidad'] !== '', fn($q) => $q->where('modalidad', $fl['modalidad']));

        $presupuestos = $base()
            ->with(['formacion:id,nombre', 'empresa:id,nombre', 'personas:id,nombre,primer_apellido', 'cursos:id,presupuesto_id,codigo_accion,codigo_grupo,estado_curso'])
            ->when($filtro === 'pendientes', fn($q) => $q->whereIn('estado_presupuesto', $pendientes))
            ->when($filtro === 'caducados', fn($q) => $q->whereIn('estado_presupuesto', $pendientes)->whereDate('validez_hasta', '<', today()))
            ->when(EstadoPresupuesto::tryFrom($filtro), fn($q, $e) => $q->where('estado_presupuesto', $e->value))
            ->orderByRaw('CASE WHEN estado_presupuesto IN (?, ?) THEN 0 ELSE 1 END', $pendientes)
            ->orderByDesc('id')
            ->paginate(Paginacion::POR_PAGINA)
            ->withQueryString();

        $contar = fn($q) => $q->count();
        $pestanas = [
            'pendientes' => ['Pendientes', $contar($base()->whereIn('estado_presupuesto', $pendientes))],
            'ENVIADO'    => ['Enviados Cliente', $contar($base()->where('estado_presupuesto', 'ENVIADO'))],
            'ACEPTADO'   => ['Aceptados', $contar($base()->where('estado_presupuesto', 'ACEPTADO'))],
            'RECHAZADO'  => ['Rechazados', $contar($base()->where('estado_presupuesto', 'RECHAZADO'))],
            'todos'      => ['Todos', $contar($base())],
        ];

        // La cabecera (abiertos e importe) es la situación general: no depende de los filtros de búsqueda
        $abiertosTotal  = $visibles()->whereIn('estado_presupuesto', $pendientes)->count();
        $importeAbierto = (float) $visibles()->whereIn('estado_presupuesto', $pendientes)->sum('importe_bonificado');

        // Opciones de los desplegables: solo de los presupuestos que este usuario puede ver
        $empresasFiltro    = Empresa::whereIn('id', $visibles()->whereNotNull('empresa_id')->select('empresa_id'))->orderBy('nombre')->pluck('nombre');
        $formacionesFiltro = Formacion::whereIn('id', $visibles()->whereNotNull('formacion_id')->select('formacion_id'))->orderBy('nombre')->pluck('nombre');
        $modalidadesFiltro = collect(Modalidad::cases())->mapWithKeys(fn($x) => [$x->value => ucfirst(strtolower($x->value))]);

        return array_merge(
            compact('presupuestos', 'pestanas', 'importeAbierto', 'abiertosTotal', 'empresasFiltro', 'formacionesFiltro', 'modalidadesFiltro'),
            $fl
        );
    }

    // Filtros nuevos de la barra (estado, mios y buscar ya los recibe listado), ya limpios
    public function filtrosDe(Request $request): array
    {
        $fecha = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';

        return [
            'fDesde'          => $fecha($request->query('validez_desde')),
            'fHasta'          => $fecha($request->query('validez_hasta')),
            'numeroTexto'     => trim((string) $request->query('numero', '')),
            'empresaNombre'   => trim((string) $request->query('empresa', '')),
            'formacionNombre' => trim((string) $request->query('formacion_nombre', '')),
            'modalidad'       => Modalidad::tryFrom((string) $request->query('modalidad', ''))?->value ?? '',
        ];
    }

    public function buscarCompleto(int|string $id): Presupuesto
    {
        return Presupuesto::with(['empresa', 'contacto', 'formacion', 'personas', 'cursos.formacion'])->findOrFail($id);
    }

    public function calcular(Presupuesto $presupuesto): mixed
    {
        return $this->comercial->calcular($presupuesto);
    }

    public function datosImpresion(Presupuesto $presupuesto): array
    {
        return [
            'presupuesto' => $presupuesto,
            'calculo'     => $this->calcular($presupuesto),
            'emisor'      => Empresa::propia(),
        ];
    }

    public function estaAsignado(Presupuesto $presupuesto, int $personaId): bool
    {
        return $presupuesto->personas()->where('persona.id', $personaId)->exists();
    }

    /* ------------------------------------------------------------------ */
    /*  Crear, actualizar y eliminar                                       */
    /* ------------------------------------------------------------------ */

    public function crear(array $datos, int $personaId): Presupuesto
    {
        $coordinador = $datos['coordinador_id'] ?? null;
        unset($datos['coordinador_id']);
        $datos['estado_presupuesto'] = EstadoPresupuesto::Pendiente;
        $datos['validez_hasta'] ??= $this->validezPorDefecto();

        return DB::transaction(function () use ($datos, $coordinador, $personaId) {
            $presupuesto = Presupuesto::create($datos);
            $this->asignar($presupuesto, $coordinador, $personaId);

            $presupuesto->registros()->create([
                'tipo_registro' => TipoRegistro::Alta,
                'fecha'         => today()->toDateString(),
                'tiempo'        => now()->format('H:i:s'),
                'persona_id'    => $personaId,
            ]);

            return $presupuesto;
        });
    }

    public function actualizar(Presupuesto $presupuesto, array $datos, int $personaId): void
    {
        $coordinador = $datos['coordinador_id'] ?? null;
        unset($datos['coordinador_id']);
        
        DB::transaction(function () use ($presupuesto, $datos, $coordinador, $personaId) {
            $presupuesto->update($datos);
            $this->asignar($presupuesto, $coordinador, $personaId);

            $presupuesto->registros()->create([
                'tipo_registro' => TipoRegistro::Modificacion,
                'fecha'         => today()->toDateString(),
                'tiempo'        => now()->format('H:i:s'),
                'persona_id'    => $personaId,
            ]);
        });
    }

    // Lanza QueryException si tiene relaciones asociadas
    public function eliminar(Presupuesto $presupuesto): void
    {
        $presupuesto->delete();
    }

    /* ------------------------------------------------------------------ */
    /*  Estados                                                            */
    /* ------------------------------------------------------------------ */

    public function enviar(Presupuesto $presupuesto): void
    {
        if (! $presupuesto->estado_presupuesto?->puedeEnviarse()) {
            throw new \DomainException('Solo se marca como enviado un presupuesto sin enviar.');
        }
        if (! $presupuesto->empresa_id) {
            throw new \DomainException('Indica antes a qué empresa va el presupuesto.');
        }

        $presupuesto->update([
            'estado_presupuesto' => EstadoPresupuesto::Enviado,
            'fecha_envio'        => today(),
            'validez_hasta'      => $presupuesto->validez_hasta ?? $this->validezPorDefecto(),
        ]);
    }

    public function enviarCliente(Presupuesto $presupuesto): Presupuesto
    {
        if (! $presupuesto->estado_presupuesto?->puedeAceptarse()) {
            throw new \DomainException('Este presupuesto no puede aceptarse en su estado actual.');
        }

        $presupuesto->estado_presupuesto = EstadoPresupuesto::Enviado;
        $presupuesto->fecha_respuesta = now();
        $presupuesto->save();

        return $presupuesto;
    }

    public function rechazar(Presupuesto $presupuesto, ?string $motivo): void
    {
        if (! $presupuesto->estado_presupuesto?->puedeRechazarse()) {
            throw new \DomainException('Solo se pueden rechazar presupuestos abiertos.');
        }

        $presupuesto->update([
            'estado_presupuesto' => EstadoPresupuesto::Rechazado,
            'fecha_respuesta'    => today(),
            'motivo_rechazo'     => $motivo,
        ]);
    }

    // Descuenta el importe del crédito de la empresa y deja el presupuesto marcado como pagado (solo una vez)
    public function pagar(Presupuesto $presupuesto): void
    {
        if (! $presupuesto->puedePagarse()) {
            throw new \DomainException($presupuesto->estaPagado()
                ? 'Este presupuesto ya está pagado.'
                : 'Solo se pueden pagar presupuestos aceptados.');
        }

        if (! $presupuesto->empresa_id) {
            throw new \DomainException('El presupuesto no tiene empresa asignada.');
        }

        DB::transaction(function () use ($presupuesto) {
            // Bloquea el presupuesto: dos clics (o dos pestañas) a la vez no pueden pagarlo dos veces.
            // Se vuelve a comprobar ya bloqueado, porque el de fuera puede estar desactualizado.
            $bloqueado = Presupuesto::lockForUpdate()->findOrFail($presupuesto->id);

            if (! $bloqueado->puedePagarse()) {
                throw new \DomainException($bloqueado->estaPagado()
                    ? 'Este presupuesto ya está pagado.'
                    : 'Este presupuesto ya no se puede pagar.');
            }

            // Año del crédito: el de la fecha de bonificación, o el actual si no tiene.
            $anio = $bloqueado->fecha_bonificado?->year ?? now()->year;
            $importe = round((float) $bloqueado->importe_bonificado, 2);

            // Crédito de la empresa para ese año, bloqueado mientras se actualiza.
            $credito = CreditoFormativo::where('empresa_id', $bloqueado->empresa_id)
                ->where('año', $anio)
                ->lockForUpdate()
                ->first();

            if (! $credito) {
                throw new \DomainException("La empresa no tiene crédito formativo registrado para {$anio}.");
            }

            $disponible = (float) $credito->importe_total - (float) $credito->importe_consumido;

            if ($importe > $disponible + 0.005) {
                throw new \DomainException('Crédito insuficiente: quedan ' . number_format($disponible, 2, ',', '.') . ' € disponibles.');
            }

            $credito->increment('importe_consumido', $importe);

            $bloqueado->update([
                'fecha_pago'           => today(),
                'importe_pagado'       => $importe,
                'credito_formativo_id' => $credito->id,
            ]);
        });

        $presupuesto->refresh();
    }

    // Cancela el presupuesto. Si ya estaba pagado, devuelve el importe al crédito del que salió.
    public function cancelar(Presupuesto $presupuesto): void
    {
        DB::transaction(function () use ($presupuesto) {
            $bloqueado = Presupuesto::lockForUpdate()->findOrFail($presupuesto->id);

            if (! $bloqueado->estado_presupuesto?->puedeCancelarse()) {
                throw new \DomainException('Este presupuesto ya no se puede cancelar.');
            }
            if ($bloqueado->cursos()->exists()) {
                throw new \DomainException('Ya hay un curso creado desde este presupuesto.');
            }

            if ($bloqueado->estaPagado()) {
                $credito = CreditoFormativo::lockForUpdate()->find($bloqueado->credito_formativo_id);
                if (! $credito) {
                    throw new \DomainException('No se encuentra el crédito del que se pagó este presupuesto; no se puede devolver el importe.');
                }

                // Nunca por debajo de 0, por si el crédito se corrigió a mano después del pago
                $devolver = min((float) $bloqueado->importe_pagado, (float) $credito->importe_consumido);
                $credito->decrement('importe_consumido', $devolver);
            }

            $bloqueado->update([
                'estado_presupuesto'   => EstadoPresupuesto::Rechazado,
                'fecha_pago'           => null,
                'importe_pagado'       => null,
                'credito_formativo_id' => null,
            ]);
        });

        $presupuesto->refresh();
    }

    /* ------------------------------------------------------------------ */
    /*  Formulario                                                         */
    /* ------------------------------------------------------------------ */

    public function datosFormulario(?string $rol, ?Presupuesto $presupuesto = null, ?int $empresaId = null, ?int $personaId = null): array
    {
        $empresas = Empresa::visiblesPara($rol)->conRol(RolEmpresa::Cliente)->where('activo', true)->orderBy('nombre')->get();
        $anio = ($presupuesto?->fecha_inicio_prevista ?? today())->year;

        // Datos de cada empresa para los cálculos en pantalla
        $infoEmpresas = $empresas->mapWithKeys(function ($e) use ($anio, $presupuesto) {
            $credito = $this->comercial->credito($e, $anio, $presupuesto?->id);
            $plantilla = $this->comercial->plantilla($e, $anio);

            return [$e->id => [
                'trabajadores'   => $plantilla,
                'cofinanciacion' => $this->comercial->cofinanciacionPct($plantilla),
                'org_max'        => $this->comercial->organizacionMaximaPct($plantilla),
                'credito'        => $credito['registrado'] ? $credito['disponible'] : null,
                'encomienda'     => $e->tieneEncomienda(),
                'telefono'       => $e->telefono,
            ]];
        });
        $contactos = EmpresaContacto::whereIn('empresa_id', $empresas->pluck('id'))->orderByDesc('principal')->orderBy('nombre')->get()
            ->groupBy('empresa_id')->map(fn($g) => $g->map(fn($c) => ['id' => $c->id, 'nombre' => $c->nombre . ($c->cargo ? ' · ' . $c->cargo : '')])->values());

        return [
            'presupuesto'      => $presupuesto,
            'empresaId'        => $presupuesto?->empresa_id ?? $empresaId,
            'empresas'         => $empresas->pluck('nombre', 'id'),
            'infoEmpresas'     => $infoEmpresas,
            'contactos'        => $contactos,
            'coordinador'      => $this->coordinadorDelPresupuesto($presupuesto, $personaId),
            'formaciones'      => Formacion::where('activo', true)->orderBy('nombre')->pluck('nombre', 'id'),
            'datosFormaciones' => Formacion::get(['id', 'modalidad', 'nivel', 'horas_totales', 'horas_teleformacion'])
            ->mapWithKeys(fn($f) => [
                $f->id => [
                    'modalidad'           => $f->modalidad?->value,
                    'nivel'               => $f->nivel?->value,
                    'horas_totales'       => (float) $f->horas_totales,
                    'horas_teleformacion' => (float) $f->horas_teleformacion,
                ],
            ]),
            'modalidades'      => collect(Modalidad::cases())->mapWithKeys(fn($m) => [$m->value => ucfirst(strtolower($m->value))])->all(),
            'niveles'          => collect(NivelFormacion::cases())->mapWithKeys(fn($n) => [$n->value => $n->texto()])->all(),
            'modulos'          => config('fundae.modulos'),
            'reparto'          => config('fundae.reparto_por_defecto'),
            'validezDias'      => (int) config('fundae.validez_dias'),
        ];
    }

    private function coordinadorDelPresupuesto(?Presupuesto $presupuesto, ?int $personaId): ?Persona
    {
        $guardado = $presupuesto?->personas()
            ->whereIn('persona.id', $this->coordinadores()->keys())
            ->first();

        if ($guardado) {
            return $guardado;
        }

        return match (Rol::principal($personaId)) {
            TipoRol::Coordinador->value => Persona::find($personaId),
            TipoRol::Comercial->value   => Persona::conRol('Coordinador')->where('persona_id', $personaId)->first(),
            default                     => null,
        };
    }
    public function coordinadores()
    {
        return Persona::conRol('Coordinador')
            ->orderBy('nombre')->orderBy('primer_apellido')
            ->get(['id', 'nombre', 'primer_apellido', 'segundo_apellido'])
            ->mapWithKeys(fn(Persona $p) => [$p->id => $p->nombre_completo]);
    }
    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    // Quien lo crea queda asignado; el coordinador elegido también (es quien creará el curso)
    private function asignar(Presupuesto $presupuesto, ?int $coordinador, int $personaId): void
    {
        PresupuestoPersona::firstOrCreate(['presupuesto_id' => $presupuesto->id, 'persona_id' => $personaId]);

        $coordinadores = $this->coordinadores()->keys();
        PresupuestoPersona::where('presupuesto_id', $presupuesto->id)->whereIn('persona_id', $coordinadores)
            ->where('persona_id', '!=', $personaId)->when($coordinador, fn($q) => $q->where('persona_id', '!=', $coordinador))->delete();
        if ($coordinador) {
            PresupuestoPersona::firstOrCreate(['presupuesto_id' => $presupuesto->id, 'persona_id' => $coordinador]);
        }
    }

    private function validezPorDefecto(): string
    {
        return today()->addDays((int) config('fundae.validez_dias'))->toDateString();
    }
    public function guardarFirmado(Presupuesto $presupuesto, UploadedFile $archivo): void
    {
        $anterior    = $presupuesto->presupuesto_firmado;
        $yaAceptado  = $presupuesto->estado_presupuesto === EstadoPresupuesto::Aceptado;

        $presupuesto->update([
            'presupuesto_firmado' => $archivo->store('presupuestos-firmados', 'local'),
            'estado_presupuesto'  => EstadoPresupuesto::Aceptado,
        ]);

        // Se borra el anterior después de guardar el nuevo
        if ($anterior) {
            Storage::disk('local')->delete($anterior);
        }

        // Recién aceptado: el coordinador tiene que crear el curso
        if (! $yaAceptado) {
            $this->avisarCursoPorCrear($presupuesto);
        }
    }

    // Avisa al coordinador asignado al presupuesto (si no tiene, a todos los coordinadores), menos a quien lo ha aceptado
    public function avisarCursoPorCrear(Presupuesto $presupuesto): void
    {
        $coordinadores = $this->coordinadores()->keys();
        $asignados     = PresupuestoPersona::where('presupuesto_id', $presupuesto->id)
            ->whereIn('persona_id', $coordinadores)->pluck('persona_id');

        $destinatarios = Usuario::whereIn('persona_id', $asignados->isNotEmpty() ? $asignados : $coordinadores)
            ->where('estado_usuario', EstadoUsuario::Alta)
            ->where('persona_id', '!=', Auth::user()?->persona_id ?? 0)
            ->get();

        Notification::send($destinatarios, new CursoPendienteDeCrear($presupuesto));
    }
}