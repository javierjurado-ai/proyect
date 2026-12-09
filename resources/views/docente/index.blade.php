@php
    $total = $docentes->total();
    $hayFiltro = $buscar !== '' || $cursoId || !empty($fInicio) || !empty($fFin)
        || !empty($formacionNombre) || !empty($empresaNombre) || !empty($estado);
    $horas = fn ($h) => rtrim(rtrim(number_format((float) $h, 2, ',', '.'), '0'), ',');
@endphp

<x-interfaz.layout.app titulo="Docentes" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="Docentes"
        subtitulo="{{ $total }} {{ $total === 1 ? 'docente' : 'docentes' }}{{ $hayFiltro ? ' con este filtro' : ' que imparten algún curso' }}">
        <x-slot:acciones>
            <a href="{{ route('persona.create') }}"
               class="inline-flex items-center rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">
                Nueva persona
            </a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    <form id="filtros-docentes" method="GET" action="{{ route('docente.index') }}"
          class="mb-6 flex flex-wrap xl:flex-nowrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

        <div class="w-32 shrink-0">
            <label for="fecha_inicio" class="mb-1 block text-xs font-medium text-slate-700">Fecha inicio</label>
            <input id="fecha_inicio" name="fecha_inicio" type="date" value="{{ $fInicio ?? '' }}"
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <div class="w-32 shrink-0">
            <label for="fecha_fin" class="mb-1 block text-xs font-medium text-slate-700">Fecha fin</label>
            <input id="fecha_fin" name="fecha_fin" type="date" value="{{ $fFin ?? '' }}"
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <div class="min-w-32 flex-1">
            <label for="buscar" class="mb-1 block text-xs font-medium text-slate-700">Docente</label>
            <input id="buscar" name="buscar" type="search" value="{{ $buscar }}" placeholder="Nombre, DNI, NIE o email..."
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <div class="min-w-32 flex-1">
            <x-formulario.buscador-desplegable
                name="formacion_nombre"
                label="Nombre Formación"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todas las formaciones --"
                :options="$formacionesFiltro ?? []"
                :value="$formacionNombre ?? ''"
            />
        </div>

        <div class="min-w-32 flex-1">
            <x-formulario.buscador-desplegable
                name="empresa"
                label="Empresa"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todas las empresas --"
                :options="$empresasFiltro ?? []"
                :value="$empresaNombre ?? ''"
            />
        </div>

        <div class="w-44 shrink-0">
            <label for="curso" class="mb-1 block text-xs font-medium text-slate-700">Curso</label>
            <select id="curso" name="curso"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                @foreach ($cursos as $id => $texto)
                    <option value="{{ $id }}" @selected($cursoId == $id)>{{ $texto }}</option>
                @endforeach
            </select>
        </div>

        <div class="w-32 shrink-0">
            <label for="estado" class="mb-1 block text-xs font-medium text-slate-700">Estado</label>
            <select id="estado" name="estado"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                <option value="en_marcha" @selected(($estado ?? '') === 'en_marcha')>En marcha</option>
                <option value="proximos" @selected(($estado ?? '') === 'proximos')>Próximos</option>
                <option value="terminados" @selected(($estado ?? '') === 'terminados')>Terminados</option>
            </select>
        </div>

        <div class="flex shrink-0 items-center">
            <button type="button" id="limpiar-filtros" title="Quitar filtros"
                    class="rounded-lg px-2.5 py-1.5 text-sm font-semibold text-slate-700 hover:bg-stone-100">
                Limpiar
            </button>
        </div>
    </form>

    <div id="listado-docentes">
    <x-interfaz.panel.tarjeta titulo="Listado de docentes">
        <x-tabla.tabla :vacio="$hayFiltro ? 'Ningún docente coincide con la búsqueda.' : 'Todavía no hay docentes asignados a ningún curso.'"
            :columnas="['Docente', 'DNI / NIE', 'Contacto', ['Cursos', 'center'], ['En marcha', 'center'], ['Horas', 'right'], ['Estado', 'center'], ['Acciones', 'center']]">
            @foreach ($docentes as $d)
                <tr class="hover:bg-stone-50">
                    <td class="px-4 py-3">
                        <a href="{{ route('docente.visualizar', $d) }}" class="font-semibold text-marca-900 hover:underline" title="Ver ficha">
                            {{ $d->primer_apellido }} {{ $d->segundo_apellido }}, {{ $d->nombre }}
                        </a>
                    </td>
                    <td class="px-4 py-3 font-mono text-slate-700">{{ $d->DNI ?: $d->NIE ?: '—' }}</td>
                    <td class="px-4 py-3 text-slate-700">
                        <span class="block">{{ $d->email }}</span>
                        <span class="block text-xs text-slate-500">{{ $d->telefono }}</span>
                    </td>
                    <td class="px-4 py-3 text-center font-semibold text-slate-900">{{ $d->cursos_count }}</td>
                    <td class="px-4 py-3 text-center">
                        @if ($d->en_marcha_count)
                            <span class="rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-semibold text-green-800">{{ $d->en_marcha_count }}</span>
                        @else
                            <span class="text-slate-400">0</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap text-right text-slate-700">{{ $horas($d->horas_total) }} h</td>
                    @php $estadoDocente = $d->roles->first()?->pivot?->estado ?? 'ALTA'; @endphp
                    <td class="px-4 py-3 text-center">
                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $estadoDocente === 'ALTA' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">{{ $estadoDocente }}</span>
                    </td>
                    <td class="px-4 py-3 text-center">
                        <form method="POST" action="{{ route('docente.estado', $d) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="estado" value="{{ $estadoDocente === 'ALTA' ? 'BAJA' : 'ALTA' }}">
                            <button type="submit" class="rounded-lg border px-3 py-1.5 text-xs font-semibold {{ $estadoDocente === 'ALTA' ? 'border-red-200 text-red-700 hover:bg-red-50' : 'border-green-200 text-green-700 hover:bg-green-50' }}">
                                {{ $estadoDocente === 'ALTA' ? 'Dar de baja' : 'Dar de alta' }}
                            </button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </x-tabla.tabla>

        <div class="mt-4">{{ $docentes->links() }}</div>
    </x-interfaz.panel.tarjeta>
    </div>

    <script>
        (() => {
            const form = document.getElementById('filtros-docentes');
            const listado = document.getElementById('listado-docentes');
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
                    const nuevo = doc.getElementById('listado-docentes');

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
                form.querySelectorAll('input, select').forEach(campo => { campo.value = ''; });
                clearTimeout(temporizador);
                recargarListado();
            });
        })();
    </script>

</x-interfaz.layout.app>