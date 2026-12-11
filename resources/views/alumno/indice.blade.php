@php
    $total = $alumnos->total();
    $hayFiltro = $buscar !== '' || $cursoId || ($situacion ?? '') !== '' || !empty($fInicio) || !empty($fFin)
        || !empty($formacionNombre) || !empty($empresaNombre) || !empty($diploma);
@endphp

<x-interfaz.layout.app titulo="Alumnos" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="Alumnos"
        subtitulo="{{ $total }} {{ $total === 1 ? 'alumno' : 'alumnos' }}{{ $hayFiltro ? ' con este filtro' : ' de alta' }}">
    </x-interfaz.panel.cabecera>

    @if (session('ok'))
        <div role="status" class="mb-6 rounded-lg border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('ok') }}</div>
    @endif
    @if (session('error'))
        <div role="alert" class="mb-6 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif

    <form id="filtros-alumnos" method="GET" action="{{ route('alumno.indice') }}"
          class="mb-6 flex flex-wrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

      

        <div class="min-w-32 flex-1">
            <label for="buscar" class="mb-1 block text-xs font-medium text-slate-700">Alumno</label>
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
            <label for="diploma" class="mb-1 block text-xs font-medium text-slate-700">Diploma</label>
            <select id="diploma" name="diploma"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                <option value="SI" @selected(($diploma ?? '') === 'SI')>Con diploma</option>
                <option value="NO" @selected(($diploma ?? '') === 'NO')>Sin diploma</option>
            </select>
        </div>

        <div class="w-32 shrink-0">
            <label for="situacion" class="mb-1 block text-xs font-medium text-slate-700">Situación</label>
            <select id="situacion" name="situacion"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                @foreach (\App\Services\EstadoRolService::SITUACIONES as $valor => $texto)
                    <option value="{{ $valor }}" @selected(($situacion ?? '') === $valor)>{{ $texto }}</option>
                @endforeach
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

    <div id="listado-alumnos">
    <x-interfaz.panel.tarjeta titulo="Listado de alumnos">
        <x-tabla.tabla :vacio="$hayFiltro ? 'Ningún alumno coincide con la búsqueda.' : 'Todavía no hay alumnos inscritos en ningún curso.'"
            :columnas="['Alumno', 'DNI / NIE', 'Contacto', 'Empresas', ['Cursos', 'center'], ['Diplomas', 'center'], ['Estado', 'center']]">
            @foreach ($alumnos as $a)
                <tr class="hover:bg-stone-50">
                    <td class="px-4 py-3">
                        <a href="{{ route('alumno.visualizar', $a) }}" class="font-semibold text-marca-900 hover:underline" title="Ver ficha">
                            {{ $a->primer_apellido }} {{ $a->segundo_apellido }}, {{ $a->nombre }}
                        </a>
                    </td>
                    <td class="px-4 py-3 font-mono text-slate-700">{{ $a->DNI ?: $a->NIE ?: '—' }}</td>
                    <td class="px-4 py-3 text-slate-700">
                        <span class="block">{{ $a->email }}</span>
                        <span class="block text-xs text-slate-500">{{ $a->telefono }}</span>
                    </td>
                    <td class="px-4 py-3 text-slate-700">
                        {{ $a->empresasComoAlumno->pluck('nombre')->unique()->implode(', ') ?: '—' }}
                    </td>
                    <td class="px-4 py-3 text-center font-semibold text-slate-900">{{ $a->cursos_count }}</td>
                    <td class="px-4 py-3 text-center text-slate-700">{{ $a->diplomas_count }}</td>
                    @php
                        // Estado del rol ALUMNO (rol_persona.estado); sus cursos se conservan
                        $deBaja = $a->estaDeBajaComo(\App\Models\Enums\TipoRol::Alumno);
                    @endphp
                    <td class="px-4 py-3 text-center">
                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $deBaja ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' }}">
                            {{ $deBaja ? 'BAJA' : 'ALTA' }}
                        </span>
                    </td>
                </tr>
            @endforeach
        </x-tabla.tabla>

        <div class="mt-4">{{ $alumnos->links() }}</div>
    </x-interfaz.panel.tarjeta>
    </div>

    <script>
        (() => {
            const form = document.getElementById('filtros-alumnos');
            const listado = document.getElementById('listado-alumnos');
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
                    const nuevo = doc.getElementById('listado-alumnos');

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