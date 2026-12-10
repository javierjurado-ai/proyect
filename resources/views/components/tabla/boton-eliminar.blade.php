@props([
    'action',
    'texto'   => 'Eliminar',
    'mensaje' => '¿Estás seguro de que deseas eliminar este registro?',
    'bloqueo' => null,
])

@if ($bloqueo)
    <button type="button" onclick="alert(@js($bloqueo))"
        {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-lg bg-[#F6E1DF] px-3 py-1.5 text-xs font-medium text-[#A8433B] opacity-60 cursor-not-allowed']) }}>
        {{ $slot->isEmpty() ? $texto : $slot }}
    </button>
@else
    <form action="{{ $action }}" method="POST" class="inline" onsubmit="return confirm(@js($mensaje));">
        @csrf
        @method('DELETE')
        <button type="submit"
            {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-lg bg-[#F6E1DF] px-3 py-1.5 text-xs font-medium text-[#A8433B] transition hover:bg-[#F0D2CF] focus:outline-none focus:ring-4 focus:ring-[#EBC3BF]']) }}>
            {{ $slot->isEmpty() ? $texto : $slot }}
        </button>
    </form>
@endif