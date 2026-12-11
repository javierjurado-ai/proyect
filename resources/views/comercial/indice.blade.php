{{-- Inicio del COMERCIAL: embudo, seguimientos, crédito por aprovechar y cobros --}}
@php
    $euros = fn ($n) => number_format((float) $n, 0, ',', '.') . ' €';
    $boton = 'inline-flex items-center rounded-lg px-4 py-2 text-sm font-semibold';
    $colores = ['PENDIENTE' => 'bg-stone-400', 'ENVIADO' => 'bg-sky-500', 'ACEPTADO' => 'bg-emerald-600', 'RECHAZADO' => 'bg-red-400'];
    $maxEmbudo = max(1, collect($embudo)->max('importe'));
    $pctObjetivo = $objetivo > 0 ? round(100 * $vendido / $objetivo) : null;
@endphp

<x-interfaz.layout.app titulo="Inicio" :rol="$rol" :usuario="$nombre" :contadores="[]">

    <x-interfaz.panel.cabecera :titulo="'Hola, ' . $primerNombre" subtitulo="Quedan {{ $diasParaFinDeAnio }} días para que caduque el crédito de {{ $anio }}">
        <x-slot:acciones>
            <a href="{{ route('comercial.agenda') }}" class="{{ $boton }} border border-stone-300 bg-white text-marca-950 hover:bg-stone-50">Agenda</a>
            <a href="{{ route('presupuesto.crearFormulario') }}" class="{{ $boton }} bg-marca-800 text-white hover:bg-marca-900">+ Nuevo presupuesto</a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-interfaz.panel.metrica titulo="Abierto (sin enviar + enviado)" :valor="$euros($embudo['PENDIENTE']['importe'] + $embudo['ENVIADO']['importe'])"
            :detalle="($embudo['PENDIENTE']['n'] + $embudo['ENVIADO']['n']) . ' presupuestos' . ($caducados ? ' · ' . $caducados . ' caducados' : '')" />
        <x-interfaz.panel.metrica titulo="Aceptado en {{ $anio }}" :valor="$euros($embudo['ACEPTADO']['importe'])" tono="ok"
            :detalle="$tasaAceptacion !== null ? $tasaAceptacion . ' % de aceptación' : 'Sin respuestas todavía'" />
        <x-interfaz.panel.metrica titulo="Crédito por aprovechar" :valor="$euros($totalCreditoLibre)" tono="aviso" detalle="caduca el 31/12" />
        <div class="rounded-xl border border-stone-200 bg-white p-5">
            <p class="text-sm text-slate-600">Mi objetivo {{ $anio }}</p>
            @if ($pctObjetivo !== null)
                <p class="mt-2 text-3xl font-bold text-marca-950">{{ $pctObjetivo }} %</p>
                <p class="mt-1 text-xs text-slate-600">{{ $euros($vendido) }} de {{ $euros($objetivo) }}</p>
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-stone-200"><div class="h-full rounded-full {{ $pctObjetivo >= 100 ? 'bg-emerald-600' : 'bg-marca-700' }}" style="width: {{ min(100, $pctObjetivo) }}%"></div></div>
            @else
                <p class="mt-2 text-3xl font-bold text-marca-950">{{ $euros($vendido) }}</p>
                <p class="mt-1 text-xs text-slate-600">aceptado · sin objetivo fijado</p>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-interfaz.panel.tarjeta titulo="Embudo de presupuestos" :enlace="route('presupuesto.indice')" textoEnlace="Ver presupuestos">
            <div class="space-y-3">
                @foreach ($embudo as $estado => $e)
                    <a href="{{ route('presupuesto.indice', ['estado' => $estado]) }}" class="block">
                        <div class="mb-1 flex justify-between text-sm">
                            <span class="font-medium text-slate-700">{{ $e['texto'] }} <span class="text-slate-400">({{ $e['n'] }})</span></span>
                            <span class="font-semibold">{{ $euros($e['importe']) }}</span>
                        </div>
                        <div class="h-3 overflow-hidden rounded-full bg-stone-100">
                            <div class="h-full rounded-full {{ $colores[$estado] }}" style="width: {{ round(100 * $e['importe'] / $maxEmbudo) }}%"></div>
                        </div>
                    </a>
                @endforeach
                <p class="text-xs text-slate-500">Aceptados y rechazados: los de {{ $anio }}. Los abiertos no incluyen los caducados.</p>
            </div>
        </x-interfaz.panel.tarjeta>

        <x-interfaz.panel.tarjeta titulo="Para hoy" :enlace="route('comercial.agenda')" textoEnlace="Agenda completa">
            <ul class="divide-y divide-stone-100 text-sm">
                @forelse ($agenda as $a)
                    <li class="flex items-center justify-between gap-2 py-2">
                        <span>
                            <span class="{{ $a->proxima_fecha->isToday() ? 'text-amber-700' : 'text-red-700' }} font-semibold">{{ $a->proxima_fecha->isToday() ? 'Hoy' : $a->proxima_fecha->format('d/m') }}</span>
                            · <a href="{{ route('empresa.visualizar', ['empresa' => $a->empresa_id, 'pestana' => 'comercial']) }}" class="font-semibold text-marca-800 hover:underline">{{ $a->empresa?->nombre }}</a>
                            · {{ $a->proxima_accion }}
                        </span>
                        <form method="POST" action="{{ route('comercial.accion.hecha', $a) }}">@csrf @method('PATCH')
                            <button class="text-xs font-semibold text-marca-800 hover:underline">Hecha</button>
                        </form>
                    </li>
                @empty
                    <li class="py-2 text-slate-500">Nada pendiente para hoy.</li>
                @endforelse
            </ul>
        </x-interfaz.panel.tarjeta>

        <x-interfaz.panel.tarjeta titulo="Presupuestos que caducan esta semana">
            <ul class="divide-y divide-stone-100 text-sm">
                @forelse ($porCaducar as $p)
                    <li class="flex items-center justify-between gap-2 py-2">
                        <a href="{{ route('presupuesto.ver', $p->id) }}" class="hover:underline"><strong>{{ $p->numero }}</strong> · {{ $p->empresa?->nombre ?? 'Sin empresa' }}</a>
                        <span class="whitespace-nowrap text-xs text-slate-600">{{ $euros($p->importe_bonificado) }} · {{ $p->validez_hasta->format('d/m') }}</span>
                    </li>
                @empty
                    <li class="py-2 text-slate-500">Ninguno caduca en los próximos 7 días.</li>
                @endforelse
            </ul>
        </x-interfaz.panel.tarjeta>

        <x-interfaz.panel.tarjeta titulo="Clientes con crédito sin usar" :enlace="route('credito.indice')" textoEnlace="Ver créditos">
            <ul class="divide-y divide-stone-100 text-sm">
                @forelse ($creditoLibre as $f)
                    <li class="flex items-center justify-between gap-2 py-2">
                        <a href="{{ route('empresa.visualizar', ['empresa' => $f['empresa']->id, 'pestana' => 'comercial']) }}" class="font-semibold text-marca-800 hover:underline">{{ $f['empresa']->nombre }}</a>
                        <span class="flex items-center gap-3 whitespace-nowrap">
                            <span class="font-semibold text-emerald-700">{{ $euros($f['libre']) }}</span>
                            <a href="{{ route('presupuesto.crearFormulario', ['empresa_id' => $f['empresa']->id]) }}" class="text-xs font-semibold text-marca-800 hover:underline">Presupuesto</a>
                        </span>
                    </li>
                @empty
                    <li class="py-2 text-slate-500">Ningún cliente tiene crédito libre registrado.</li>
                @endforelse
            </ul>
        </x-interfaz.panel.tarjeta>

        <x-interfaz.panel.tarjeta titulo="Facturado y pendiente de cobro" :enlace="route('facturacion.indice')" textoEnlace="Ver facturas" class="lg:col-span-2">
            <p class="mb-3 text-sm text-slate-500">Total facturado {{ $euros($totalFacturado) }} · pendiente de cobro <strong class="text-amber-700">{{ $euros($totalPendiente) }}</strong></p>
            <x-tabla.tabla vacio="Todavía no hay facturas emitidas." :columnas="['Cliente', ['Facturado', 'right'], ['Pendiente', 'right']]">
                @foreach ($cobros as $c)
                    <tr class="border-b border-stone-100">
                        <td class="px-4 py-2"><a href="{{ route('empresa.visualizar', ['empresa' => $c['id'], 'pestana' => 'comercial']) }}" class="hover:underline">{{ $c['nombre'] }}</a></td>
                        <td class="px-4 py-2 text-right">{{ $euros($c['facturado']) }}</td>
                        <td class="px-4 py-2 text-right font-semibold {{ $c['pendiente'] > 0 ? 'text-amber-700' : 'text-slate-500' }}">{{ $euros($c['pendiente']) }}</td>
                    </tr>
                @endforeach
            </x-tabla.tabla>
        </x-interfaz.panel.tarjeta>
    </div>

</x-interfaz.layout.app>
