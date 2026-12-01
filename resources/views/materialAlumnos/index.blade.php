<x-interfaz.layout.app titulo="Recibís" :rol="$rol" :usuario="$nombre">

    <x-interfaz.panel.cabecera titulo="Recibís de material"
        subtitulo="Cursos con material que se quedan los alumnos: quién lo ha recibido y si está la hoja firmada (FUNDAE)" />

    <x-interfaz.panel.avisos />

    <x-interfaz.panel.tarjeta titulo="Cursos">
        <nav aria-label="Filtrar" class="mb-4 flex flex-wrap gap-1">
            @foreach ($pestanas as $clave => [$texto, $cuenta])
                <a href="{{ route('materialAlumnos.index', ['filtro' => $clave]) }}" @if ($filtro === $clave) aria-current="page" @endif
                    class="rounded-lg px-3 py-2 text-sm font-semibold {{ $filtro === $clave ? 'bg-marca-950 text-white' : 'text-slate-700 hover:bg-stone-100' }}">
                    {{ $texto }} <span class="opacity-70">{{ $cuenta }}</span>
                </a>
            @endforeach
        </nav>

        <x-tabla.tabla :columnas="['Curso', 'Fechas', 'Alumnos con el material', 'Hoja firmada', ['', 'right']]"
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
</x-interfaz.layout.app>
