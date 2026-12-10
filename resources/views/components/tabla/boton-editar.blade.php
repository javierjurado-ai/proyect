@props(['href' => '#', 'texto' => 'Editar', 'variante' => 'editar'])

@php
    // Mismo estilo apagado que el original: fondo claro, texto oscuro del mismo tono
    $colores = [
        'editar' => 'bg-[#DCE8DE] text-[#2F4A3F] hover:bg-[#CFE0D1] focus:ring-[#B9CDBE]',
        'alta'   => 'bg-[#D6EAE4] text-[#24483F] hover:bg-[#C6E0D8] focus:ring-[#A9CEC3]',
        'baja'   => 'bg-[#F3E4DC] text-[#9A4A34] hover:bg-[#ECD5C9] focus:ring-[#E2BFAE]',
    ];
@endphp

<a href="{{ $href }}"
   {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-medium transition focus:outline-none focus:ring-4 ' . ($colores[$variante] ?? $colores['editar'])]) }}>
    {{ $slot->isEmpty() ? $texto : $slot }}
</a>