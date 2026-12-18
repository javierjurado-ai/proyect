@php
    $euros = fn($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $fecha = fn($d) => $d?->format('d/m/Y') ?? '—';
    $estado = $presupuesto->estado_presupuesto;
    $caducado = $presupuesto->estaCaducado();
    $curso = $presupuesto->cursos->first();
    $estadoCurso = $curso?->estado_curso;

    $colorCurso = match ($estadoCurso) {
        \App\Models\Enums\EstadoCurso::EnProceso => 'bg-blue-100 text-blue-800',
        \App\Models\Enums\EstadoCurso::Finalizado => 'bg-emerald-100 text-emerald-800',
        \App\Models\Enums\EstadoCurso::Cancelado => 'bg-red-100 text-red-800',
        default => 'bg-stone-100 text-slate-700',
    };

    $costes = [
        ['Costes directos', (float) $presupuesto->coste_directos, 'bg-marca-800'],
        ['Costes indirectos', (float) $presupuesto->coste_indirectos, 'bg-marca-700'],
        ['Organización', (float) $presupuesto->coste_organizacion, 'bg-slate-400'],
    ];
    $totalCostes = array_sum(array_column($costes, 1));
    $pct = fn($v) => $totalCostes > 0 ? round(($v / $totalCostes) * 100) : 0;
@endphp

<x-interfaz.layout.app :titulo="'Presupuesto ' . $presupuesto->numero" :rol="$rol" :usuario="$nombre">

    <a href="{{ route('presupuesto.indice') }}"
        class="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-marca-900 hover:underline">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
        </svg>
        Presupuestos
    </a>

    <x-interfaz.panel.cabecera :titulo="'Presupuesto ' . $presupuesto->numero" :subtitulo="($presupuesto->empresa?->nombre ?? 'Sin empresa') .
        ($presupuesto->formacion ? ' · ' . $presupuesto->formacion->nombre : '')">
        <x-slot:acciones>
            @if ($caducado)
                <x-interfaz.panel.etiqueta color="rojo" class="px-3 py-1 text-sm">Caducado</x-interfaz.panel.etiqueta>
            @elseif ($estado)
                <span
                    class="whitespace-nowrap rounded-full px-3 py-1 text-sm font-semibold {{ $estado->chip() }}">{{ $estado->texto() }}</span>
            @endif
                @if ($presupuesto->estaPagado())
                    <span class="whitespace-nowrap rounded-full bg-emerald-100 px-3 py-1 text-sm font-semibold text-emerald-800" title="Pagado el {{ $presupuesto->fecha_pago->format('d/m/Y') }}">Pagado</span>
                @endif

            @if ($presupuesto->documento_firmado)
                <span
                    class="inline-flex items-center gap-1 whitespace-nowrap rounded-full bg-emerald-100 px-3 py-1 text-sm font-semibold text-emerald-800">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                    Firmado
                </span>
            @endif

            @if ($puedeFirmar)
                <a href="{{ route('presupuesto.imprimir', $presupuesto->id) }}" target="_blank" rel="noopener"
                    class="inline-flex items-center gap-2 rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-marca-900">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M6 9V3h12v6M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v7H6z" />
                    </svg>
                    Imprimir / Descargar
                </a>
            @endif
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    <x-interfaz.panel.avisos />

    @if ($presupuesto->motivo_rechazo)
        <div class="mb-5 flex gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z" />
            </svg>
            <p><span class="font-semibold">Motivo de rechazo:</span> {{ $presupuesto->motivo_rechazo }}</p>
        </div>
    @endif

    @if ($caducado)
        <div class="mb-5 flex gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <p>Este presupuesto caducó el <span class="font-semibold">{{ $fecha($presupuesto->validez_hasta) }}</span>.
            </p>
        </div>
    @endif

    {{-- Resumen --}}
    <dl class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <div class="rounded-xl border border-stone-200 bg-white px-4 py-4 shadow-sm">
            <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Enviado</dt>
            <dd class="mt-1.5 text-lg font-semibold text-slate-900">{{ $fecha($presupuesto->fecha_envio) }}</dd>
        </div>
        <div
            class="rounded-xl border bg-white px-4 py-4 shadow-sm {{ $caducado ? 'border-red-200' : 'border-stone-200' }}">
            <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Válido hasta</dt>
            <dd class="mt-1.5 text-lg font-semibold {{ $caducado ? 'text-red-700' : 'text-slate-900' }}">
                {{ $fecha($presupuesto->validez_hasta) }}</dd>
        </div>
        <div class="rounded-xl border border-stone-200 bg-white px-4 py-4 shadow-sm">
            <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Alumnos</dt>
            <dd class="mt-1.5 text-lg font-semibold text-slate-900">{{ $presupuesto->numero_alumnos ?? '—' }}</dd>
        </div>
        <div class="rounded-xl border border-stone-200 bg-white px-4 py-4 shadow-sm">
            <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Horas</dt>
            <dd class="mt-1.5 text-lg font-semibold text-slate-900">
                {{ $presupuesto->horas_totales ? (float) $presupuesto->horas_totales . ' h' : '—' }}</dd>
        </div>
        <div class="rounded-xl bg-marca-800 px-4 py-4 text-white shadow-sm">
            <dt class="text-xs font-medium uppercase tracking-wide text-white/70">Importe bonificado</dt>
            <dd class="mt-1.5 text-lg font-bold">{{ $euros($presupuesto->importe_bonificado) }}</dd>
        </div>
    </dl>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Columna principal --}}
        <div class="flex flex-col gap-6 lg:col-span-2">
            <x-interfaz.panel.tarjeta titulo="Datos del presupuesto">
                <dl class="grid gap-x-8 gap-y-5 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Empresa</dt>
                        <dd class="mt-1 font-medium text-slate-900">
                            @if ($presupuesto->empresa)
                                <a href="{{ route('empresa.visualizar', $presupuesto->empresa_id) }}"
                                    class="text-marca-800 hover:underline">{{ $presupuesto->empresa->nombre }}</a>
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Formación</dt>
                        <dd class="mt-1 font-medium text-slate-900">{{ $presupuesto->formacion?->nombre ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Modalidad</dt>
                        <dd class="mt-1 font-medium text-slate-900">
                            {{ $presupuesto->modalidad ? ucfirst(strtolower($presupuesto->modalidad->value)) : '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Horas teleformación</dt>
                        <dd class="mt-1 font-medium text-slate-900">
                            {{ $presupuesto->horas_teleformacion !== null ? (float) $presupuesto->horas_teleformacion . ' h' : '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Inicio previsto</dt>
                        <dd class="mt-1 font-medium text-slate-900">{{ $fecha($presupuesto->fecha_inicio_prevista) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Fin previsto</dt>
                        <dd class="mt-1 font-medium text-slate-900">{{ $fecha($presupuesto->fecha_fin_prevista) }}</dd>
                    </div>
                </dl>

                @if ($presupuesto->observaciones)
                    <div
                        class="mt-6 rounded-lg border-l-4 border-stone-300 bg-stone-50 px-4 py-3 text-sm text-slate-700">
                        <p class="mb-1 text-xs font-medium uppercase tracking-wide text-slate-500">Observaciones</p>
                        {{ $presupuesto->observaciones }}
                    </div>
                @endif
            </x-interfaz.panel.tarjeta>

            <x-interfaz.panel.tarjeta titulo="Desglose de costes">
                <ul class="flex flex-col gap-4 text-sm">
                    @foreach ($costes as [$etiqueta, $valor, $color])
                        <li>
                            <div class="mb-1.5 flex items-baseline justify-between">
                                <span class="text-slate-600">{{ $etiqueta }}</span>
                                <span class="font-semibold text-slate-900">{{ $euros($valor) }}
                                    <span class="ml-1 text-xs font-normal text-slate-400">{{ $pct($valor) }}%</span>
                                </span>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-stone-100">
                                <div class="h-full rounded-full {{ $color }}"
                                    style="width: {{ $pct($valor) }}%">
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>

                <div class="mt-6 flex items-center justify-between border-t border-stone-200 pt-4">
                    <span class="text-sm font-semibold text-slate-700">Importe bonificado</span>
                    <span
                        class="text-xl font-bold text-marca-900">{{ $euros($presupuesto->importe_bonificado) }}</span>
                </div>
            </x-interfaz.panel.tarjeta>
        </div>

        {{-- Columna lateral --}}
        <div class="flex flex-col gap-6">
            <x-interfaz.panel.tarjeta titulo="Curso asociado">
                @if ($curso)
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-lg font-semibold text-slate-900">
                                {{ $curso->codigo_accion }}/{{ $curso->codigo_grupo }}</p>
                            <p class="mt-0.5 text-sm text-slate-500">{{ $curso->formacion?->nombre }}</p>
                        </div>
                        @if ($estadoCurso)
                            <span
                                class="whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $colorCurso }}">
                                {{ \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::lower(str_replace('_', ' ', $estadoCurso->value))) }}
                            </span>
                        @endif
                    </div>
                    @if ($presupuesto->cursos->count() > 1)
                        <p class="mt-3 text-xs text-slate-500">y {{ $presupuesto->cursos->count() - 1 }} curso(s) más
                        </p>
                    @endif
                @else
                    <p class="text-sm text-slate-500">Todavía no tiene un curso asignado.</p>
                @endif
            </x-interfaz.panel.tarjeta>

            @if ($puedeFirmar || $presupuesto->documento_firmado)
                <x-interfaz.panel.tarjeta titulo="Presupuesto firmado">
                    @if ($presupuesto->documento_firmado)
                        <a href="{{ route('presupuesto.firmado.descargar', $presupuesto->id) }}"
                            class="flex items-center gap-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-3 hover:bg-emerald-100">
                            <svg class="h-8 w-8 shrink-0 text-emerald-700" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M9 12h6m-6 4h6M7 3h7l5 5v13a1 1 0 01-1 1H7a1 1 0 01-1-1V4a1 1 0 011-1z" />
                            </svg>
                            <span class="min-w-0">
                                <span class="block text-xs font-medium text-emerald-800">Documento entregado</span>
                                <span
                                    class="block truncate text-sm font-semibold text-emerald-900">{{ $presupuesto->documento_firmado_nombre }}</span>
                            </span>
                        </a>
                    @endif

                    @if ($puedeFirmar)
                        <form method="POST" action="{{ route('presupuesto.firmado.subir', $presupuesto->id) }}"
                            enctype="multipart/form-data"
                            class="{{ $presupuesto->documento_firmado ? 'mt-4 border-t border-stone-200 pt-4' : '' }} flex flex-col gap-3">
                            @csrf

                            <input id="documento" name="documento" type="file" required
                                accept=".pdf,.jpg,.jpeg,.png" class="sr-only">

                            <button id="elegir-documento" type="button"
                                class="inline-flex items-center justify-center gap-2 rounded-lg border border-marca-800 bg-white px-4 py-2.5 text-sm font-semibold text-marca-800 hover:bg-stone-50">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                    stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v12m0-12l-4 4m4-4l4 4" />
                                </svg>
                                {{ $presupuesto->documento_firmado ? 'Sustituir documento' : 'Subir documento firmado' }}
                            </button>

                            <p id="nombre-archivo" class="break-all text-center text-xs text-slate-500">
                                Ningún archivo seleccionado · PDF, JPG o PNG · máx. 10 MB
                            </p>

                            @error('documento')
                                <p role="alert" class="text-sm text-red-700">{{ $message }}</p>
                            @enderror

                            <button id="guardar-documento" type="submit" disabled
                                class="rounded-lg bg-marca-800 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-marca-900 disabled:cursor-not-allowed disabled:opacity-50">
                                Guardar presupuesto firmado
                            </button>
                        </form>

                        <script>
                            (() => {
                                const campo = document.getElementById('documento');
                                const elegir = document.getElementById('elegir-documento');
                                const guardar = document.getElementById('guardar-documento');
                                const nombre = document.getElementById('nombre-archivo');
                                const vacio = nombre.textContent.trim();

                                elegir.addEventListener('click', () => campo.click());

                                campo.addEventListener('change', () => {
                                    const f = campo.files[0];
                                    guardar.disabled = !f;
                                    nombre.textContent = f ? f.name : vacio;
                                    nombre.classList.toggle('font-semibold', !!f);
                                    nombre.classList.toggle('text-slate-800', !!f);
                                });
                            })();
                        </script>
                    @endif
                </x-interfaz.panel.tarjeta>
            @endif
        </div>
    </div>
</x-interfaz.layout.app>
