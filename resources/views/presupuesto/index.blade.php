@php
    $total = method_exists($presupuestos, 'total') ? $presupuestos->total() : $presupuestos->count();

    $titulo = match (true) {
        $esComercial   => 'Presupuestos a gestionar',
        $esCoordinador => 'Mis presupuestos',
        default        => 'Presupuestos',
    };
@endphp

<x-interfaz.layout.app titulo="Presupuestos" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera :titulo="$titulo" subtitulo="{{ $total }} registrados">
        <x-slot:acciones>
            {{-- El comercial solo gestiona, no crea --}}
            @unless ($esComercial)
                <a href="{{ route('presupuesto.create') }}"
                   class="inline-flex items-center rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">
                    Nuevo presupuesto
                </a>
            @endunless
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    @if (session('ok'))
        <div class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('ok') }}</div>
    @endif

    <x-interfaz.panel.tarjeta titulo="Listado de presupuestos">
        @if ($esComercial)
            @include('presupuesto.lista-comercial')
        @else
            @include('presupuesto.tabla')
        @endif

        @if (method_exists($presupuestos, 'links'))
            <div class="mt-4">{{ $presupuestos->links() }}</div>
        @endif
    </x-interfaz.panel.tarjeta>

</x-interfaz.layout.app>