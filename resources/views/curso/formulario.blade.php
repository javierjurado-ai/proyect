@php
    $editando = isset($curso);

    // Turnos para el desplegable: "MAÑANA" → "Mañana" (respetando la ñ)
    $opcionesTurno = collect($turnos)->mapWithKeys(
        fn($texto, $valor) => [$valor => mb_convert_case($valor, MB_CASE_TITLE, 'UTF-8')],
    );

    // Modalidades: "TELEFORMACION" → "Teleformación"
    $opcionesModalidad = collect($modalidades ?? [])->mapWithKeys(
        fn($texto, $valor) => [
            $valor => $valor === 'TELEFORMACION' ? 'Teleformación' : mb_convert_case($valor, MB_CASE_TITLE, 'UTF-8'),
        ],
    );

    $fecha = fn($f) => $f ? \Illuminate\Support\Carbon::parse($f)->format('Y-m-d') : '';
    $hora = fn($h) => $h ? substr($h, 0, 5) : '';

    $opcionesNivel = [
        0 => 'Básico',
        1 => 'Superior',
    ];
    // Apartado "Calendario": no se guarda en la tabla curso, solo sirve para crear los días del calendario
    $nombresDias = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
        7 => 'Domingo',
    ];
    $diasMarcados = array_map('intval', (array) old('dias_semana', [1, 2, 3, 4, 5]));
    $diasCalendario = $diasCalendario ?? 0;
    // Al editar, se ofrece desplegado si el curso aún no tiene días o si se envió marcado
    $generar = !$editando || old('generar_calendario', $diasCalendario === 0 ? '1' : null);
@endphp

<x-interfaz.layout.app :titulo="$editando ? 'Editar curso' : 'Nuevo curso'" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera :titulo="$editando ? 'Editar curso' : 'Nuevo curso'" subtitulo="Los campos marcados con * son obligatorios">
        <x-slot:acciones>
            @if (\Illuminate\Support\Facades\Route::has('curso.crearTablaCurso'))
                <a href="{{ route('curso.crearTablaCurso') }}"
                    class="inline-flex items-center gap-1 rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-marca-950 hover:bg-stone-50">
                    ← Volver a cursos
                </a>
            @endif
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    {{-- Reglas de negocio que impiden guardar (p. ej. límites de FUNDAE) --}}
    @if (session('error'))
        <div role="alert" class="mb-6 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif


    {{-- Resumen de errores --}}
    @if ($errors->any())
        <div role="alert" class="mb-6 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            Revisa los campos marcados en rojo ({{ $errors->count() }}
            {{ $errors->count() === 1 ? 'error' : 'errores' }}).
            <ul class="mt-2 list-disc pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="rounded-xl border border-stone-200 bg-white p-6 lg:p-8">
        <form id="curso-form" method="POST"
            action="{{ $editando ? route('curso.actualizarCurso', $curso->id) : route('curso.agregarCurso') }}">
            @csrf
            @if ($editando)
                @method('PUT')
            @endif

            <fieldset class="mb-8">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Datos del curso
                </legend>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                     <x-formulario.selector name="formacion_id" label="Formación *" placeholder="Busca una formación..."
                        :options="$formaciones" :value="$curso->formacion_id ?? ($presupuestoInicial['formacion_id'] ?? '')" />

                    <x-formulario.seleccion name="presupuesto_id" id="presupuesto_id" label="Presupuesto *"
                        placeholder="-- Primero selecciona una formación --" :options="[]" :value="$curso->presupuesto_id ?? ''" required/>       

                    <x-formulario.selector name="empresa_id" label="Empresa Formadora *"
                        placeholder="Busca una empresa..." :options="$empresas" :value="$curso->empresa_id ?? ''" />

                    <x-formulario.seleccion name="centro_id" id="centro_id" label="Centro *"
                        placeholder="-- Primero selecciona una empresa --" :options="[]" :value="$curso->centro_id ?? ''" />

                    <x-formulario.seleccion name="aula" id="aula-select" label="Aula *"
                        placeholder="-- Elige un aula --" :options="[]" :value="$curso->aula ?? ''" />

                     <x-formulario.entrada name="codigo_accion" label="Código de acción *" maxlength="45"
                        :value="$curso->codigo_accion ?? ''" />

                    <x-formulario.entrada name="codigo_grupo" label="Código de grupo *" maxlength="45"
                        :value="$curso->codigo_grupo ?? ''" />
                   
                </div>
            </fieldset>

            <fieldset class="mb-8">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Modalidad y horas
                </legend>
                {{-- Lo rellena el script al elegir la acción formativa --}}
                <p id="aviso-accion" class="mb-3 hidden rounded-lg bg-marca-50 px-3 py-2 text-xs text-marca-900"></p>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                    <x-formulario.seleccion name="modalidad" label="Modalidad *" placeholder="-- Elige una modalidad --"
                        :options="$opcionesModalidad" :value="$curso->modalidad->value ?? ''" />

                    <x-formulario.entrada name="horas_presenciales" label="Horas presenciales" type="number"
                        min="0" step="0.01" :value="$curso->horas_presenciales ?? ''" />

                    <x-formulario.entrada name="horas_teleformacion" label="Horas teleformación" type="number"
                        min="0" step="0.01" :value="$curso->horas_teleformacion ?? ''" />
                </div>
            </fieldset>

            <fieldset class="mb-8">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Fechas y horario
                </legend>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                    <x-formulario.entrada name="fecha_inicio" label="Fecha inicio *" type="date"
                        :value="$fecha($curso->fecha_inicio ?? null)" />

                    <x-formulario.entrada name="fecha_fin" label="Fecha fin *" type="date" :value="$fecha($curso->fecha_fin ?? null)" />

                    <x-formulario.seleccion name="turno" label="Turno *" placeholder="-- Elige un turno --"
                        :options="$opcionesTurno" :value="$curso->turno->value ?? ($curso->turno ?? '')" />

                </div>

                <div class="mt-5 grid grid-cols-1 gap-5 md:grid-cols-3">
                    <x-formulario.entrada name="hora_inicio" label="Hora inicio *" type="time" :value="$hora($curso->hora_inicio ?? null)" />

                    <x-formulario.entrada name="hora_final" label="Hora fin *" type="time" :value="$hora($curso->hora_final ?? null)" />
                </div>

                {{-- Solo para turno partido (se muestra u oculta según el turno elegido) --}}
                <div id="segundo-tramo" @class([
                    'hidden' =>
                        old('turno', $curso->turno->value ?? ($curso->turno ?? '')) !==
                        'PARTIDO',
                ])>
                    <span class="mb-1 block text-sm font-medium text-slate-700">Segundo tramo (turno partido) *</span>
                    <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                        <x-formulario.entrada name="hora_inicio2" label="Hora inicio *" type="time" />
                        <x-formulario.entrada name="hora_final2" label="Hora fin *" type="time" />
                    </div>
            </fieldset>

            {{-- Calendario: genera los días en curso_calendario (no se guarda en la tabla curso) --}}
            <fieldset class="mb-8" id="apartado-calendario">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Calendario del curso
                </legend>

                @if ($editando)
                    <div
                        class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-stone-200 bg-stone-50 px-4 py-3 text-sm">
                        <span class="text-slate-600">
                            @if ($diasCalendario)
                                Este curso tiene <strong class="text-marca-950">{{ $diasCalendario }}
                                    {{ $diasCalendario === 1 ? 'día' : 'días' }}</strong> en su calendario.
                                Si cambias las fechas o el horario, esos días se ajustan solos.
                            @else
                                Este curso todavía no tiene días en su calendario.
                            @endif
                        </span>
                        <label class="inline-flex items-center gap-2 font-semibold text-marca-950">
                            <input type="hidden" name="generar_calendario" value="0">
                            <input type="checkbox" name="generar_calendario" value="1" id="generar_calendario"
                                class="h-4 w-4 rounded border-stone-300 accent-marca-800" @checked($generar)>
                            Añadir días al calendario
                        </label>
                    </div>
                @endif

                <div id="opciones-calendario" class="space-y-5">
                    <div>
                        <span class="mb-2 block text-sm font-medium text-slate-700">Días de clase *</span>

                        <input type="hidden" name="calendario_modo" value="semana">
                        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Días de clase"
                            id="dias-semana">
                            @foreach ($nombresDias as $numero => $nombreDia)
                                <label class="cursor-pointer">
                                    <input type="checkbox" name="dias_semana[]" value="{{ $numero }}"
                                        class="peer sr-only" @checked(in_array($numero, $diasMarcados, true))>
                                    <span title="{{ $nombreDia }}"
                                        class="inline-flex h-10 min-w-12 items-center justify-center rounded-lg border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-600 transition hover:border-marca-700 peer-checked:border-marca-800 peer-checked:bg-marca-800 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-marca-700 peer-focus-visible:ring-offset-1">
                                        {{ \Illuminate\Support\Str::substr($nombreDia, 0, 3) }}
                                    </span>
                                </label>
                            @endforeach
                            <button type="button" data-dias="1,2,3,4,5"
                                class="ml-1 px-2 text-xs font-semibold text-marca-800 underline underline-offset-2 hover:text-marca-950">L–V</button>
                            <button type="button" data-dias="1,2,3,4,5,6,7"
                                class="px-2 text-xs font-semibold text-marca-800 underline underline-offset-2 hover:text-marca-950">Todos</button>
                        </div>
                        @error('dias_semana')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
            </fieldset>

            {{-- Bloque donde antes estaba Aula, ahora ponemos CONTACTO y NIVEL DE FORMACIÓN --}}
            <div class="mb-8 grid grid-cols-1 gap-5 md:grid-cols-2">
                <fieldset>
                    <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Nivel de
                        formación</legend>
                    <x-formulario.seleccion name="nivel_formacion" label="Nivel de formación *"
                        placeholder="-- Elige un nivel --" :options="$opcionesNivel" :value="isset($curso) ? $curso->nivel_formacion : ''" />
                </fieldset>

                <fieldset>
                    <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Contacto</legend>
                    <x-formulario.entrada name="tecnico_comunidad" id="tecnico_comunidad" label="Técnico Comunidad *"
                        maxlength="45" :value="$curso->tecnico_comunidad ?? ''" />
                </fieldset>
            </div>

            <fieldset class="mb-8">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Contenidos y
                    Objetivos</legend>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2 mb-5">
                    <x-formulario.area name="objetivos" label="Objetivos *" maxlength="500" rows="3"
                        :value="$curso->objetivos ?? ''" />

                    <x-formulario.area name="contenido" label="Contenido *" maxlength="1000" rows="6"
                        :value="$curso->contenido ?? ''" />
                </div>
            </fieldset>

            <fieldset class="mb-8">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Observaciones
                </legend>
                <x-formulario.area name="observaciones" label="Observaciones" maxlength="200" rows="3"
                    :value="$curso->observaciones ?? ''" />
            </fieldset>

            <div class="flex flex-wrap justify-end gap-3">
                @if (\Illuminate\Support\Facades\Route::has('curso.crearTablaCurso'))
                    <a href="{{ route('curso.crearTablaCurso') }}"
                        class="inline-flex items-center justify-center rounded-lg px-5 py-2 text-sm font-semibold text-slate-700 hover:bg-stone-100">
                        Cancelar
                    </a>
                @endif
                <button type="reset"
                    class="inline-flex items-center justify-center rounded-lg border border-stone-300 bg-white px-5 py-2 text-sm font-semibold text-marca-950 hover:bg-stone-50">
                    Limpiar
                </button>
                <button type="submit"
                    class="inline-flex items-center justify-center rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">
                    {{ $editando ? 'Actualizar curso' : 'Guardar curso' }}
                </button>
            </div>
        </form>
    </section>

    <script>
        const form = document.getElementById('curso-form');
        const turno = document.getElementById('turno');
        const horaInicio = document.getElementById('hora_inicio');
        const horaFinal = document.getElementById('hora_final');
        const fechaIni = document.getElementById('fecha_inicio');
        const fechaFin = document.getElementById('fecha_fin');

        // Al elegir turno, propone un horario si las horas están vacías
        const horarios = {
            'MAÑANA': ['09:00', '14:00'],
            'TARDE': ['16:00', '20:00'],
            'PARTIDO': ['09:00', '14:00', '16:00', '18:00']
        };
        turno.addEventListener('change', () => {
            const h = horarios[turno.value];
            if (!h) return;
            if (!horaInicio.value) horaInicio.value = h[0];
            if (!horaFinal.value) horaFinal.value = h[1];
            // Turno partido: también propone el segundo tramo
            const ini2 = document.getElementById('hora_inicio2');
            const fin2 = document.getElementById('hora_final2');
            if (h[2] && !ini2.value) ini2.value = h[2];
            if (h[3] && !fin2.value) fin2.value = h[3];
        });

        // La fecha de fin no puede ser anterior a la de inicio
        const ajustarFechaFin = () => {
            fechaFin.min = fechaIni.value;
        };
        fechaIni.addEventListener('change', ajustarFechaFin);
        ajustarFechaFin();

        // La hora de fin no puede ser anterior a la de inicio (y el 2º tramo va después del 1º)
        const horaInicio2 = document.getElementById('hora_inicio2');
        const horaFinal2 = document.getElementById('hora_final2');
        const ajustarHoraFin = () => {
            horaFinal.min = horaInicio.value;
            horaInicio2.min = horaFinal.value;
            horaFinal2.min = horaInicio2.value;
        };
        [horaInicio, horaFinal, horaInicio2, horaFinal2].forEach(c => c.addEventListener('change', ajustarHoraFin));
        ajustarHoraFin();

        // Apartado Calendario: al editar solo se usa si se marca "Añadir días al calendario"
        const generar = document.getElementById('generar_calendario');
        const opciones = document.getElementById('opciones-calendario');
        const diasSem = document.querySelectorAll('input[name="dias_semana[]"]');
        const segundoTramo = document.getElementById('segundo-tramo');
        const ajustarCalendario = () => {
            const activo = !generar || generar.checked;
            const partido = turno.value === 'PARTIDO';
            opciones.classList.toggle('hidden', !activo);
            opciones.querySelectorAll('input, button').forEach(c => c.disabled = !activo);

            // Segundo tramo: solo con turno partido, y entonces es obligatorio
            segundoTramo.classList.toggle('hidden', !partido);
            segundoTramo.querySelectorAll('input').forEach(c => {
                c.disabled = !activo || !partido;
                c.required = activo && partido;
            });
        };
        generar?.addEventListener('change', ajustarCalendario);
        turno.addEventListener('change', ajustarCalendario);
        ajustarCalendario();

        // Botones rápidos de días: L–V / Todos
        document.querySelectorAll('[data-dias]').forEach(boton => {
            boton.addEventListener('click', () => {
                const dias = boton.dataset.dias.split(',');
                diasSem.forEach(c => c.checked = dias.includes(c.value));
            });
        });

        // Si se generan días, al menos uno marcado
        form.addEventListener('submit', (e) => {
            const activo = !generar || generar.checked;
            if (activo && !document.querySelector('input[name="dias_semana[]"]:checked')) {
                e.preventDefault();
                alert('Marca al menos un día de clase.');
            }
        });

        // Contador de caracteres de los textarea (objetivos, contenido, observaciones)
        document.querySelectorAll('[data-contador]').forEach(span => {
            const campo = document.getElementById(span.dataset.contador);
            campo?.addEventListener('input', () => span.textContent = campo.value.length);
        });

        // Horas según modalidad: presencial → solo presenciales, teleformación → solo teleformación
        const modalidad = document.getElementById('modalidad');
        const horasPres = document.getElementById('horas_presenciales');
        const horasTele = document.getElementById('horas_teleformacion');
        const ajustarHoras = () => {
            const m = modalidad.value;
            horasPres.disabled = m === 'TELEFORMACION';
            horasTele.disabled = m === 'PRESENCIAL';
            horasPres.required = m === 'PRESENCIAL' || m === 'MIXTA';
            horasTele.required = m === 'TELEFORMACION' || m === 'MIXTA';
        };
        modalidad.addEventListener('change', ajustarHoras);
        ajustarHoras();



        // -------------------------------------------------------------
        // Lógica robusta para el Desplegable de Aula y Centro
        // -------------------------------------------------------------
        // -------------------------------------------------------------
        // Empresa → Centro → Aula
        // -------------------------------------------------------------
        const todasLasAulas = @json($aulas ?? []);
        const todosLosCentros = @json($centrosEmpresa ?? []);
        const selectAula = document.getElementById('aula-select');
        const selectCentro = document.getElementById('centro_id');

        // Valores previos (priorizando old() tras un error de validación y luego $curso en edición)
        const aulaActual = @json(old('aula', $curso->aula ?? ''));
        const centroIdActual = @json(old('centro_id', $curso->centro_id ?? ''));

        const obtenerEmpresaId = () => document.querySelector('[name="empresa_id"]')?.value ?? '';
        const obtenerCentroId = () => selectCentro ? selectCentro.value : '';

        const actualizarAulasYModalidad = () => {
            if (!selectAula) return;

            // Teleformación: no aplica aula
            if (modalidad.value === 'TELEFORMACION') {
                selectAula.innerHTML = '<option value="">-- No aplica (Teleformación) --</option>';
                selectAula.disabled = true;
                return;
            }

            const centroId = obtenerCentroId();
            if (!centroId) {
                selectAula.innerHTML = '<option value="">-- Primero selecciona un centro --</option>';
                selectAula.disabled = true;
                return;
            }

            const aulas = todasLasAulas.filter(a => String(a.centro_id) === String(centroId));
            if (aulas.length === 0) {
                selectAula.innerHTML = '<option value="">-- No hay aulas registradas en este centro --</option>';
                selectAula.disabled = true;
                return;
            }

            selectAula.disabled = false;
            selectAula.innerHTML = '<option value="">-- Elige un aula --</option>';
            aulas.forEach(a => {
                const option = document.createElement('option');
                option.value = a.nombre_aula;
                option.textContent = a.nombre_aula;
                option.selected = String(a.nombre_aula).trim() === String(aulaActual).trim();
                selectAula.appendChild(option);
            });
        };

        const actualizarCentros = () => {
            if (!selectCentro) return;
            const empresaId = obtenerEmpresaId();
            const previo = selectCentro.value || String(centroIdActual ?? '');

            if (!empresaId) {
                selectCentro.innerHTML = '<option value="">-- Primero selecciona una empresa --</option>';
                selectCentro.disabled = true;
            } else {
                const centros = todosLosCentros.filter(c => String(c.empresa_id) === String(empresaId));
                if (centros.length === 0) {
                    selectCentro.innerHTML = '<option value="">-- Esta empresa no tiene centros --</option>';
                    selectCentro.disabled = true;
                } else {
                    selectCentro.disabled = false;
                    selectCentro.innerHTML = '<option value="">-- Elige un centro --</option>';
                    centros.forEach(c => {
                        const option = document.createElement('option');
                        option.value = c.id;
                        option.textContent = c.nombre;
                        option.selected = String(c.id) === previo;
                        selectCentro.appendChild(option);
                    });
                }
            }
            actualizarAulasYModalidad();
        };

        selectCentro?.addEventListener('change', actualizarAulasYModalidad);
        modalidad.addEventListener('change', actualizarAulasYModalidad);

        // El selector de empresa es un componente propio: además de los eventos, se vigila su valor
        const campoEmpresa = document.querySelector('[name="empresa_id"]');
        ['change', 'input'].forEach(ev => campoEmpresa?.addEventListener(ev, actualizarCentros));
        let empresaPrevia = obtenerEmpresaId();
        setInterval(() => {
            const actual = obtenerEmpresaId();
            if (actual !== empresaPrevia) {
                empresaPrevia = actual;
                actualizarCentros();
            }
        }, 300);

        actualizarCentros();

        // El mensaje de éxito desaparece al empezar a escribir
        form?.addEventListener('focusin', () => {
            document.getElementById('success-alert')?.remove();
        }, {
            once: true
        });
        const todosLosPresupuestos = @json($presupuestosFormacion ?? []);
        const selectPresupuesto = document.getElementById('presupuesto_id');
        const presupuestoIdActual = @json(old('presupuesto_id', $curso->presupuesto_id ?? ($presupuestoInicial['id'] ?? '')));

        const obtenerFormacionId = () => document.querySelector('[name="formacion_id"]')?.value ?? '';

        const actualizarPresupuestos = () => {
            if (!selectPresupuesto) return;
            const formacionId = obtenerFormacionId();
            const previo = selectPresupuesto.value || String(presupuestoIdActual ?? '');

            if (!formacionId) {
                selectPresupuesto.innerHTML = '<option value="">-- Primero selecciona una formación --</option>';
                selectPresupuesto.disabled = true;
                return;
            }

            const lista = todosLosPresupuestos.filter(p => String(p.formacion_id) === String(formacionId));
            if (lista.length === 0) {
                selectPresupuesto.innerHTML = '<option value="">-- Esta formación no tiene presupuestos --</option>';
                selectPresupuesto.disabled = true;
                return;
            }

            selectPresupuesto.disabled = false;
            selectPresupuesto.innerHTML = '<option value="">-- Elige un presupuesto --</option>';
            lista.forEach(p => {
                const option = document.createElement('option');
                option.value = p.id;
                option.textContent = p.texto;
                option.selected = String(p.id) === previo;
                selectPresupuesto.appendChild(option);
            });

            aplicarFechasPresupuesto();
        };

        // El selector de formación es un componente propio: además de los eventos, se vigila su valor
        const campoFormacion = document.querySelector('[name="formacion_id"]');
        ['change', 'input'].forEach(ev => campoFormacion?.addEventListener(ev, actualizarPresupuestos));
        let formacionPrevia = obtenerFormacionId();
        setInterval(() => {
            const actual = obtenerFormacionId();
            if (actual !== formacionPrevia) {
                formacionPrevia = actual;
                actualizarPresupuestos();
            }
        }, 300);

        const esNuevoCurso = @json(! isset($curso) || ! $curso->exists);
        const hayOldFechas = @json(old('fecha_inicio') !== null || old('fecha_fin') !== null);
        let presupuestoAplicado = String(presupuestoIdActual ?? '');

        const aplicarFechasPresupuesto = () => {
            if (! esNuevoCurso || hayOldFechas) return;

            const id = String(selectPresupuesto.value || '');
            const p = todosLosPresupuestos.find(x => String(x.id) === id);
            if (! p || presupuestoAplicado === id) return;

            presupuestoAplicado = id;

            if (p.fecha_inicio) {
                fechaIni.value = p.fecha_inicio;
                fechaIni.dispatchEvent(new Event('change')); // actualiza el min de fecha_fin
            }
            if (p.fecha_fin) {
                fechaFin.value = p.fecha_fin;
            }
        };

        actualizarPresupuestos();
        selectPresupuesto?.addEventListener('change', aplicarFechasPresupuesto);
        selectPresupuesto?.addEventListener('change', () => aplicarDatosPresupuesto());

        // -------------------------------------------------------------
        // Datos de la acción formativa: el grupo hereda código, modalidad, nivel, horas, objetivos y contenidos
        // -------------------------------------------------------------
        const datosAcciones = @json($formacionesDatos ?? []);
        const camposAccion = ['codigo_accion', 'modalidad', 'nivel_formacion', 'horas_presenciales', 'horas_teleformacion', 'objetivos', 'contenido'];
        const avisoAccion = document.getElementById('aviso-accion');
        const bloquear = (e) => e.preventDefault();

        const aplicarAccion = () => {
            const datos = datosAcciones[obtenerFormacionId()] || null;
            const completa = datos && datos.modalidad;

            camposAccion.forEach(nombre => {
                const campo = document.querySelector(`[name="${nombre}"]`);
                if (!campo) return;
                if (completa && nombre in datos) {
                    campo.value = datos[nombre] ?? '';
                }
                const fijo = completa && (nombre in datos || nombre.startsWith('horas_'));
                // Los select no admiten readonly: se impide cambiarlos sin desactivarlos (si no, no se enviarían)
                if (campo.tagName === 'SELECT') {
                    ['mousedown', 'keydown'].forEach(ev => fijo ? campo.addEventListener(ev, bloquear) : campo.removeEventListener(ev, bloquear));
                } else {
                    campo.readOnly = fijo;
                }
                campo.classList.toggle('bg-stone-100', fijo);
                campo.classList.toggle('cursor-not-allowed', fijo);
            });

            if (completa) {
                modalidad.dispatchEvent(new Event('change'));
                avisoAccion.textContent = 'El código, la modalidad, el nivel, las horas, los objetivos y los contenidos son de la acción formativa: para cambiarlos, edita la formación.';
                avisoAccion.classList.remove('hidden');
            } else if (obtenerFormacionId()) {
                avisoAccion.textContent = 'Esta acción formativa aún no tiene sus datos: los que pongas aquí se guardarán también en ella.';
                avisoAccion.classList.remove('hidden');
            } else {
                avisoAccion.classList.add('hidden');
            }

            aplicarDatosPresupuesto();
        };

        // Curso nuevo desde un presupuesto: modalidad, nivel y horas son los que ha pedido el cliente.
        // Si no coinciden con la formación, al guardar el curso va a una acción formativa con esos datos
        // (CursoService::conAccionDelPresupuesto); la formación original no cambia.
        const textoAccion = d => {
            const pres = parseFloat(d.horas_presenciales) || 0, tele = parseFloat(d.horas_teleformacion) || 0;
            const horas = d.modalidad === 'PRESENCIAL' ? pres + ' h presenciales'
                : d.modalidad === 'TELEFORMACION' ? tele + ' h de teleformación'
                : pres + ' h presenciales + ' + tele + ' h de teleformación';
            return horas + ', nivel ' + (String(d.nivel_formacion) === '1' ? 'superior' : 'básico');
        };

        function aplicarDatosPresupuesto() {
            if (!esNuevoCurso || !selectPresupuesto) return;
            const p = todosLosPresupuestos.find(x => String(x.id) === String(selectPresupuesto.value || ''));
            const accion = datosAcciones[obtenerFormacionId()] || null;
            if (!p || !p.accion || !accion || !accion.modalidad) return;

            ['modalidad', 'nivel_formacion', 'horas_presenciales', 'horas_teleformacion'].forEach(nombre => {
                const campo = document.querySelector(`[name="${nombre}"]`);
                if (campo) campo.value = p.accion[nombre] ?? '';
            });
            modalidad.dispatchEvent(new Event('change'));

            const igual = ['modalidad', 'nivel_formacion', 'horas_presenciales', 'horas_teleformacion']
                .every(n => String(parseFloat(p.accion[n]) || p.accion[n] || 0) === String(parseFloat(accion[n]) || accion[n] || 0));

            if (!igual) {
                avisoAccion.textContent = 'El presupuesto pide ' + textoAccion(p.accion) + ', y la acción formativa es de ' + textoAccion(accion)
                    + '. El curso se creará con los datos del presupuesto en su propia acción formativa (copia de esta, con otro código de acción). La formación original no cambia.';
                avisoAccion.classList.remove('hidden');
            }
        }

        let accionPrevia = null;
        setInterval(() => {
            const actual = obtenerFormacionId();
            if (actual !== accionPrevia) {
                accionPrevia = actual;
                aplicarAccion();
            }
        }, 300);
    </script>

</x-interfaz.layout.app>
