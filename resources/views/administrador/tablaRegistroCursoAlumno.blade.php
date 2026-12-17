<x-interfaz.panel.tarjeta titulo="Registro de actividad">
    <x-tabla.tabla vacio="Sin registros." :columnas="['Alumno', 'Tipo', 'Fecha', 'Hora', 'Realizado por']">
        @foreach ($registros as $registro)
            @php
                $colores = [
                    'MODIFICACION' => 'bg-amber-100 text-amber-800',
                    'ALTA' => 'bg-green-100 text-green-800',
                    'BAJA' => 'bg-rose-100 text-rose-800',
                ];
                $tipo = $registro->tipo_registro->value;
            @endphp
              <tr>
                <td class="px-4 py-3 text-slate-700">{{ $registro->cursoAlumno?->persona?->nombre_completo ?? '—' }}</td>
                <td class="px-4 py-3">
                    <span
                        class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $colores[$tipo] ?? 'bg-stone-100 text-slate-600' }}">
                        {{ ucfirst(strtolower(str_replace('_', ' ', $tipo))) }}
                    </span>
                </td>
                <td class="px-4 py-3 text-slate-700">{{ $registro->fecha->format('d/m/Y') }}</td>
                <td class="px-4 py-3 text-slate-700">{{ $registro->tiempo }}</td>
                <td class="px-4 py-3 whitespace-nowrap">
                    @if ($registro->persona)
                        <a href="{{ route('persona.visualizar', $registro->persona) }}"
                            class="text-teal-800 hover:underline">
                            {{ $registro->persona->nombre_completo }}
                        </a>
                        @if ($registro->persona->usuario)
                            <div class="mt-0.5 font-mono text-xs text-slate-400">{{ $registro->persona->usuario->usuario }}</div>
                        @endif
                    @else
                        <span class="text-slate-400">—</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-tabla.tabla>
</x-interfaz.panel.tarjeta>