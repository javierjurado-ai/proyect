{{-- Ficha de una formación (acción formativa): solo lectura, con sus cursos y presupuestos --}}
@php
    $modalidad = $formacion->modalidad ? ucfirst(strtolower($formacion->modalidad->value)) : null;
    $area = $formacion->areaProfesional
        ? trim(($formacion->areaProfesional->codigo ? $formacion->areaProfesional->codigo . ' · ' : '') . $formacion->areaProfesional->descripcion)
        : null;
    $horas = fn ($valor) => $valor !== null && $valor !== '' ? (float) $valor . ' h' : '—';
@endphp

<x-interfaz.layout.app :titulo="$formacion->nombre" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera :titulo="$formacion->nombre"
        :subtitulo="($formacion->codigo_accion ? 'Acción ' . $formacion->codigo_accion . ' · ' : '') . ($formacion->tieneDatosDeAccion() ? $formacion->describir() : 'Sin datos de la acción')">
        <x-slot:acciones>
            <a href="{{ route('formacion.indice') }}"
               class="inline-flex items-center gap-1 rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-marca-950 hover:bg-stone-50">
                ← Volver a formaciones
            </a>
            <a href="{{ route('formacion.editarFormacion', $formacion->id) }}"
               class="inline-flex items-center gap-1 rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900">
                Editar
            </a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    <div class="space-y-6">

        {{-- DATOS DE LA ACCIÓN --}}
        <section class="rounded-xl border border-stone-200 bg-white p-6 lg:p-8">
            <div class="mb-4 flex items-center justify-between gap-3">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-marca-800">Datos de la acción</h3>
                <x-interfaz.panel.etiqueta :color="$formacion->activo ? 'verde' : 'gris'">
                    {{ $formacion->activo ? 'Activa' : 'Inactiva' }}
                </x-interfaz.panel.etiqueta>
            </div>

            <div class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-4">
                <div>
                    <span class="block text-xs font-medium text-stone-500">Código de acción</span>
                    <span class="font-mono text-sm font-semibold text-stone-900">{{ $formacion->codigo_accion ?? '—' }}</span>
                </div>
                <div>
                    <span class="block text-xs font-medium text-stone-500">Grupo de acción (FUNDAE)</span>
                    <span class="font-mono text-sm font-semibold text-stone-900">{{ $formacion->grupo_accion ?? '—' }}</span>
                </div>
                <div class="lg:col-span-2">
                    <span class="block text-xs font-medium text-stone-500">Área profesional</span>
                    <span class="text-sm font-semibold text-stone-900">{{ $area ?: '—' }}</span>
                </div>
                <div>
                    <span class="block text-xs font-medium text-stone-500">Modalidad</span>
                    <span class="text-sm font-semibold text-stone-900">{{ $modalidad ?? '—' }}</span>
                </div>
                <div>
                    <span class="block text-xs font-medium text-stone-500">Nivel</span>
                    <span class="text-sm font-semibold text-stone-900">{{ $formacion->nivel?->texto() ?? '—' }}</span>
                </div>
                <div>
                    <span class="block text-xs font-medium text-stone-500">Horas totales</span>
                    <span class="text-sm font-semibold text-stone-900">{{ $horas($formacion->horas_totales) }}</span>
                </div>
                <div>
                    <span class="block text-xs font-medium text-stone-500">Presenciales / teleformación</span>
                    <span class="text-sm font-semibold text-stone-900">{{ $horas($formacion->horas_presenciales) }} / {{ $horas($formacion->horas_teleformacion) }}</span>
                </div>
            </div>

            <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <div>
                    <span class="mb-1 block text-xs font-medium text-stone-500">Objetivos</span>
                    <p class="whitespace-pre-line text-sm text-stone-800">{{ $formacion->objetivos ?: '—' }}</p>
                </div>
                <div>
                    <span class="mb-1 block text-xs font-medium text-stone-500">Contenidos</span>
                    <p class="whitespace-pre-line text-sm text-stone-800">{{ $formacion->contenidos ?: '—' }}</p>
                </div>
            </div>
        </section>

        {{-- CURSOS (GRUPOS) DE LA FORMACIÓN --}}
        <section class="rounded-xl border border-stone-200 bg-white p-6 lg:p-8">
            <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-marca-800">
                Cursos <span class="text-stone-400">({{ $cursos->count() }})</span>
            </h3>

            <x-tabla.tabla vacio="Todavía no se ha hecho ningún curso de esta formación."
                :columnas="['Acción / Grupo', 'Empresa formadora', 'Empresas cliente', 'Inicio', 'Fin', 'Estado']">
                @foreach ($cursos as $curso)
                    @php $estado = $curso->estado(); @endphp
                    <tr class="hover:bg-stone-50">
                        <td class="px-4 py-3 font-mono whitespace-nowrap">
                            <a href="{{ route('curso.visualizar', $curso->id) }}" class="font-semibold text-marca-800 hover:underline">
                                {{ $curso->codigo_accion ?? '—' }} / {{ $curso->codigo_grupo ?? '—' }}
                            </a>
                        </td>
                        <td class="px-4 py-3 text-slate-700">{{ $curso->empresa?->nombre ?? '—' }}</td>
                        <td class="px-4 py-3 text-slate-700">{{ $curso->empresas->pluck('nombre')->sort()->implode(', ') ?: '—' }}</td>
                        <td class="px-4 py-3 whitespace-nowrap text-slate-700">{{ $curso->fecha_inicio?->format('d/m/Y') ?? '—' }}</td>
                        <td class="px-4 py-3 whitespace-nowrap text-slate-700">{{ $curso->fecha_fin?->format('d/m/Y') ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <x-interfaz.panel.etiqueta :color="$estado->color()">{{ $estado->texto() }}</x-interfaz.panel.etiqueta>
                        </td>
                    </tr>
                @endforeach
            </x-tabla.tabla>
        </section>

        {{-- PRESUPUESTOS DE LA FORMACIÓN --}}
        <section class="rounded-xl border border-stone-200 bg-white p-6 lg:p-8">
            <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-marca-800">
                Presupuestos <span class="text-stone-400">({{ $presupuestos->count() }})</span>
            </h3>

            <x-tabla.tabla vacio="No hay presupuestos de esta formación."
                :columnas="['Nº', 'Empresa', 'Alumnos', ['Importe bonificado', 'right'], 'Inicio previsto', 'Estado']">
                @foreach ($presupuestos as $presupuesto)
                    <tr class="hover:bg-stone-50">
                        <td class="px-4 py-3 font-mono whitespace-nowrap">
                            <a href="{{ route('presupuesto.ver', $presupuesto->id) }}" class="font-semibold text-marca-800 hover:underline">
                                #{{ $presupuesto->id }}
                            </a>
                        </td>
                        <td class="px-4 py-3 text-slate-700">{{ $presupuesto->empresa?->nombre ?? '—' }}</td>
                        <td class="px-4 py-3 text-slate-700">{{ $presupuesto->numero_alumnos ?? '—' }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-slate-700">
                            {{ $presupuesto->importe_bonificado !== null ? number_format((float) $presupuesto->importe_bonificado, 2, ',', '.') . ' €' : '—' }}
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap text-slate-700">{{ $presupuesto->fecha_inicio_prevista?->format('d/m/Y') ?? '—' }}</td>
                        <td class="px-4 py-3">
                            @if ($presupuesto->estado_presupuesto)
                                <x-interfaz.panel.etiqueta :color="$presupuesto->estado_presupuesto->color()">{{ $presupuesto->estado_presupuesto->texto() }}</x-interfaz.panel.etiqueta>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-tabla.tabla>
        </section>
    </div>

</x-interfaz.layout.app>
