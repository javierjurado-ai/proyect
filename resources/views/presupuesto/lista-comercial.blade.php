{{-- Lista del COMERCIAL: todos los presupuestos con sus acciones de gestión --}}
@php
    use App\Models\Enums\EstadoPresupuesto;

    $euros        = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $estadoActivo = request('estado');

    $chipFiltro = fn (bool $activo) => $activo
        ? 'bg-marca-800 text-white'
        : 'bg-white text-slate-700 border border-stone-300 hover:bg-stone-50';
@endphp

{{-- Filtro por estado --}}
<div class="mb-4 flex flex-wrap items-center gap-2">
    <a href="{{ request()->fullUrlWithQuery(['estado' => null, 'page' => null]) }}"
       class="rounded-full px-3 py-1 text-xs font-semibold {{ $chipFiltro(! $estadoActivo) }}">
        Todos
    </a>
    @foreach (EstadoPresupuesto::cases() as $caso)
        <a href="{{ request()->fullUrlWithQuery(['estado' => $caso->value, 'page' => null]) }}"
           class="rounded-full px-3 py-1 text-xs font-semibold {{ $chipFiltro($estadoActivo === $caso->value) }}">
            {{ $caso->texto() }}
        </a>
    @endforeach
</div>

@if (session('error'))
    <div class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
@endif

@if ($presupuestos->isEmpty())
    <p class="py-6 text-center text-sm text-slate-500">
        {{ $estadoActivo ? 'No hay presupuestos en este estado.' : 'Todavía no hay presupuestos.' }}
    </p>
@else
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead>
                <tr class="border-b border-stone-200 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <th class="px-3 py-2">Formación</th>
                    <th class="px-3 py-2">Personas</th>
                    <th class="px-3 py-2 text-right">Alumnos</th>
                    <th class="px-3 py-2 text-right">Horas</th>
                    <th class="px-3 py-2">Bonificado</th>
                    <th class="px-3 py-2 text-right">Importe</th>
                    <th class="px-3 py-2">Estado</th>
                    <th class="px-3 py-2 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
                @foreach ($presupuestos as $p)
                    @php $estado = $p->estado_presupuesto; @endphp
                    <tr class="align-middle hover:bg-stone-50">
                        <td class="px-3 py-3">
                            <p class="font-semibold text-slate-900">{{ $p->formacion?->nombre ?? 'Sin formación' }}</p>
                            <p class="text-xs text-slate-500">Presupuesto #{{ $p->id }}</p>
                        </td>

                        <td class="px-3 py-3 text-slate-700">
                            @forelse ($p->personas as $persona)
                                <span class="block text-xs">{{ trim($persona->nombre . ' ' . $persona->primer_apellido) }}</span>
                            @empty
                                <span class="text-xs text-slate-400">Sin asignar</span>
                            @endforelse
                        </td>

                        <td class="px-3 py-3 text-right text-slate-700">{{ $p->numero_alumnos ?? '—' }}</td>
                        <td class="px-3 py-3 text-right text-slate-700">{{ $p->horas_totales ? $p->horas_totales . ' h' : '—' }}</td>
                        <td class="px-3 py-3 whitespace-nowrap text-slate-700">{{ $p->fecha_bonificado?->format('d/m/Y') ?? '—' }}</td>
                        <td class="px-3 py-3 whitespace-nowrap text-right font-bold text-emerald-700">{{ $euros($p->importe_bonificado) }}</td>

                        <td class="px-3 py-3">
                            @if ($estado)
                                <span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold {{ $estado->chip() }}">
                                    {{ $estado->texto() }}
                                </span>
                @if ($p->estaPagado())
                    <span class="whitespace-nowrap rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800 ml-1" title="Pagado el {{ $p->fecha_pago->format('d/m/Y') }}">Pagado</span>
                @endif
                            @else
                                <span class="text-xs text-slate-400">Sin estado</span>
                            @endif
                        </td>

                        <td class="px-3 py-3">
                            <div class="flex justify-end gap-2">
                                @if ($estado?->puedeAceptarse())
                                    <form method="POST" action="{{ route('presupuesto.aceptar', $p) }}">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="rounded-lg bg-marca-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-marca-900">
                                            Aceptar
                                        </button>
                                    </form>
                                @endif

                                @if ($p->puedePagarse())
                                    <form method="POST" action="{{ route('presupuesto.pagar', $p) }}"
                                          onsubmit="return confirm('¿Marcar este presupuesto como pagado? Se descontarán {{ $euros($p->importe_bonificado) }} del crédito de la empresa.')">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800">
                                            Pagar
                                        </button>
                                    </form>
                                @endif

                                @if ($estado?->puedeCancelarse())
                                    <form method="POST" action="{{ route('presupuesto.cancelar', $p) }}"
                                          onsubmit="return confirm('{{ $p->estaPagado() ? '¿Cancelar este presupuesto? Ya está pagado: se devolverá el importe al crédito de la empresa.' : '¿Cancelar este presupuesto?' }}')">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-stone-50">
                                            Cancelar
                                        </button>
                                    </form>
                                @endif

                                @if (! $estado?->puedeAceptarse() && ! $p->puedePagarse() && ! $estado?->puedeCancelarse())
                                    <span class="text-xs text-slate-400">—</span>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif