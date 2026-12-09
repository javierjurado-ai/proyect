@php
    $puedeGestionar = in_array($rol, [
        \App\Models\Enums\TipoRol::Administrador->value,
        \App\Models\Enums\TipoRol::Coordinador->value,
    ], true);

    $columnas = array_merge(
        $puedeGestionar ? [['Acciones', 'center']] : [],
        [
            'Acción / Grupo',
            'Formación',
            'Estado',                       
            'Empresa formadora',
            'Empresa cliente',
            'Inicio',
            'Fin',
            'Turno',
            'Horario',
            'Aula',
            'Modalidad',
        ]
    $puedeGestionar = in_array(
        $rol,
        [\App\Models\Enums\TipoRol::Administrador->value, \App\Models\Enums\TipoRol::Coordinador->value],
        true,
    );

    $columnas = array_merge($puedeGestionar ? [['Acciones', 'center']] : [], [
        'Acción / Grupo',
        'Formación',
        'Modalidad',
        'Empresa formadora',
        'Empresa cliente',
        'Inicio',
        'Fin',
        'Turno',
        'Horario',
        'Aula',
        'Estado',
    ]);
@endphp

<x-tabla.tabla vacio="Todavía no hay cursos guardados." :columnas="$columnas">

    @foreach ($cursos as $curso)
        @php
            // Valores de los enums
            $turno = $curso->turno instanceof \BackedEnum ? $curso->turno->value : $curso->turno;

            $modalidad = $curso->modalidad instanceof \BackedEnum ? $curso->modalidad->value : $curso->modalidad;

            // Color de modalidad
            $colorModalidad = match (strtoupper((string) $modalidad)) {
                'PRESENCIAL' => 'bg-blue-100 text-blue-800',
                'TELEFORMACION' => 'bg-violet-100 text-violet-800',
                'MIXTA' => 'bg-amber-100 text-amber-800',
                default => 'bg-stone-100 text-slate-700',
            };

            // Color de turno
            $colorTurno =
                strtoupper((string) $turno) === 'TARDE' ? 'bg-violet-100 text-violet-800' : 'bg-blue-100 text-blue-800';

            // Estado general
            $estadoCurso = $curso->estado();

            // Finalizado o cancelado: ya no se edita, solo se consulta
            $soloConsulta = in_array(
                $estadoCurso,
                [\App\Models\Enums\EstadoCurso::Finalizado, \App\Models\Enums\EstadoCurso::Cancelado],
                true,
            );

            // Comunicaciones FUNDAE pendientes
            $pendientesFundae = $curso->relationLoaded('comunicacionesFundae')
                ? $curso->comunicacionesFundae
                : collect();

            $vencidaFundae = $pendientesFundae->contains(fn($c) => $c->fecha_limite && $c->fecha_limite->lte(today()));

            // Relaciones que impiden eliminar el curso
            $relaciones = $curso->relacionesActivas();
            $avisoBloqueo = $relaciones
                ? 'No se puede eliminar: el curso tiene relaciones activas (' . implode(', ', $relaciones) . ').'
                : null;
        @endphp

        <tr class="cursor-pointer hover:bg-stone-50" onclick="window.location='{{ route('curso.visualizar', $curso) }}'">

            {{-- ACCIONES --}}
            @if ($puedeGestionar)
                <td class="px-4 py-3 text-center whitespace-nowrap" onclick="event.stopPropagation()">
                    <div class="inline-flex items-center gap-2">
                        @if ($soloConsulta)
                            <a href="{{ route('curso.visualizar', $curso) }}"
                                title="Curso {{ mb_strtolower($estadoCurso->texto()) }}: no se puede editar"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-stone-50 focus:outline-none focus:ring-4 focus:ring-stone-200">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"
                                    class="h-3.5 w-3.5" aria-hidden="true">
                                    <path fill-rule="evenodd"
                                        d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z"
                                        clip-rule="evenodd" />
                                </svg>
                                Ver
                            </a>
                        @else
                            <x-tabla.boton-editar :href="route('curso.edit', $curso->id)" />
                        @endif
                    </div>
                </td>
            @endif

            {{-- ACCIÓN / GRUPO --}}
            <td class="px-4 py-3 font-mono text-slate-700">
                {{ $curso->codigo_accion }}/{{ $curso->codigo_grupo }}
            </td>

            {{-- FORMACIÓN --}}
            <td class="px-4 py-3 font-semibold text-slate-900">
                {{ $curso->formacion?->nombre ?? '—' }}
            </td>

              {{-- ESTADO --}}
            <td class="px-4 py-3">

                <x-interfaz.panel.etiqueta :color="$estadoCurso->color()">
                    {{ $estadoCurso->texto() }}
                </x-interfaz.panel.etiqueta>

                @if ($pendientesFundae->isNotEmpty())
                    <a
                        href="{{ route('curso.visualizar', [$curso, 'pestana' => 'fundae']) }}"
                        onclick="event.stopPropagation()"
                        class="mt-1 block text-xs font-semibold {{ $vencidaFundae ? 'text-red-700' : 'text-amber-700' }} hover:underline"
                    >
                        FUNDAE: {{ $pendientesFundae->count() }} sin comunicar
                    </a>
                @endif

            </td>
            
            {{-- EMPRESA FORMADORA --}}
            <td class="px-4 py-3 text-slate-700">
                {{ $curso->empresa?->nombre ?? '—' }}
            </td>

            {{-- EMPRESA CLIENTE --}}
            <td class="px-4 py-3 text-slate-700">
                @if ($curso->cliente_nombre)
                    {{ $curso->cliente_nombre }}
                @else
                    <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">
                        Sin clientes
                    </span>
                @endif
            </td>

            {{-- FECHA DE INICIO --}}
            <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                {{ $curso->fecha_inicio ? \Illuminate\Support\Carbon::parse($curso->fecha_inicio)->format('d/m/Y') : '—' }}
            </td>

            {{-- FECHA DE FIN --}}
            <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                {{ $curso->fecha_fin ? \Illuminate\Support\Carbon::parse($curso->fecha_fin)->format('d/m/Y') : '—' }}
            </td>

            {{-- TURNO --}}
            <td class="px-4 py-3">
                @if ($turno)
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $colorTurno }}">
                        {{ \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::lower($turno)) }}
                    </span>
                @else
                    —
                @endif
            </td>

            {{-- HORARIO --}}
            <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                @if ($curso->hora_inicio)
                    {{ substr($curso->hora_inicio, 0, 5) }}

                    {{ $curso->hora_final ? ' – ' . substr($curso->hora_final, 0, 5) : '' }}
                @else
                    —
                @endif
            </td>

            {{-- AULA --}}
            <td class="px-4 py-3 text-slate-700">
                {{ $curso->aula ?? '—' }}
            </td>
        
            {{-- MODALIDAD --}}
            <td class="px-4 py-3">
                @if ($modalidad)
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $colorModalidad }}">
                        {{ $modalidad === 'TELEFORMACION'
                            ? 'Teleformación'
                            : \Illuminate\Support\Str::ucfirst(
                                \Illuminate\Support\Str::lower($modalidad)
                            )
                        }}
                    </span>
                @else
                    —
                @endif
            </td>
          
        </tr>
    @endforeach

</x-tabla.tabla>