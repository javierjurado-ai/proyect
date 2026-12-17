@php
    $colores = ['Atrasadas' => 'border-red-200 bg-red-50', 'Hoy' => 'border-amber-200 bg-amber-50', 'Esta semana' => 'border-stone-200 bg-white', 'Más adelante' => 'border-stone-200 bg-white'];
    $total = collect($grupos)->sum->count();
@endphp

<x-interfaz.layout.app titulo="Agenda" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="Agenda comercial" subtitulo="{{ $total }} acciones pendientes en los próximos 30 días">
        <x-slot:acciones>
            @if ($rol === 'ADMINISTRADOR' || 'SUPERADMINISTRADOR')
                <a href="{{ route('comercial.agenda', ['todos' => $todos ? 0 : 1]) }}"
                   class="rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-marca-950 hover:bg-stone-50">
                    {{ $todos ? 'Solo las mías' : 'De todos los comerciales' }}
                </a>
            @endif
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    @if (session('ok'))
        <div class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('ok') }}</div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            @foreach ($grupos as $titulo => $acciones)
                @continue($acciones->isEmpty() && in_array($titulo, ['Atrasadas', 'Más adelante'], true))
                <x-interfaz.panel.tarjeta :titulo="$titulo . ' (' . $acciones->count() . ')'">
                    @forelse ($acciones as $a)
                        <div class="mb-2 flex flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3 text-sm {{ $colores[$titulo] }}">
                            <div>
                                <p>
                                    <strong>{{ $a->proxima_fecha->format('d/m') }}</strong> ·
                                    <a href="{{ route('empresa.visualizar', ['empresa' => $a->empresa_id, 'pestana' => 'comercial']) }}" class="font-semibold text-marca-800 hover:underline">{{ $a->empresa?->nombre }}</a>
                                    · {{ $a->proxima_accion }}
                                </p>
                                <p class="text-xs text-slate-500">
                                    {{ $a->contacto ? $a->contacto->nombre . ($a->contacto->telefono ? ' · ' . $a->contacto->telefono : '') : ($a->empresa?->telefono ?? '') }}
                                    @if ($todos && $a->persona) · {{ $a->persona->nombre }} @endif
                                    · Última vez: {{ $a->resumen }}
                                </p>
                            </div>
                            <form method="POST" action="{{ route('comercial.accion.hecha', $a) }}">@csrf @method('PATCH')
                                <button class="rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-stone-50">Hecha</button>
                            </form>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">Nada pendiente.</p>
                    @endforelse
                </x-interfaz.panel.tarjeta>
            @endforeach
        </div>

        <x-interfaz.panel.tarjeta titulo="Clientes sin contacto en 90 días">
            <ul class="divide-y divide-stone-100 text-sm">
                @forelse ($olvidados as $e)
                    <li class="py-2">
                        <a href="{{ route('empresa.visualizar', ['empresa' => $e->id, 'pestana' => 'comercial']) }}" class="font-semibold text-marca-800 hover:underline">{{ $e->nombre }}</a>
                        <span class="block text-xs text-slate-500">
                            {{ $e->acciones_comerciales_max_fecha ? 'Último contacto ' . \Illuminate\Support\Carbon::parse($e->acciones_comerciales_max_fecha)->format('d/m/Y') : 'Nunca contactado' }}
                        </span>
                    </li>
                @empty
                    <li class="py-2 text-slate-500">Todos atendidos.</li>
                @endforelse
            </ul>
        </x-interfaz.panel.tarjeta>
    </div>

</x-interfaz.layout.app>
