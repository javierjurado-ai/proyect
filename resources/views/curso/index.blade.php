@php
    // Número de cursos distintos (el listado tiene una fila por curso y cliente)
    $total = $totalCursos ?? (method_exists($cursos, 'total') ? $cursos->total() : $cursos->count());

    $hayFiltro = !empty($fInicio) || !empty($fFin) || !empty($formacionNombre) || !empty($empresaFormadora)
        || !empty($empresaCliente) || !empty($estadoCurso) || !empty($modalidad)
        || !empty($codigoAccion) || !empty($codigoGrupo) || request('fundae') === 'pendientes';
@endphp

<x-interfaz.layout.app titulo="Cursos" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="Cursos" subtitulo="{{ $total }} {{ $total === 1 ? 'curso registrado' : 'cursos registrados' }}{{ $hayFiltro ? ' con este filtro' : '' }}">
        <x-slot:acciones>
            <a href="{{ route('curso.crearFormulario') }}"
               class="inline-flex items-center rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">
                Nuevo curso
            </a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    {{-- Formulario de filtros independientes (se reenvía solo, sin recargar la página) --}}
    <form id="filtros-cursos" method="GET" action="{{ route('curso.crearTablaCurso') }}"
          class="mb-6 flex flex-wrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

        {{-- 1. Fecha inicio --}}
        <div class="w-36 shrink-0">
            <label for="fecha_inicio" class="mb-1 block text-xs font-medium text-slate-700">Fecha inicio</label>
            <input id="fecha_inicio" name="fecha_inicio" type="date" value="{{ $fInicio ?? '' }}"
                   class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        {{-- 2. Fecha fin --}}
        <div class="w-36 shrink-0">
            <label for="fecha_fin" class="mb-1 block text-xs font-medium text-slate-700">Fecha fin</label>
            <input id="fecha_fin" name="fecha_fin" type="date" value="{{ $fFin ?? '' }}"
                   class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        {{-- 3. Nombre formación --}}
        <div class="min-w-44 flex-1">
            <x-formulario.buscador-desplegable
                name="formacion_nombre"
                label="Nombre Formación"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todas las formaciones --"
                :options="$formacionesFiltro ?? []"
                :value="$formacionNombre ?? ''"
            />
        </div>

        {{-- 4. Empresa formadora --}}
        <div class="min-w-40 flex-1">
            <x-formulario.buscador-desplegable
                name="empresa_formadora"
                label="Empresa Formadora"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todas las empresas --"
                :options="$empresasFiltro ?? []"
                :value="$empresaFormadora ?? ''"
            />
        </div>

        {{-- 5. Empresa cliente --}}
        <div class="min-w-40 flex-1">
            <x-formulario.buscador-desplegable
                name="empresa_cliente"
                label="Empresa Cliente"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todas las empresas --"
                :options="$clientesFiltro ?? []"
                :value="$empresaCliente ?? ''"
            />
        </div>

        {{-- 6. Estado del curso --}}
        <div class="w-36 shrink-0">
            <label for="estado_curso" class="mb-1 block text-xs font-medium text-slate-700">Estado del curso</label>
            <select id="estado_curso" name="estado_curso"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                @foreach ($estadosFiltro ?? [] as $val => $text)
                    <option value="{{ $val }}" @selected(($estadoCurso ?? '') == $val)>{{ $text }}</option>
                @endforeach
            </select>
        </div>

        {{-- 7. Modalidad --}}
        <div class="w-36 shrink-0">
            <label for="modalidad" class="mb-1 block text-xs font-medium text-slate-700">Modalidad</label>
            <select id="modalidad" name="modalidad"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todas</option>
                @foreach ($modalidadesFiltro ?? [] as $val => $text)
                    <option value="{{ $val }}" @selected(($modalidad ?? '') == $val)>{{ $text }}</option>
                @endforeach
            </select>
        </div>

        {{-- 8. Código acción --}}
        <div class="w-28 shrink-0">
            <label for="codigo_accion" class="mb-1 block text-xs font-medium text-slate-700">Cód. Acción</label>
            <input id="codigo_accion" name="codigo_accion" type="search" value="{{ $codigoAccion ?? '' }}" placeholder="Código..."
                   class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        {{-- 9. Código grupo --}}
        <div class="w-28 shrink-0">
            <label for="codigo_grupo" class="mb-1 block text-xs font-medium text-slate-700">Cód. Grupo</label>
            <input id="codigo_grupo" name="codigo_grupo" type="search" value="{{ $codigoGrupo ?? '' }}" placeholder="Grupo..."
                   class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        {{-- Se conserva el filtro FUNDAE si venía en la URL --}}
        @if (request('fundae') === 'pendientes')
            <input type="hidden" name="fundae" value="pendientes">
        @endif

        {{-- Botones de acción --}}
        <div class="flex shrink-0 items-center gap-2">
            <button type="submit" class="rounded-lg bg-marca-800 px-4 py-1.5 text-sm font-semibold text-white hover:bg-marca-900">Buscar</button>
            @if ($hayFiltro)
                <a href="{{ route('curso.crearTablaCurso') }}" title="Quitar filtros"
                   class="rounded-lg px-2.5 py-1.5 text-sm font-semibold text-slate-700 hover:bg-stone-100">Limpiar</a>
            @endif
        </div>
    </form>

    <div id="listado-cursos">
        <x-interfaz.panel.tarjeta titulo="Listado de cursos">
            @include('curso.tabla')

            @if (method_exists($cursos, 'links'))
                <div class="mt-4">{{ $cursos->links() }}</div>
            @endif
        </x-interfaz.panel.tarjeta>
    </div>

    <script>
        (() => {
            const form    = document.getElementById('filtros-cursos');
            const listado = document.getElementById('listado-cursos');
            let temporizador;
            let controlador;

            const recargarListado = async () => {
                // Construye la query solo con los filtros que tienen valor
                const params = new URLSearchParams(new FormData(form));
                [...params.keys()].forEach(k => { if (!params.get(k)) params.delete(k); });
                const url = form.action + (params.toString() ? '?' + params : '');

                // Cancela la petición anterior si el usuario sigue escribiendo
                controlador?.abort();
                controlador = new AbortController();

                try {
                    const respuesta = await fetch(url, { signal: controlador.signal });
                    const html      = await respuesta.text();
                    const doc       = new DOMParser().parseFromString(html, 'text/html');
                    const nuevo     = doc.getElementById('listado-cursos');

                    if (nuevo) {
                        listado.innerHTML = nuevo.innerHTML;
                        history.replaceState(null, '', url); // la URL refleja el filtro actual
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') console.error(error);
                }
            };

            // Espera 300 ms tras la última tecla antes de buscar
            const programar = () => {
                clearTimeout(temporizador);
                temporizador = setTimeout(recargarListado, 300);
            };

            form.addEventListener('input', programar);
            form.addEventListener('change', programar);

            // El botón Buscar sigue funcionando, pero sin recargar la página
            form.addEventListener('submit', (e) => {
                e.preventDefault();
                clearTimeout(temporizador);
                recargarListado();
            });
        })();
    </script>

</x-interfaz.layout.app>