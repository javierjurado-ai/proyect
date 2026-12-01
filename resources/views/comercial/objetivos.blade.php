@php $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €'; @endphp

<x-interfaz.layout.app titulo="Objetivos comerciales" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="Objetivos comerciales {{ $anio }}" subtitulo="Importe de presupuestos aceptados en el año por cada comercial">
        <x-slot:acciones>
            <a href="{{ route('comercial.objetivos', ['anio' => $anio - 1]) }}" class="rounded-lg border border-stone-300 bg-white px-3 py-2 text-sm font-semibold hover:bg-stone-50">← {{ $anio - 1 }}</a>
            <a href="{{ route('comercial.objetivos', ['anio' => $anio + 1]) }}" class="rounded-lg border border-stone-300 bg-white px-3 py-2 text-sm font-semibold hover:bg-stone-50">{{ $anio + 1 }} →</a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    <x-interfaz.panel.avisos />

    <x-interfaz.panel.tarjeta titulo="Comerciales">
        @if ($comerciales->isEmpty())
            <p class="text-sm text-slate-500">No hay personas con rol comercial.</p>
        @else
            <form method="POST" action="{{ route('comercial.objetivos.guardar') }}">
                @csrf
                <input type="hidden" name="anio" value="{{ $anio }}">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-stone-200 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <th class="px-3 py-2">Comercial</th>
                            <th class="px-3 py-2">Objetivo (€)</th>
                            <th class="px-3 py-2 text-right">Aceptado</th>
                            <th class="px-3 py-2">Avance</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        @foreach ($comerciales as $id => $persona)
                            @php
                                $obj = (float) ($objetivos[$id] ?? 0);
                                $hecho = (float) ($vendido[$id] ?? 0);
                                $pct = $obj > 0 ? round(100 * $hecho / $obj) : null;
                            @endphp
                            <tr>
                                <td class="px-3 py-3 font-semibold">{{ $persona }}</td>
                                <td class="px-3 py-3">
                                    <input type="number" step="100" min="0" name="importe[{{ $id }}]" value="{{ $objetivos[$id] ?? '' }}" class="w-40 rounded-lg border border-stone-300 px-3 py-1.5 text-sm">
                                </td>
                                <td class="px-3 py-3 text-right">{{ $euros($hecho) }}</td>
                                <td class="w-64 px-3 py-3">
                                    @if ($pct !== null)
                                        <div class="h-2 overflow-hidden rounded-full bg-stone-200"><div class="h-full rounded-full {{ $pct >= 100 ? 'bg-emerald-600' : 'bg-marca-700' }}" style="width: {{ min(100, $pct) }}%"></div></div>
                                        <span class="text-xs text-slate-500">{{ $pct }} %</span>
                                    @else
                                        <span class="text-xs text-slate-400">Sin objetivo</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <button class="mt-4 rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">Guardar objetivos</button>
            </form>
        @endif
    </x-interfaz.panel.tarjeta>

</x-interfaz.layout.app>
