@php
    // El listado tiene una fila por curso y empresa cliente
    $filas = method_exists($cursos, 'total') ? $cursos->total() : $cursos->count();
    $totalCursos = $totalCursos ?? $filas;

    $hayFiltro = !empty($fInicio) || !empty($fFin) || !empty($formacionNombre)
        || !empty($empresaFormadora) || !empty($empresaCliente) || !empty($modalidad)
        || !empty($codigoAccion) || !empty($codigoGrupo) || !empty($estadoCurso)
        || request('fundae') === 'pendientes';

    $textoSubtitulo = $totalCursos . ' ' . ($totalCursos === 1 ? 'curso' : 'cursos')
        . ' · ' . $filas . ' ' . ($filas === 1 ? 'fila' : 'filas') . ' por clientes'
        . ($hayFiltro ? ' con este filtro' : '');

    $puedeGestionar ??= in_array($rol, [
        \App\Models\Enums\TipoRol::Administrador->value,
        \App\Models\Enums\TipoRol::Coordinador->value,
    ], true);
@endphp

<x-interfaz.layout.app titulo="Cursos" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="Cursos" :subtitulo="$textoSubtitulo">
        <x-slot:acciones>
            @if ($puedeGestionar)
                <a href="{{ route('curso.crearFormulario') }}"
                    class="inline-flex items-center rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">
                    Nuevo curso
                </a>
            @endif
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    {{-- Filtros en una sola fila (filtrado en vivo, sin botón Buscar) --}}
    <form id="filtros-cursos" method="GET" action="{{ route('curso.crearTablaCurso') }}"
          class="mb-6 flex flex-wrap xl:flex-nowrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

       

        {{-- 3. Nombre Formación --}}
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

        {{-- 4. Empresa Formadora --}}
        <div class="min-w-32 flex-1">
            <x-formulario.buscador-desplegable
                name="empresa_formadora"
                label="Empresa Formadora"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todas las empresas --"
                :options="$empresasFiltro ?? []"
                :value="$empresaFormadora ?? ''"
            />
        </div>

        {{-- 5. Empresa Cliente --}}
        <div class="min-w-32 flex-1">
            <x-formulario.buscador-desplegable
                name="empresa_cliente"
                label="Empresa Cliente"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todos los clientes --"
                :options="$clientesFiltro ?? []"
                :value="$empresaCliente ?? ''"
            />
        </div>

        {{-- 6. Modalidad --}}
        <div class="w-28 shrink-0">
            <label for="modalidad" class="mb-1 block text-xs font-medium text-slate-700">Modalidad</label>
            <select id="modalidad" name="modalidad"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todas</option>
                @foreach ($modalidadesFiltro ?? [] as $val => $text)
                    <option value="{{ $val }}" @selected(($modalidad ?? '') == $val)>{{ $text }}</option>
                @endforeach
            </select>
        </div>

        {{-- 7. Código Acción --}}
        <div class="w-24 shrink-0">
            <label for="codigo_accion" class="mb-1 block text-xs font-medium text-slate-700">Cód. Acción</label>
            <input id="codigo_accion" name="codigo_accion" type="search" value="{{ $codigoAccion ?? '' }}" placeholder="Código..."
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        {{-- 8. Código Grupo --}}
        <div class="w-24 shrink-0">
            <label for="codigo_grupo" class="mb-1 block text-xs font-medium text-slate-700">Cód. Grupo</label>
            <input id="codigo_grupo" name="codigo_grupo" type="search" value="{{ $codigoGrupo ?? '' }}" placeholder="Grupo..."
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        {{-- 9. Estado --}}
        <div class="w-32 shrink-0">
            <label for="estado_curso" class="mb-1 block text-xs font-medium text-slate-700">Estado</label>
            <select id="estado_curso" name="estado_curso"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                @foreach ($estadosFiltro ?? [] as $val => $text)
                    <option value="{{ $val }}" @selected(($estadoCurso ?? '') === $val)>{{ $text }}</option>
                @endforeach
            </select>
        </div>

         {{-- 1. Fecha inicio --}}
        <div class="w-32 shrink-0">
            <label for="fecha_inicio" class="mb-1 block text-xs font-medium text-slate-700">Fecha inicio</label>
            <input id="fecha_inicio" name="fecha_inicio" type="date" value="{{ $fInicio ?? '' }}"
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        {{-- 2. Fecha fin --}}
        <div class="w-32 shrink-0">
            <label for="fecha_fin" class="mb-1 block text-xs font-medium text-slate-700">Fecha fin</label>
            <input id="fecha_fin" name="fecha_fin" type="date" value="{{ $fFin ?? '' }}"
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        {{-- Se conserva el filtro FUNDAE si venía en la URL --}}
        @if (request('fundae') === 'pendientes')
            <input type="hidden" name="fundae" value="pendientes">
        @endif

        {{-- 10. Limpiar (siempre visible, sin recargar la página) --}}
        <div class="flex shrink-0 items-center">
            <button type="button" id="limpiar-filtros" title="Quitar filtros"
                    class="rounded-lg px-2.5 py-1.5 text-sm font-semibold text-slate-700 hover:bg-stone-100">
                Limpiar
            </button>
        </div>
    </form>

    @if (request('fundae') === 'pendientes')
        <div class="mb-4 flex items-center justify-between rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <span>Cursos con alguna comunicación FUNDAE sin enviar. Entra en el curso → pestaña FUNDAE.</span>
            <a href="{{ route('curso.crearTablaCurso') }}" class="font-semibold underline">Ver todos</a>
        </div>
    @else
        <p class="mb-2 text-right text-sm"><a href="{{ route('curso.crearTablaCurso', ['fundae' => 'pendientes']) }}" class="font-semibold text-marca-800 hover:underline">Ver solo los que tienen comunicaciones FUNDAE pendientes</a></p>
    @endif

    <div id="listado-cursos">
        <x-interfaz.panel.tarjeta titulo="Listado de Cursos">
            @include('curso.tabla')

            @if (method_exists($cursos, 'links'))
                <div class="mt-4">{{ $cursos->links() }}</div>
            @endif
        </x-interfaz.panel.tarjeta>
    </div>

    <script>
        (() => {
            const form = document.getElementById('filtros-cursos');
            const listado = document.getElementById('listado-cursos');
            const limpiar = document.getElementById('limpiar-filtros');
            let temporizador;
            let controlador;

            const recargarListado = async () => {
                // Query solo con los filtros que tienen valor
                const params = new URLSearchParams(new FormData(form));
                [...params.keys()].forEach(k => {
                    if (!params.get(k)) params.delete(k);
                });
                const url = form.action + (params.toString() ? '?' + params : '');

                // Cancela la petición anterior si el usuario sigue escribiendo
                controlador?.abort();
                controlador = new AbortController();

                try {
                    const respuesta = await fetch(url, {
                        signal: controlador.signal
                    });
                    const html = await respuesta.text();
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const nuevo = doc.getElementById('listado-cursos');

                    if (nuevo) {
                        listado.innerHTML = nuevo.innerHTML;
                        history.replaceState(null, '', url);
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

            // Enter en un campo: actualiza sin recargar la página
            form.addEventListener('submit', (e) => {
                e.preventDefault();
                clearTimeout(temporizador);
                recargarListado();
            });

            // Limpiar: vacía todos los campos y actualiza el listado
            limpiar.addEventListener('click', () => {
                form.querySelectorAll('input, select').forEach(campo => { campo.value = ''; });
                clearTimeout(temporizador);
                recargarListado();
            });
        })();
    </script>

</x-interfaz.layout.app>