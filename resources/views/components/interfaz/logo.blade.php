{{--
    Logo de Savia (una hoja).
    <x-interfaz.logo class="h-9 w-9" />        → cuadro verde con hoja blanca (fondos claros)
    <x-interfaz.logo class="h-9 w-9" claro />  → cuadro verde claro con hoja verde (menú oscuro)
--}}
@props(['claro' => false])

@php
    $fondo = $claro ? '#CFE0D1' : '#3E5A4F';
    $hoja = $claro ? '#24382F' : '#FFFFFF';
@endphp

<svg {{ $attributes->merge(['class' => 'shrink-0']) }} viewBox="0 0 64 64" role="img" aria-label="Savia">
    <rect width="64" height="64" rx="16" fill="{{ $fondo }}" />
    <path d="M18 46c0-17 12-28 30-28 0 18-11 30-30 28z" fill="{{ $hoja }}" />
    <path d="M18 46 37 27" stroke="{{ $fondo }}" stroke-width="3" stroke-linecap="round" />
</svg>
