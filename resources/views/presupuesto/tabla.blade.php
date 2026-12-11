<x-tabla.tabla vacio="Todavía no hay presupuestos guardados." :columnas="[
    ['Acciones', 'center'],
    'Formación',
    'Empresa Bonificada',
    'Ubicación',
    ['Alumnos', 'right'],
    ['Horas', 'right'],
    ['Importe bonificado', 'right'],
    'Fecha bonificación',
    'Estado',
    'Curso',
    'Estado Curso'
]">
    @foreach ($presupuestos as $p)
        @php
            $estado = $p->estado_presupuesto;
            $caducado = $p->estaCaducado();
            $curso = $p->cursos->first();
            $estadoCurso = $curso?->estado_curso;
            $estado = $p->estado_presupuesto->value ?? $p->estado_presupuesto;
            $colorEstado = match (strtoupper((string) $estado)) {
                'PENDIENTE' => 'bg-amber-100 text-amber-800',
                'ACEPTADO', 'APROBADO' => 'bg-emerald-100 text-emerald-800',
                'RECHAZADO', 'CANCELADO' => 'bg-red-100 text-red-800',
                default => 'bg-stone-100 text-slate-700',
            };
        @endphp
        <x-tabla.fila>
            {{-- ACCIONES --}}
            <td class="px-4 py-3 text-center whitespace-nowrap">
                <div class="inline-flex items-center gap-2">
                    <x-tabla.boton-editar :href="route('presupuesto.editarPresupuesto', $p->id)" />
                    <x-tabla.boton-eliminar :action="route('presupuesto.eliminarPresupuesto', $p->id)" />
                </div>
            </td>
            <td class="px-4 py-3 font-medium text-slate-800">{{ $p->formacion->nombre ?? '—' }}</td>
            <td class="px-4 py-3 font-medium text-slate-800">{{ $p->empresa->nombre ?? '—' }}</td>
            <td class="px-4 py-3 text-slate-700">{{ $p->ubicacion_formacion ?? '—' }}</td>
            <td class="px-4 py-3 text-right text-slate-700">{{ $p->numero_alumnos ?? '—' }}</td>
            <td class="px-4 py-3 text-right text-slate-700">{{ $p->horas_totales ?? '—' }}</td>
            <td class="px-4 py-3 whitespace-nowrap text-right text-slate-700">
                {{ $p->importe_bonificado !== null ? number_format((float) $p->importe_bonificado, 2, ',', '.') . ' €' : '—' }}
            </td>
            <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                {{ $p->fecha_bonificado ? \Illuminate\Support\Carbon::parse($p->fecha_bonificado)->format('d/m/Y') : '—' }}
            </td>

            {{-- ESTADO --}}
            <td class="px-4 py-3">
                @if ($estado)
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $colorEstado }}">
                        {{ \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::lower(str_replace('_', ' ', $estado))) }}
                    </span>
                @else
                    <span class="text-slate-400">—</span>
                @endif
            </td>
            <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                @if ($curso)
                    <a href="{{ route('curso.ver', $curso->id) }}" class="font-semibold text-marca-800 hover:underline">
                        {{ $curso->codigo_accion }}/{{ $curso->codigo_grupo }}
                    </a>
                    @if ($p->cursos->count() > 1)
                        <span class="text-xs text-slate-500">+{{ $p->cursos->count() - 1 }}</span>
                    @endif
                @else
                    <span class="text-slate-400">Sin curso</span>
                @endif
            </td>

            <td class="px-4 py-3">
                @if ($estadoCurso)
                    <span
                        class="whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $estadoCurso->chip() }}">
                        {{ $estadoCurso->texto() }}
                    </span>
                @else
                    <span class="text-slate-400">—</span>
                @endif
            </td>

        </x-tabla.fila>
    @endforeach
</x-tabla.tabla>
