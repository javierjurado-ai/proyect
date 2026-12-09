@props(['href' => '#'])

<a href="{{ $href }}"
   {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-lg bg-[#DCE8DE] px-3 py-1.5 text-xs font-medium text-[#2F4A3F] transition hover:bg-[#CFE0D1] focus:outline-none focus:ring-4 focus:ring-[#B9CDBE]']) }}>
    {{ $slot->isEmpty() ? 'Editar' : $slot }}
</a>