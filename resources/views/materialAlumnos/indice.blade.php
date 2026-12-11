<x-interfaz.layout.app titulo="Recibís" :rol="$rol" :usuario="$nombre">

    <x-interfaz.panel.cabecera titulo="Recibís de material"
        subtitulo="Cursos con material que se quedan los alumnos: quién lo ha recibido y si está la hoja firmada (FUNDAE)" />

    <x-interfaz.panel.avisos />

    <form id="filtros-recibis" method="GET" action="{{ route('materialAlumnos.indice') }}"
          class="mb-6 flex flex-wrap xl:flex-nowrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

        <input type="hidden" name="filtro" value="{{ $filtro }}" data-fijo>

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
            <x-formulario.buscador-desplegable
                name="formacion_nombre"
                label="Nombre Formación"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todas las formaciones --"
                :options="$formacionesFiltro ?? []"
                :value="$formacionNombre ?? ''"
            />
        </div>

        <div class="w-24 shrink-0">
            <label for="codigo_accion" class="mb-1 block text-xs font-medium text-slate-700">Cód. Acción</label>
            <input id="codigo_accion" name="codigo_accion" type="search" value="{{ $codigoAccion ?? '' }}" placeholder="Código..."
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <div class="w-24 shrink-0">
            <label for="codigo_grupo" class="mb-1 block text-xs font-medium text-slate-700">Cód. Grupo</label>
            <input id="codigo_grupo" name="codigo_grupo" type="search" value="{{ $codigoGrupo ?? '' }}" placeholder="Grupo..."
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <div class="w-32 shrink-0">
            <label for="entregas" class="mb-1 block text-xs font-medium text-slate-700">Entregas</label>
            <select id="entregas" name="entregas"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todas</option>
                <option value="completas" @selected(($entregas ?? '') === 'completas')>Completas</option>
                <option value="parciales" @selected(($entregas ?? '') === 'parciales')>Parciales</option>
                <option value="ninguna" @selected(($entregas ?? '') === 'ninguna')>Ninguna</option>
            </select>
        </div>

        <div class="w-32 shrink-0">
            <label for="hoja" class="mb-1 block text-xs font-medium text-slate-700">Hoja firmada</label>
            <select id="hoja" name="hoja"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todas</option>
                <option value="si" @selected(($hoja ?? '') === 'si')>Sí</option>
                <option value="falta" @selected(($hoja ?? '') === 'falta')>Falta</option>
            </select>
        </div>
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

        <div class="flex shrink-0 items-center">
            <button type="button" id="limpiar-filtros" title="Quitar filtros"
                    class="rounded-lg px-2.5 py-1.5 text-sm font-semibold text-slate-700 hover:bg-stone-100">
                Limpiar
            </button>
        </div>
    </form>

    <div id="listado-recibis">
    <x-interfaz.panel.tarjeta titulo="Cursos">
        <nav aria-label="Filtrar" class="mb-4 flex flex-wrap gap-1">
            @foreach ($pestanas as $clave => [$texto, $cuenta])
                <a href="{{ route('materialAlumnos.indice', array_merge(array_filter(request()->except(['filtro', 'page']), fn ($v) => $v !== null && $v !== ''), ['filtro' => $clave])) }}" @if ($filtro === $clave) aria-current="page" @endif
                    class="rounded-lg px-3 py-2 text-sm font-semibold {{ $filtro === $clave ? 'bg-marca-950 text-white' : 'text-slate-700 hover:bg-stone-100' }}">
                    {{ $texto }} <span class="opacity-70">{{ $cuenta }}</span>
                </a>
            @endforeach
        </nav>

        <x-tabla.tabla :columnas="['Curso', 'Fechas', 'Alumnos con el material', 'Hoja firmada', ['', 'right']]" :paginacion="$cursos"
            :vacio="$filtro === 'pendientes' ? 'No hay nada pendiente: todos los cursos tienen sus entregas y la hoja firmada.' : 'Todavía no se ha servido material que se queden los alumnos.'">
            @foreach ($cursos as $c)
                @php $s = $situacion[$c->id]; $completo = $s['alumnos'] && $s['entregados'] >= $s['alumnos']; @endphp
                <tr>
                    <td class="px-4 py-3">
                        <a href="{{ route('materialAlumnos.ver', $c) }}" class="font-semibold text-marca-950 hover:underline">{{ $c->formacion?->nombre ?? 'Curso' }}</a>
                        <p class="text-xs text-slate-500">Acción {{ $c->codigo_accion }} / Grupo {{ $c->codigo_grupo }}</p>
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap text-slate-600">{{ $c->fecha_inicio?->format('d/m') }} – {{ $c->fecha_fin?->format('d/m/Y') }}</td>
                    <td class="px-4 py-3">
                        <x-interfaz.panel.etiqueta :color="$completo ? 'verde' : ($s['entregados'] ? 'ambar' : 'rojo')">{{ $s['entregados'] }} de {{ $s['alumnos'] }}</x-interfaz.panel.etiqueta>
                    </td>
                    <td class="px-4 py-3">
                        <x-interfaz.panel.etiqueta :color="$s['recibis'] ? 'verde' : 'rojo'">{{ $s['recibis'] ? 'Sí' . ($s['recibis'] > 1 ? ' (' . $s['recibis'] . ')' : '') : 'Falta' }}</x-interfaz.panel.etiqueta>
                    </td>
                    <td class="px-4 py-3 text-right">
                        <a href="{{ route('materialAlumnos.ver', $c) }}" class="inline-flex items-center rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-semibold text-marca-900 hover:bg-stone-50">Abrir</a>
                    </td>
                </tr>
            @endforeach
        </x-tabla.tabla>
    </x-interfaz.panel.tarjeta>
    </div>

    <script>
        (() => {
            const form = document.getElementById('filtros-recibis');
            const listado = document.getElementById('listado-recibis');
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
                    const nuevo = doc.getElementById('listado-recibis');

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
                form.querySelectorAll('input:not([data-fijo]), select').forEach(campo => { campo.value = ''; });
                clearTimeout(temporizador);
                recargarListado();
            });
        })();
    </script>
</x-interfaz.layout.app>