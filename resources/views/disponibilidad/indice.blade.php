@php
    $nombreCurso = fn ($c) => $c?->formacion?->nombre ?? ($c ? 'Curso ' . $c->codigo_accion . '/' . $c->codigo_grupo : 'curso');
    $diasSemana = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];
    $anterior = $desde->copy()->subDays(28)->max(today());
    $siguiente = $desde->copy()->addDays(28);
    $conFalta = $conFalta ?? $filas->filter(fn ($f) => $f['minimo'] < 0)->count();
@endphp

<x-interfaz.layout.app titulo="Disponibilidad" :rol="$rol" :usuario="$nombre">

    <x-interfaz.panel.cabecera titulo="Disponibilidad"
        subtitulo="Material libre cada día: lo que hay en el almacén, más lo que vuelve, menos lo que reservan los pedidos pendientes" />

    <x-interfaz.panel.avisos />

    <x-interfaz.panel.tarjeta :titulo="($almacen?->nombre ?? 'Sin almacenes') . ' · ' . $desde->format('d/m') . ' al ' . $dias->last()->format('d/m/Y')">
        <form method="GET" action="{{ route('disponibilidad.indice') }}" class="mb-4 flex flex-wrap items-end gap-3 text-sm">
            <label class="text-slate-600">Almacén
                <select name="almacen_id" onchange="this.form.submit()" class="mt-1 block rounded-lg border border-slate-300 bg-white px-3 py-2">
                    @foreach ($almacenes as $a)
                        <option value="{{ $a->id }}" @selected($almacen?->id === $a->id)>{{ $a->nombre }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-slate-600">Desde
                <input type="date" name="desde" value="{{ $desde->toDateString() }}" min="{{ today()->toDateString() }}" onchange="this.form.submit()"
                    class="mt-1 block rounded-lg border border-slate-300 px-3 py-2">
            </label>
            <div class="flex gap-2">
                @if ($desde->gt(today()))
                    <a href="{{ route('disponibilidad.indice', ['almacen_id' => $almacen?->id, 'desde' => $anterior->toDateString()]) }}"
                        class="rounded-lg border border-stone-300 bg-white px-3 py-2 font-semibold text-marca-900 hover:bg-stone-50">← 4 semanas</a>
                @endif
                <a href="{{ route('disponibilidad.indice', ['almacen_id' => $almacen?->id, 'desde' => $siguiente->toDateString()]) }}"
                    class="rounded-lg border border-stone-300 bg-white px-3 py-2 font-semibold text-marca-900 hover:bg-stone-50">4 semanas →</a>
            </div>
            @if ($conFalta)
                <p class="ml-auto rounded-lg bg-red-50 px-3 py-2 font-semibold text-red-800">
                    {{ $conFalta }} {{ $conFalta === 1 ? 'artículo no llega' : 'artículos no llegan' }} para todos los pedidos de estas fechas
                </p>
            @endif
        </form>

        @if ($filas->isEmpty())
            <p class="rounded-lg border border-dashed border-slate-300 py-10 text-center text-slate-500">
                No hay material retornable en este almacén ni pedidos que lo reserven.
            </p>
        @else
            <div class="overflow-x-auto rounded-lg border border-stone-200">
                <table class="w-full border-collapse text-xs">
                    <thead>
                        <tr class="bg-stone-50">
                            <th class="sticky left-0 z-10 min-w-56 bg-stone-50 px-3 py-2 text-left font-semibold text-slate-600">Artículo</th>
                            <th class="px-2 py-2 text-right font-semibold text-slate-600" title="Disponible hoy en el almacén">Hoy</th>
                            @foreach ($dias as $d)
                                <th class="min-w-9 px-1 py-2 text-center font-semibold {{ $d->isWeekend() ? 'bg-stone-100 text-slate-400' : 'text-slate-600' }}">
                                    <span class="block text-[10px] font-normal">{{ $diasSemana[$d->dayOfWeekIso - 1] }}</span>
                                    {{ $d->day }}
                                    @if ($d->day === 1 || $loop->first)
                                        <span class="block text-[10px] font-normal">{{ $d->locale('es')->translatedFormat('M') }}</span>
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($filas as $f)
                            <tr class="border-t border-stone-200">
                                <td class="sticky left-0 z-10 bg-white px-3 py-2">
                                    <a href="{{ route('articulo.visualizar', $f['articulo']->id) }}" class="font-semibold text-marca-950 hover:underline">{{ $f['articulo']->nombre }}</a>
                                    <span class="block font-mono text-[10px] text-slate-500">{{ $f['articulo']->codigo }}</span>
                                </td>
                                <td class="px-2 py-2 text-right font-semibold">{{ $f['hoy'] }}</td>
                                @foreach ($f['celdas'] as $i => $c)
                                    @php
                                        $clase = $c['libres'] < 0 ? 'bg-red-600 text-white font-bold'
                                            : ($c['libres'] === 0 ? 'bg-amber-200 text-amber-900' : 'bg-emerald-50 text-emerald-800');
                                        $titulo = $dias[$i]->format('d/m') . ': ' . $c['libres'] . ' libres'
                                            . ($c['reservas']->isNotEmpty()
                                                ? "\nReservan: " . $c['reservas']->map(fn ($r) => $r['cantidad'] . ' para ' . $nombreCurso($r['pedido']->curso) . ' (pedido #' . $r['pedido']->id . ')')->implode("\n")
                                                : '');
                                    @endphp
                                    <td class="border-l border-white px-1 py-2 text-center {{ $clase }}" title="{{ $titulo }}">{{ $c['libres'] }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($filas instanceof \Illuminate\Contracts\Pagination\Paginator && $filas->hasPages())
                <div class="mt-4">{{ $filas->links() }}</div>
            @endif
            <p class="mt-3 flex flex-wrap gap-4 text-xs text-slate-500">
                <span><span class="inline-block h-3 w-3 rounded-sm bg-emerald-50 align-middle ring-1 ring-emerald-200"></span> Libres</span>
                <span><span class="inline-block h-3 w-3 rounded-sm bg-amber-200 align-middle"></span> Justo, no queda ninguno</span>
                <span><span class="inline-block h-3 w-3 rounded-sm bg-red-600 align-middle"></span> Faltan: hay más reservado que material</span>
                <span>Pasa el ratón por una casilla para ver qué pedidos reservan ese día. Las devoluciones atrasadas no cuentan.</span>
            </p>
        @endif
    </x-interfaz.panel.tarjeta>
</x-interfaz.layout.app>
