@php
    $p = $presupuesto;
    $euros = fn($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $estado = $p->estado_presupuesto;
    $caducado = $p->estaCaducado();
    $credito = $calculo['credito'];
    $boton = 'rounded-lg px-4 py-2 text-sm font-semibold';
@endphp

<x-interfaz.layout.app :titulo="'Presupuesto ' . $p->numero" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera :titulo="'Presupuesto ' . $p->numero" :subtitulo="($p->empresa?->nombre ?? 'Sin empresa') . ' · ' . ($p->formacion?->nombre ?? 'Sin formación')">
        <x-slot:acciones>
            <a href="{{ route('presupuesto.index') }}"
                class="{{ $boton }} border border-stone-300 bg-white text-marca-950 hover:bg-stone-50">←
                Presupuestos</a>
            <a href="{{ route('presupuesto.imprimir', $p->id) }}" target="_blank"
                class="{{ $boton }} border border-stone-300 bg-white text-marca-950 hover:bg-stone-50">Imprimir</a>
            @if ($estado?->editable())
                <a href="{{ route('presupuesto.edit', $p->id) }}"
                    class="{{ $boton }} bg-marca-800 text-white hover:bg-marca-900">Editar</a>
            @endif
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    @if (session('ok'))
        <div class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('ok') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>
    @endif

    {{-- Estado y acciones --}}
    <section
        class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-stone-200 bg-white p-5">
        <div class="flex flex-wrap items-center gap-3 text-sm">
            @if ($estado)
                <span
                    class="rounded-full px-3 py-1 text-xs font-semibold {{ $estado->chip() }}">{{ $estado->texto() }}</span>
            @endif
            @if ($caducado)
                <x-interfaz.panel.etiqueta color="rojo">Caducado el
                    {{ $p->validez_hasta->format('d/m/Y') }}</x-interfaz.panel.etiqueta>
            @elseif ($p->validez_hasta && $estado?->abierto())
                <span class="text-slate-600">Válido hasta {{ $p->validez_hasta->format('d/m/Y') }}</span>
            @endif
            @if ($p->fecha_envio)
                <span class="text-slate-500">Enviado el {{ $p->fecha_envio->format('d/m/Y') }}</span>
            @endif
            @if ($p->fecha_respuesta)
                <span class="text-slate-500">Respuesta el {{ $p->fecha_respuesta->format('d/m/Y') }}</span>
            @endif
            @if ($p->motivo_rechazo)
                <span class="text-red-700">Motivo: {{ $p->motivo_rechazo }}</span>
            @endif
        </div>

        @if ($puedeGestionar)
            <div class="flex flex-wrap items-center gap-2">
                @if ($rol === 'COORDINADOR' && $estado?->puedeRevisarse())
                    <form method="POST" action="{{ route('presupuesto.enviar', $p) }}">@csrf @method('PATCH')
                        <button class="{{ $boton }} bg-amber-600 text-white hover:bg-amber-700">Marcar como
                            revisado</button>
                    </form>
                @endif
                @if ($estado?->puedeAceptarse())
                    <form method="POST" action="{{ route('presupuesto.aceptar', $p) }}"
                        onsubmit="return confirm('¿El cliente ha aceptado el presupuesto?')">@csrf @method('PATCH')
                        <button
                            class="{{ $boton }} bg-emerald-700 text-white hover:bg-emerald-800">Aceptado</button>
                    </form>
                @endif
                @if ($estado?->puedeRechazarse())
                    <form method="POST" action="{{ route('presupuesto.rechazar', $p) }}"
                        class="flex items-center gap-2">@csrf @method('PATCH')
                        <input name="motivo_rechazo" maxlength="200" placeholder="Motivo del rechazo"
                            class="w-48 rounded-lg border border-stone-300 px-3 py-2 text-sm">
                        <button
                            class="{{ $boton }} border border-red-300 bg-white text-red-700 hover:bg-red-50">Rechazado</button>
                    </form>
                @endif
                @if ($estado?->puedeCancelarse() && $p->cursos->isEmpty())
                    <form method="POST" action="{{ route('presupuesto.cancelar', $p) }}"
                        onsubmit="return confirm('¿Cancelar este presupuesto?')">@csrf @method('PATCH')
                        <button
                            class="{{ $boton }} border border-stone-300 bg-white text-slate-700 hover:bg-stone-50">Cancelar</button>
                    </form>
                @endif
            </div>
        @endif
    </section>

    @if ($calculo['avisos'])
        <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <p class="mb-1 font-semibold">Revisa antes de enviarlo</p>
            <ul class="list-disc space-y-0.5 pl-5">
                @foreach ($calculo['avisos'] as $aviso)
                    <li>{{ $aviso }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-interfaz.panel.metrica titulo="Importe total" :valor="$euros($p->importe_bonificado)" />
        <x-interfaz.panel.metrica titulo="Se bonifica" :valor="$euros($calculo['bonificable'])" tono="ok" />
        <x-interfaz.panel.metrica titulo="Paga la empresa" :valor="$euros($calculo['a_cargo_empresa'])" :tono="$calculo['a_cargo_empresa'] > 0 ? 'aviso' : 'normal'" />
        <x-interfaz.panel.metrica titulo="Máximo por módulos" :valor="$euros($calculo['maximo'])" />
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-interfaz.panel.tarjeta titulo="Formación">
            <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                <dt class="text-slate-500">Formación</dt>
                <dd>{{ $p->formacion?->nombre ?? '—' }}</dd>
                <dt class="text-slate-500">Modalidad</dt>
                <dd>{{ $p->modalidad ? ucfirst(strtolower($p->modalidad->value)) : '—' }}{{ $p->horas_teleformacion ? ' (' . (float) $p->horas_teleformacion . ' h en línea)' : '' }}
                </dd>
                <dt class="text-slate-500">Nivel</dt>
                <dd>{{ $p->nivel?->texto() ?? '—' }}</dd>
                <dt class="text-slate-500">Alumnos · horas</dt>
                <dd>{{ $p->numero_alumnos }} alumnos · {{ (float) $p->horas_totales }} h</dd>
                <dt class="text-slate-500">Módulo</dt>
                <dd>{{ $calculo['modulo'] !== null ? $euros($calculo['modulo']) . ' por alumno y hora' : 'Mixto' }}
                </dd>
                <dt class="text-slate-500">Fechas previstas</dt>
                <dd>{{ $p->fecha_inicio_prevista?->format('d/m/Y') ?? '—' }} –
                    {{ $p->fecha_fin_prevista?->format('d/m/Y') ?? '—' }}</dd>
                <dt class="text-slate-500">Bonificación</dt>
                <dd>{{ $p->fecha_bonificado?->format('d/m/Y') ?? '—' }}</dd>
            </dl>
        </x-interfaz.panel.tarjeta>

        <x-interfaz.panel.tarjeta titulo="Cliente" :enlace="$p->empresa ? route('empresa.visualizar', $p->empresa_id) : null" textoEnlace="Ver ficha">
            <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                <dt class="text-slate-500">Empresa</dt>
                <dd>{{ $p->empresa?->nombre ?? '—' }} {{ $p->empresa?->cif ? '· ' . $p->empresa->cif : '' }}</dd>
                <dt class="text-slate-500">Plantilla</dt>
                <dd>{{ $p->empresa?->total_trabajadores ? $p->empresa->total_trabajadores . ' trabajadores' : 'Sin indicar' }}
                </dd>
                <dt class="text-slate-500">Contacto</dt>
                <dd>{{ $p->contacto ? $p->contacto->nombre . ($p->contacto->email ? ' · ' . $p->contacto->email : '') : '—' }}
                </dd>
                <dt class="text-slate-500">Crédito {{ $calculo['anio'] }}</dt>
                <dd>
                    @if ($credito && $credito['registrado'])
                        {{ $euros(max(0, $credito['disponible'])) }} disponibles de {{ $euros($credito['total']) }}
                    @else
                        Sin registrar
                    @endif
                </dd>
                <dt class="text-slate-500">Cofinanciación</dt>
                <dd>{{ $calculo['cofinanciacion'] !== null ? $calculo['cofinanciacion'] . ' % (' . $euros($calculo['cofinanciacion_importe']) . ')' : '—' }}
                </dd>
                <dt class="text-slate-500">Encomienda</dt>
                <dd>
                    @if ($p->empresa?->tieneEncomienda())
                        <x-interfaz.panel.etiqueta color="verde">Firmada
                            {{ $p->empresa->encomienda_fecha?->format('d/m/Y') }}</x-interfaz.panel.etiqueta>
                    @else
                        <x-interfaz.panel.etiqueta color="rojo">Falta</x-interfaz.panel.etiqueta>
                    @endif
                </dd>
            </dl>
        </x-interfaz.panel.tarjeta>

        <x-interfaz.panel.tarjeta titulo="Desglose del coste">
            <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                <dt class="text-slate-500">Costes directos</dt>
                <dd class="text-right">{{ $euros($p->coste_directos) }}</dd>
                <dt class="text-slate-500">Costes indirectos</dt>
                <dd class="text-right">{{ $euros($p->coste_indirectos) }}</dd>
                <dt class="text-slate-500">Organización (máx. {{ $calculo['organizacion_max'] }} %)</dt>
                <dd class="text-right">{{ $euros($p->coste_organizacion) }}</dd>
                <dt class="border-t border-stone-200 pt-2 font-semibold">Total (exento de IVA)</dt>
                <dd class="border-t border-stone-200 pt-2 text-right font-semibold">
                    {{ $euros($p->importe_bonificado) }}</dd>
            </dl>
            @if ($p->observaciones)
                <p class="mt-4 text-sm text-slate-600">{{ $p->observaciones }}</p>
            @endif
        </x-interfaz.panel.tarjeta>

        <x-interfaz.panel.tarjeta titulo="Personas y curso">
            <p class="mb-2 text-sm text-slate-500">Asignados</p>
            <ul class="mb-4 text-sm">
                @forelse ($p->personas as $persona)
                    <li>{{ trim($persona->nombre . ' ' . $persona->primer_apellido) }}</li>
                @empty
                    <li class="text-slate-400">Nadie</li>
                @endforelse
            </ul>
            @forelse ($p->cursos as $curso)
                <a href="{{ route('curso.visualizar', $curso->id) }}"
                    class="block text-sm font-semibold text-marca-800 hover:underline">
                    Curso {{ $curso->codigo_accion }}/{{ $curso->codigo_grupo }} · {{ $curso->formacion?->nombre }}
                </a>
            @empty
                <p class="text-sm text-slate-500">
                    {{ $estado === \App\Models\Enums\EstadoPresupuesto::Aceptado ? 'Pendiente de que el coordinador cree el curso.' : 'Todavía sin curso.' }}
                </p>
            @endforelse
        </x-interfaz.panel.tarjeta>
    </div>

</x-interfaz.layout.app>
