@php
    $euros = fn($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $titulo = $esCoordinador ? 'Mis presupuestos' : 'Presupuestos';
    $chip = fn(bool $activo) => $activo
        ? 'bg-marca-800 text-white'
        : 'bg-white text-slate-700 border border-stone-300 hover:bg-stone-50';
@endphp

<x-interfaz.layout.app titulo="Presupuestos" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera :titulo="$titulo"
        subtitulo="{{ $abiertosTotal ?? $pestanas['abiertos'][1] }} abiertos por {{ $euros($importeAbierto) }}">
        <x-slot:acciones>
            @if ($esComercial)
                <a href="{{ route('presupuesto.crearFormulario') }}"
                    class="inline-flex items-center rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">
                    Nuevo presupuesto
                </a>
            @endif
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    @if (session('ok'))
        <div class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('ok') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif

    <form id="filtros-presupuestos" method="GET" action="{{ route('presupuesto.indice') }}"
        class="mb-6 flex flex-wrap xl:flex-nowrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

        <input type="hidden" name="estado" value="{{ $filtro }}" data-fijo>


        <div class="w-32 shrink-0">
            <label for="numero" class="mb-1 block text-xs font-medium text-slate-700">Número</label>
            <input id="numero" name="numero" type="search" value="{{ $numeroTexto ?? '' }}"
                placeholder="P-2026-0012"
                class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        @isset($empresasFiltro)
            <div class="min-w-32 flex-1">
                <x-formulario.buscador-desplegable name="empresa" label="Empresa" placeholder="Escribe o selecciona..."
                    texto-todos="-- Todas las empresas --" :options="$empresasFiltro ?? []" :value="$empresaNombre ?? ''" />
            </div>

            <div class="min-w-32 flex-1">
                <x-formulario.buscador-desplegable name="formacion_nombre" label="Nombre Formación"
                    placeholder="Escribe o selecciona..." texto-todos="-- Todas las formaciones --" :options="$formacionesFiltro ?? []"
                    :value="$formacionNombre ?? ''" />
            </div>
        @else
            <div class="min-w-32 flex-1">
                <label for="buscar" class="mb-1 block text-xs font-medium text-slate-700">Empresa o formación</label>
                <input id="buscar" name="buscar" type="search" value="{{ request('buscar') }}"
                    placeholder="Empresa o formación..."
                    class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
            </div>
        @endisset

        <div class="w-28 shrink-0">
            <label for="modalidad" class="mb-1 block text-xs font-medium text-slate-700">Modalidad</label>
            <select id="modalidad" name="modalidad"
                class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todas</option>
                @foreach ($modalidadesFiltro ?? collect(\App\Models\Enums\Modalidad::cases())->mapWithKeys(fn($m) => [$m->value => ucfirst(strtolower($m->value))]) as $val => $text)
                    <option value="{{ $val }}" @selected(($modalidad ?? '') === $val)>{{ $text }}</option>
                @endforeach
            </select>
        </div>
        
        <div class="w-32 shrink-0">
            <label for="validez_desde" class="mb-1 block text-xs font-medium text-slate-700">Validez desde</label>
            <input id="validez_desde" name="validez_desde" type="date" value="{{ $fDesde ?? '' }}"
                class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <div class="w-32 shrink-0">
            <label for="validez_hasta" class="mb-1 block text-xs font-medium text-slate-700">Hasta</label>
            <input id="validez_hasta" name="validez_hasta" type="date" value="{{ $fHasta ?? '' }}"
                class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        @unless ($esCoordinador)
            <div class="flex shrink-0 items-center pb-1.5">
                <label class="flex items-center gap-1.5 text-sm text-slate-700">
                    <input type="checkbox" name="mios" value="1" @checked(request()->boolean('mios'))
                        class="rounded border-slate-300 text-marca-800 focus:ring-marca-700"> Solo míos
                </label>
            </div>
        @endunless

        <div class="flex shrink-0 items-center">
            <button type="button" id="limpiar-filtros" title="Quitar filtros"
                class="rounded-lg px-2.5 py-1.5 text-sm font-semibold text-slate-700 hover:bg-stone-100">
                Limpiar
            </button>
        </div>
    </form>

    <div id="listado-presupuestos">
        <x-interfaz.panel.tarjeta titulo="Listado de presupuestos">
            <nav aria-label="Filtrar por estado" class="mb-4 flex flex-wrap items-center gap-2">
                @foreach ($pestanas as $clave => [$texto, $cuantos])
                    <a href="{{ request()->fullUrlWithQuery(['estado' => $clave, 'page' => null]) }}"
                        class="rounded-full px-3 py-1 text-xs font-semibold {{ $chip($filtro === $clave) }}">
                        {{ $texto }} <span class="opacity-70">{{ $cuantos }}</span>
                    </a>
                @endforeach
            </nav>

            @if ($presupuestos->isEmpty())
                <p class="py-6 text-center text-sm text-slate-500">No hay presupuestos en esta vista.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr
                                class="border-b border-stone-200 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                <th class="px-3 py-2">Número</th>
                                <th class="px-3 py-2">Empresa</th>
                                <th class="px-3 py-2">Formación</th>
                                <th class="px-3 py-2 text-right">Alumnos</th>
                                <th class="px-3 py-2 text-right">Importe</th>
                                <th class="px-3 py-2">Validez</th>
                                <th class="px-3 py-2">Estado</th>
                                <th class="px-3 py-2">Curso</th>
                                <th class="px-3 py-2">Estado curso</th>
                                <th class="px-3 py-2 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            @foreach ($presupuestos as $p)
                                @php
                                    $estado = $p->estado_presupuesto;
                                    $caducado = $p->estaCaducado();
                                    $curso = $p->cursos->first();
                                    $estadoCurso = $curso?->estado_curso;
                                    $enviado = $estado?->value === 'ENVIADO';
                                @endphp
                                <tr class="align-middle hover:bg-stone-50">
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        <a href="{{ route('presupuesto.ver', $p->id) }}"
                                            class="font-semibold text-marca-800 hover:underline">{{ $p->numero }}</a>
                                    </td>
                                    <td class="px-3 py-3">
                                        @if ($p->empresa)
                                            <a href="{{ route('empresa.visualizar', $p->empresa_id) }}"
                                                class="text-slate-900 hover:underline">{{ $p->empresa->nombre }}</a>
                                        @else
                                            <span class="text-xs text-slate-400">Sin empresa</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-slate-700">
                                        {{ $p->formacion?->nombre ?? '—' }}
                                        <span
                                            class="block text-xs text-slate-500">{{ $p->horas_totales ? (float) $p->horas_totales . ' h' : '' }}
                                            {{ $p->modalidad ? '· ' . ucfirst(strtolower($p->modalidad->value)) : '' }}</span>
                                    </td>
                                    <td class="px-3 py-3 text-right text-slate-700">{{ $p->numero_alumnos ?? '—' }}
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap text-right font-semibold">
                                        {{ $euros($p->importe_bonificado) }}</td>
                                    <td
                                        class="px-3 py-3 whitespace-nowrap {{ $caducado ? 'font-semibold text-red-700' : 'text-slate-700' }}">
                                        {{ $p->validez_hasta?->format('d/m/Y') ?? '—' }}
                                    </td>
                                    <td class="px-3 py-3">
                                        @if ($caducado)
                                            <x-interfaz.panel.etiqueta
                                                color="rojo">Caducado</x-interfaz.panel.etiqueta>
                                        @elseif ($estado)
                                            <span
                                                class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold {{ $estado->chip() }}">{{ $estado->texto() }}</span>
                                        @endif
                @if ($p->estaPagado())
                    <span class="whitespace-nowrap rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800 ml-1" title="Pagado el {{ $p->fecha_pago->format('d/m/Y') }}">Pagado</span>
                @endif
                                        @if ($curso)
                                            <span class="mt-1 block text-xs text-slate-500">Curso
                                                {{ $curso->codigo_accion }}/{{ $curso->codigo_grupo }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        @if ($curso)
                                            <span
                                                class="font-semibold text-slate-900">{{ $curso->codigo_accion }}/{{ $curso->codigo_grupo }}</span>
                                            @if ($p->cursos->count() > 1)
                                                <span
                                                    class="text-xs text-slate-500">+{{ $p->cursos->count() - 1 }}</span>
                                            @endif
                                        @else
                                            <span class="text-xs text-slate-400">Sin curso</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3">
                                        @if ($estadoCurso)
                                            @php
                                                $colorCurso = match ($estadoCurso) {
                                                    \App\Models\Enums\EstadoCurso::NoIniciado
                                                        => 'bg-stone-100 text-slate-700',
                                                    \App\Models\Enums\EstadoCurso::EnProceso
                                                        => 'bg-blue-100 text-blue-800',
                                                    \App\Models\Enums\EstadoCurso::Finalizado
                                                        => 'bg-emerald-100 text-emerald-800',
                                                    \App\Models\Enums\EstadoCurso::Cancelado
                                                        => 'bg-red-100 text-red-800',
                                                };
                                            @endphp
                                            <span
                                                class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold {{ $colorCurso }}">
                                                {{ \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::lower(str_replace('_', ' ', $estadoCurso->value))) }}
                                            </span>
                                        @else
                                            <span class="text-slate-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3">
                                        <div class="flex justify-end gap-2">
                                            <a href="{{ route('presupuesto.ver', $p->id) }}"
                                                class="rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-stone-50">Ver</a>

                                            @unless ($enviado)
                                                @if ($esCoordinador && $puedeGestionar && $estado?->puedeRevisarse())
                                                    <form method="POST" action="{{ route('presupuesto.enviar', $p) }}">
                                                        @csrf @method('PATCH')
                                                        <button
                                                            class="rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-700">Revisado</button>
                                                    </form>
                                                @endif

                                                @if ($esCoordinador && $estado?->puedeAceptarse())
                                                    <form method="POST" action="{{ route('presupuesto.aceptar', $p) }}">
                                                        @csrf @method('PATCH')
                                                        <button
                                                            class="rounded-lg bg-marca-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-marca-900">Aceptar</button>
                                                    </form>
                                                @endif

                                                @if ($estado === \App\Models\Enums\EstadoPresupuesto::Pendiente)
                                                    <a href="{{ route('presupuesto.editarPresupuesto', $p->id) }}"
                                                        class="rounded-lg border border-marca-800 bg-white px-3 py-1.5 text-xs font-semibold text-marca-800 hover:bg-stone-50">Modificar</a>
                                                @endif
                                            @endunless
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-4">{{ $presupuestos->links() }}</div>
            @endif
        </x-interfaz.panel.tarjeta>
    </div>

    <script>
        (() => {
            const form = document.getElementById('filtros-presupuestos');
            const listado = document.getElementById('listado-presupuestos');
            const limpiar = document.getElementById('limpiar-filtros');
            let temporizador;
            let controlador;

            const recargarListado = async () => {
                const params = new URLSearchParams(new FormData(form));
                [...params.keys()].forEach(k => {
                    if (!params.get(k)) params.delete(k);
                });
                const url = form.action + (params.toString() ? '?' + params : '');

                controlador?.abort();
                controlador = new AbortController();

                try {
                    const respuesta = await fetch(url, {
                        signal: controlador.signal
                    });
                    const html = await respuesta.text();
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const nuevo = doc.getElementById('listado-presupuestos');

                    if (nuevo) {
                        listado.innerHTML = nuevo.innerHTML;
                        history.replaceState(null, '', url);
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') console.error(error);
                }
            };

            const programar = () => {
                clearTimeout(temporizador);
                temporizador = setTimeout(recargarListado, 300);
            };

            form.addEventListener('input', programar);
            form.addEventListener('change', programar);

            form.addEventListener('submit', (e) => {
                e.preventDefault();
                clearTimeout(temporizador);
                recargarListado();
            });

            limpiar.addEventListener('click', () => {
                form.querySelectorAll('input:not([data-fijo]), select').forEach(campo => {
                    if (campo.type === 'checkbox') campo.checked = false;
                    else campo.value = '';
                });
                clearTimeout(temporizador);
                recargarListado();
            });
        })();
    </script>

</x-interfaz.layout.app>
