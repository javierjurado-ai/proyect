
@props([
    'ruta',
    'roles' => null,
    'rol' => '',
    'contador' => null,
])

@php
    $visible = $roles === null || in_array(strtoupper($rol), explode(',', strtoupper($roles)), true);
    $existe = \Illuminate\Support\Facades\Route::has($ruta);
    $activo = $existe && request()->routeIs($ruta);
    // Misma familia de pantallas (p. ej. presupuesto.ver para presupuesto.indice): abre su sección sin resaltar el enlace
    $familia = ! $activo && $existe && str_contains($ruta, '.') && request()->routeIs(\Illuminate\Support\Str::before($ruta, '.') . '.*');
@endphp

@if ($visible)
    <a href="{{ $existe ? route($ruta) : '#' }}" @if ($activo) aria-current="page" @elseif ($familia) data-familia-activa @endif
        {{ $attributes->class([
            'flex items-center justify-between gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
            'bg-marca-100 font-semibold text-marca-950' => $activo,
            'text-marca-100 hover:bg-white/5 hover:text-white' => ! $activo,
        ]) }}>
        <span>{{ $slot }}</span>

        @if ($contador)
            <span data-contador class="flex h-5 min-w-5 items-center justify-center rounded-full bg-amber-400 px-1.5 text-xs font-bold text-marca-950">
                {{ $contador }}
            </span>
        @endif
    </a>
@endif
