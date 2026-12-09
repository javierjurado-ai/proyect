<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3/dist/cdn.min.js"></script>
@php
    $fecha = fn ($f) => $f ? \Illuminate\Support\Carbon::parse($f)->format('d/m/Y') : '—';
    $horas = fn ($h) => rtrim(rtrim(number_format((float) $h, 2, ',', '.'), '0'), ',');
    $nombreCompleto = trim($persona->nombre . ' ' . $persona->primer_apellido . ' ' . $persona->segundo_apellido);
    $nombreCurso = $curso->formacion?->nombre ?? 'Curso';
    $codigoCurso = $curso->codigo_accion . '/' . $curso->codigo_grupo;

    // Si vuelve con errores de validación, se recupera lo que había escrito
    $diasOld = old('horario_dias')
        ? app(\App\Services\DisponibilidadDocenteService::class)->diasDesdeTexto(old('horario_dias'))
        : $horarioActual['dias'];

    $cfg = [
        'persona'          => ['id' => $persona->id, 'nombre' => $nombreCompleto],
        'sesionesCurso'    => $sesionesCurso,
        'ocupadas'         => $ocupadas,
        'sesionesActuales' => $sesionesActuales,
        'horarioActual'    => $horarioActual,
        'horario'          => ['dias' => $diasOld, 'ini' => old('horario_inicio', $horarioActual['ini']), 'fin' => old('horario_fin', $horarioActual['fin'])],
        'actuales'         => (float) $asignacion->numero_horas,
        'finActual'        => $asignacion->fecha_fin->toDateString(),
        'maximo'           => $maximo,
        'desde'            => old('fecha_efecto', $fechaEfecto),
        'hasta'            => old('fecha_fin', $asignacion->fecha_fin->toDateString()),
        'presenciales'     => old('horas_presenciales', (float) ($asignacion->horas_presenciales ?? $asignacion->numero_horas)),
        'virtuales'        => old('horas_virtuales', (float) ($asignacion->horas_virtuales ?? 0)),
    ];
@endphp

<x-interfaz.layout.app titulo="Modificar contrato · {{ $nombreCompleto }}" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="Modificar horas del contrato" subtitulo="{{ $nombreCompleto }} · {{ $nombreCurso }} {{ $codigoCurso }}">
        <x-slot:acciones>
            <a href="{{ route('docente.visualizar', $persona) }}"
               class="inline-flex items-center gap-1 rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-marca-950 hover:bg-stone-50">
                ← Volver a la ficha
            </a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    <x-interfaz.panel.avisos />
    @if (session('error'))
        <div role="alert" class="mb-6 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif
    @unless ($hayTabla)
        <div role="alert" class="mb-6 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Falta la tabla del historial: ejecuta <span class="font-mono">database/sql/2026_12_04_contratos_docentes.sql</span> antes de guardar cambios.
        </div>
    @endunless

    <div x-data="contratoDocente(@js($cfg))">
        <div class="mb-6 grid gap-4 sm:grid-cols-4">
            <x-interfaz.panel.metrica titulo="Horas vigentes" :valor="$horas($asignacion->numero_horas) . ' h'" :detalle="$asignacion->contrato?->codigo ?? 'Sin contrato'" />
            <div class="rounded-xl border border-stone-200 bg-white p-5">
                <p class="text-sm text-slate-500">Ya impartidas</p>
                <p class="mt-1 text-2xl font-bold text-marca-950"><span x-text="numero(impartidas)"></span> h</p>
                <p class="mt-1 text-xs text-slate-500">antes del <span x-text="fechaLarga(desde)"></span></p>
            </div>
            <x-interfaz.panel.metrica titulo="Horas del curso" :valor="$horas($horasCurso) . ' h'" :detalle="'otros docentes: ' . $horas($horasOtros) . ' h'" />
            <x-interfaz.panel.metrica titulo="Periodo" :valor="$asignacion->fecha_inicio->format('d/m') . ' – ' . $asignacion->fecha_fin->format('d/m')" :detalle="$asignacion->empresa?->nombre ?? ''" />
        </div>

        <form method="POST" action="{{ route('docente.contrato.guardar', [$persona, $asignacion]) }}" enctype="multipart/form-data"
              x-ref="mform" @submit="if (!puedeGuardar) $event.preventDefault()">
            @csrf

            <section class="mb-5 rounded-xl border border-stone-200 bg-white p-6 lg:p-8">
                <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-marca-800">El cambio</h3>
                <div class="grid gap-5 md:grid-cols-3">
                    <div>
                        <label for="horas_presenciales" class="mb-1 block text-sm font-medium text-slate-700">Horas presenciales *</label>
                        <input type="number" step="0.5" min="0" id="horas_presenciales" name="horas_presenciales" x-model="presenciales" required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label for="horas_virtuales" class="mb-1 block text-sm font-medium text-slate-700">Horas virtuales</label>
                        <input type="number" step="0.5" min="0" id="horas_virtuales" name="horas_virtuales" x-model="virtuales"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label for="fecha_efecto" class="mb-1 block text-sm font-medium text-slate-700">Se aplica desde *</label>
                        <input type="date" id="fecha_efecto" name="fecha_efecto" x-model="desde" required
                            min="{{ $asignacion->fecha_inicio->toDateString() }}"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label for="fecha_fin" class="mb-1 block text-sm font-medium text-slate-700">Fecha fin del curso en el contrato *</label>
                        <input type="date" id="fecha_fin" name="fecha_fin" x-model="hasta" required
                            min="{{ $asignacion->fecha_inicio->toDateString() }}" @if ($curso->fecha_fin) max="{{ \Illuminate\Support\Carbon::parse($curso->fecha_fin)->toDateString() }}" @endif
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div class="md:col-span-2">
                        <label for="anexo" class="mb-1 block text-sm font-medium text-slate-700">Anexo firmado (PDF o imagen)</label>
                        <input type="file" id="anexo" name="anexo" accept=".pdf,.jpg,.jpeg,.png"
                            class="w-full rounded-lg border border-dashed border-slate-300 px-3 py-2 text-sm">
                        <p class="mt-1 text-xs text-slate-500">Si todavía no está firmado, guarda el cambio y genera el anexo desde el historial.</p>
                    </div>
                    <div class="md:col-span-3">
                        <label for="motivo" class="mb-1 block text-sm font-medium text-slate-700">Motivo *</label>
                        <textarea id="motivo" name="motivo" rows="2" required maxlength="500"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
                            placeholder="Por ejemplo: se reparten las horas del módulo 5 con otro docente.">{{ old('motivo') }}</textarea>
                    </div>
                </div>
            </section>

            @include('curso.partials.horarioDocente', [
                'ayuda'     => 'Horario que tendrá desde la fecha del cambio. Al guardar se sustituye su horario en este curso y se comprueba que no choque con sus otros cursos.',
                'textoUsar' => 'Usar como horas presenciales',
            ])

            {{-- Resumen y comprobaciones (el servidor vuelve a comprobarlo todo al guardar) --}}
            <div class="mb-4 flex flex-wrap items-center gap-4 rounded-xl border border-stone-200 bg-white px-5 py-4">
                <span class="text-sm text-slate-500">Resumen</span>
                <span class="text-lg font-bold text-slate-500" x-text="numero(actuales) + ' h'"></span>
                <span aria-hidden="true" class="text-slate-400">→</span>
                <span class="text-lg font-bold text-marca-950" x-text="numero(nuevas) + ' h'"></span>
                <span class="rounded-full bg-stone-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700" x-text="textoDiferencia"></span>
                <span class="ml-auto text-sm text-slate-600">Fin: <span x-text="fechaLarga(finActual)"></span> → <span x-text="fechaLarga(hasta)"></span></span>
            </div>

            <template x-if="bajoMinimo">
                <div role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    <span class="font-semibold">No puede bajar de <span x-text="numero(impartidas)"></span> h:</span>
                    son las horas que ya habrá impartido antes del <span x-text="fechaLarga(desde)"></span>.
                </div>
            </template>
            <template x-if="sobreMaximo">
                <div role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    <span class="font-semibold">Se pasa del curso:</span> como mucho puede tener <span x-text="numero(maximo)"></span> h
                    (las del curso menos las de los otros docentes).
                </div>
            </template>
            <template x-if="sinCambio">
                <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    No has cambiado nada todavía: las horas, la fecha de fin y el horario son los mismos.
                </div>
            </template>

            <div class="mb-8 flex justify-end gap-3">
                <a href="{{ route('docente.visualizar', $persona) }}"
                   class="inline-flex items-center rounded-lg border border-stone-300 bg-white px-5 py-2 text-sm font-semibold text-marca-950 hover:bg-stone-50">Cancelar</a>
                <button type="submit" :disabled="!puedeGuardar"
                    class="rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900 disabled:cursor-not-allowed disabled:opacity-50">
                    Guardar modificación
                </button>
            </div>
        </form>

        {{-- Historial de cambios de este curso --}}
        <x-interfaz.panel.tarjeta titulo="Historial de cambios">
            @if ($historial->isEmpty())
                <p class="text-sm text-slate-500">Todavía no se han cambiado las horas de este curso.</p>
            @else
                <ul class="divide-y divide-stone-200">
                    @foreach ($historial as $m)
                        <li class="flex flex-wrap items-start gap-4 py-3 text-sm">
                            <span class="w-24 shrink-0 text-slate-600">{{ $m->registrado_en?->format('d/m/Y') }}</span>
                            <div class="min-w-0 flex-1">
                                <p>
                                    <span class="font-semibold">{{ $horas($m->numero_horas_antes) }} h → {{ $horas($m->numero_horas_despues) }} h</span>
                                    desde el {{ $m->fecha_efecto->format('d/m/Y') }}
                                    @if (! $m->fecha_fin_antes->equalTo($m->fecha_fin_despues))
                                        · fin {{ $m->fecha_fin_antes->format('d/m') }} → {{ $m->fecha_fin_despues->format('d/m') }}
                                    @endif
                                </p>
                                @if ($m->horario_antes !== $m->horario_despues)
                                    <p class="text-xs text-slate-500">Horario: {{ $m->horario_antes }} → {{ $m->horario_despues }}</p>
                                @endif
                                <p class="text-slate-600">{{ $m->motivo }}</p>
                                <p class="text-xs text-slate-500">Registrado por {{ trim(($m->registradoPor?->nombre ?? '') . ' ' . ($m->registradoPor?->primer_apellido ?? '')) ?: '—' }}</p>
                            </div>
                            <div class="flex shrink-0 gap-2">
                                <a href="{{ route('docente.contrato.anexo.imprimir', $m) }}" target="_blank"
                                   class="rounded-lg border border-marca-800 px-3 py-1 text-xs font-semibold text-marca-800 hover:bg-marca-50">Generar anexo</a>
                                @if ($m->documento)
                                    <a href="{{ route('docente.contrato.anexo', $m) }}"
                                       class="rounded-lg border border-stone-300 px-3 py-1 text-xs font-semibold text-slate-700 hover:bg-stone-50">Anexo firmado</a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-interfaz.panel.tarjeta>
    </div>

    @push('scripts')
        @include('curso.partials.horarioDocenteScript')
        <script>
            // Pantalla "Modificar horas del contrato": horario y disponibilidad (horarioDocente) + las comprobaciones del cambio
            function contratoDocente(cfg) {
                const minutos = (h) => { const [a, b] = h.split(':').map(Number); return a * 60 + b; };
                const redondear = (n) => Math.round(n * 100) / 100;

                return mezclarAlpine(horarioDocente(), {
                    pendiente: cfg.persona,
                    sesionesCurso: cfg.sesionesCurso,
                    ocupadas: { [cfg.persona.id]: cfg.ocupadas },
                    sesionesActuales: cfg.sesionesActuales,
                    horarioActual: cfg.horarioActual,
                    horario: { dias: [...cfg.horario.dias], ini: cfg.horario.ini, fin: cfg.horario.fin },
                    actuales: cfg.actuales,
                    finActual: cfg.finActual,
                    maximo: cfg.maximo,
                    desde: cfg.desde,
                    hasta: cfg.hasta,
                    presenciales: cfg.presenciales,
                    virtuales: cfg.virtuales,
                    campoHoras: 'horas_presenciales',

                    numero: (n) => String(redondear(Number(n) || 0)).replace('.', ','),
                    fechaLarga: (f) => f ? f.slice(8, 10) + '/' + f.slice(5, 7) + '/' + f.slice(0, 4) : '—',

                    // Horas ya dadas con el horario vigente antes de la fecha del cambio
                    get horasPrevias() {
                        const min = this.sesionesActuales
                            .filter(s => s.fecha < this.desde)
                            .reduce((t, s) => t + minutos(s.fin) - minutos(s.ini), 0);
                        return redondear(min / 60);
                    },
                    get impartidas() { return this.horasPrevias; },
                    get nuevas() { return redondear((Number(this.presenciales) || 0) + (Number(this.virtuales) || 0)); },
                    get textoDiferencia() {
                        const d = redondear(this.nuevas - this.actuales);
                        return (d > 0 ? '+' : '') + this.numero(d) + ' h';
                    },
                    get mismoHorario() {
                        const a = this.horario, b = this.horarioActual;
                        return a.ini === b.ini && a.fin === b.fin && a.dias.join() === b.dias.join();
                    },
                    get bajoMinimo() { return this.nuevas < this.impartidas; },
                    get sobreMaximo() { return this.maximo !== null && this.nuevas > this.maximo; },
                    get sinCambio() { return this.nuevas === redondear(this.actuales) && this.hasta === this.finActual && this.mismoHorario; },
                    get puedeGuardar() {
                        return this.nuevas > 0 && !this.bajoMinimo && !this.sobreMaximo && !this.sinCambio
                            && this.choques.length === 0 && this.horario.dias.length > 0 && this.horario.ini < this.horario.fin;
                    },
                    get resumenHoras() {
                        return 'Desde el ' + this.fechaCorta(this.desde) + ' con este horario: ' + this.sesionesCount + ' sesiones, '
                            + this.numero(this.horasCalculadas) + ' h. Con las ya impartidas: ' + this.numero(this.horasPrevias + this.horasCalculadas) + ' h.';
                    },
                });
            }
        </script>
    @endpush
</x-interfaz.layout.app>
