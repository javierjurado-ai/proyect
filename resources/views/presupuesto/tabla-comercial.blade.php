@php
    $chip = fn (bool $activo) => $activo ? 'bg-marca-800 text-white' : 'bg-white text-slate-700 border border-stone-300 hover:bg-stone-50';
@endphp

<form method="GET" class="mb-4 flex flex-wrap items-center gap-2">
    @foreach ($pestanas as $clave => [$texto, $cuantos])
        <a href="{{ request()->fullUrlWithQuery(['estado' => $clave, 'page' => null]) }}"
           class="rounded-full px-3 py-1 text-xs font-semibold {{ $chip($filtro === $clave) }}">
            {{ $texto }} <span class="opacity-70">{{ $cuantos }}</span>
        </a>
    @endforeach
    <input type="hidden" name="estado" value="{{ $filtro }}">
    <input type="search" name="buscar" value="{{ request('buscar') }}" placeholder="Empresa o formación"
           class="ml-auto w-56 rounded-lg border border-stone-300 px-3 py-1.5 text-sm">
    <label class="flex items-center gap-1 text-xs text-slate-600">
        <input type="checkbox" name="mios" value="1" @checked(request()->boolean('mios')) onchange="this.form.submit()"> Solo míos
    </label>
</form>

<x-tabla.tabla vacio="No hay presupuestos en esta vista."
    :columnas="[['Acciones', 'center'], 'Número', 'Empresa', 'Formación', ['Alumnos', 'right'], ['Importe', 'right'], 'Validez', 'Estado']">
    @foreach ($presupuestos as $p)
        @php
            $estado = $p->estado_presupuesto;
            $caducado = $p->estaCaducado();
            $curso = $p->cursos->first();
        @endphp
        <x-tabla.fila>
            {{-- ACCIONES --}}
            <td class="px-4 py-3 text-center whitespace-nowrap">
                <div class="inline-flex items-center gap-2">
                    <a href="{{ route('presupuesto.ver', $p->id) }}" class="rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-stone-50">Ver</a>
                    @if ($puedeGestionar && $estado?->puedeEnviarse())
                        <form method="POST" action="{{ route('presupuesto.enviar', $p) }}">
                            @csrf @method('PATCH')
                            <button class="rounded-lg bg-sky-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-sky-800">Enviado</button>
                        </form>
                    @endif
                    @if ($puedeGestionar && $estado?->puedeAceptarse())
                        <form method="POST" action="{{ route('presupuesto.aceptar', $p) }}">
                            @csrf @method('PATCH')
                            <button class="rounded-lg bg-marca-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-marca-900">Aceptar</button>
                        </form>
                    @endif
                </div>
            </td>
            <td class="px-4 py-3 whitespace-nowrap">
                <a href="{{ route('presupuesto.ver', $p->id) }}" class="font-semibold text-marca-800 hover:underline">{{ $p->numero }}</a>
            </td>
            <td class="px-4 py-3 font-medium text-slate-800">
                @if ($p->empresa)
                    <a href="{{ route('empresa.visualizar', $p->empresa_id) }}" class="hover:underline">{{ $p->empresa->nombre }}</a>
                @else
                    <span class="text-xs text-slate-400">Sin empresa</span>
                @endif
            </td>
            <td class="px-4 py-3 text-slate-700">
                {{ $p->formacion?->nombre ?? '—' }}
                <span class="block text-xs text-slate-500">{{ $p->horas_totales ? (float) $p->horas_totales . ' h' : '' }} {{ $p->modalidad ? '· ' . ucfirst(strtolower($p->modalidad->value)) : '' }}</span>
            </td>
            <td class="px-4 py-3 text-right text-slate-700">{{ $p->numero_alumnos ?? '—' }}</td>
            <td class="px-4 py-3 whitespace-nowrap text-right text-slate-700">{{ $euros($p->importe_bonificado) }}</td>
            <td class="px-4 py-3 whitespace-nowrap {{ $caducado ? 'font-semibold text-red-700' : 'text-slate-700' }}">
                {{ $p->validez_hasta?->format('d/m/Y') ?? '—' }}
            </td>

            {{-- ESTADO --}}
            <td class="px-4 py-3">
                @if ($caducado)
                    <x-interfaz.panel.etiqueta color="rojo">Caducado</x-interfaz.panel.etiqueta>
                @elseif ($estado)
                    <span class="whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $estado->chip() }}">{{ $estado->texto() }}</span>
                @endif
                @if ($p->estaPagado())
                    <span class="whitespace-nowrap rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800 ml-1" title="Pagado el {{ $p->fecha_pago->format('d/m/Y') }}">Pagado</span>
                @endif
                @if ($curso)
                    <span class="mt-1 block text-xs text-slate-500">Curso {{ $curso->codigo_accion }}/{{ $curso->codigo_grupo }}</span>
                @endif
            </td>
        </x-tabla.fila>
    @endforeach
</x-tabla.tabla>

<div class="mt-4">{{ $presupuestos->links() }}</div>