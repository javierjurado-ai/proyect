@php
    $euros = fn($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $titulo = $esCoordinador ? 'Mis presupuestos' : 'Presupuestos';
@endphp

<x-interfaz.layout.app titulo="Presupuestos" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera :titulo="$titulo"
        subtitulo="{{ $pestanas['abiertos'][1] }} abiertos por {{ $euros($importeAbierto) }}">
        <x-slot:acciones>
            @if ($esCoordinador)
                <a href="{{ route('presupuesto.create') }}"
                    class="inline-flex items-center rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">
                    Nuevo presupuesto
                </a>
            @endif
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    @if (session('ok'))
        <div class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('ok') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif

    @if ($esCoordinador)
        @include('presupuesto.tabla')
    @else
        @include('presupuesto.tabla-comercial')
    @endif

</x-interfaz.layout.app>
