{{-- Campana de la barra superior: avisos sin leer del usuario (tabla notifications) --}}
@php
    $avisos = auth()->user()?->unreadNotifications ?? collect();
@endphp

<details class="relative">
    <summary aria-label="Avisos"
        class="relative flex h-10 w-10 cursor-pointer list-none items-center justify-center rounded-lg text-slate-600 hover:bg-stone-100 [&::-webkit-details-marker]:hidden">
        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9" />
            <path d="M13.73 21a2 2 0 0 1-3.46 0" />
        </svg>
        @if ($avisos->isNotEmpty())
            <span
                class="absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-600 px-1 text-xs font-semibold text-white">
                {{ $avisos->count() }}
            </span>
        @endif
    </summary>

    <div class="absolute right-0 mt-2 w-80 rounded-lg border border-stone-200 bg-white shadow-lg">
        <p class="border-b border-stone-200 px-4 py-2 text-sm font-semibold text-slate-900">Avisos</p>
        @forelse ($avisos as $aviso)
            <a href="{{ $aviso->data['url'] ?? '#' }}" class="block border-b border-stone-100 px-4 py-3 last:border-0 hover:bg-stone-50">
                <p class="text-sm font-medium text-slate-900">{{ $aviso->data['titulo'] ?? 'Aviso' }}</p>
                <p class="text-xs text-slate-500">
                    {{ $aviso->data['detalle'] ?? '' }} · {{ $aviso->created_at->format('d/m/Y H:i') }}
                </p>
            </a>
        @empty
            <p class="px-4 py-3 text-sm text-slate-500">No tienes avisos pendientes.</p>
        @endforelse
    </div>
</details>
