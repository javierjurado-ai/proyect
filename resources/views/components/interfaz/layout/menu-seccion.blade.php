@props([
    'titulo',
    // true: la sección se abre y se cierra (menú del administrador)
    'desplegable' => false,
])

@php
    $contenido = (string) $slot;
    // Abierta si contiene la página actual
    $activa = str_contains($contenido, 'aria-current="page"') || str_contains($contenido, 'data-familia-activa');
    // Hay algún contador pendiente dentro (se marca en la cabecera cuando está cerrada)
    $pendiente = str_contains($contenido, 'data-contador');
    $clave = 'menu-' . \Illuminate\Support\Str::slug($titulo);
@endphp

@if ($desplegable)
    <details data-menu-seccion="{{ $clave }}" @if ($activa) open data-activa @endif
        {{ $attributes->class(['group mt-2']) }}>
        <summary
            class="flex cursor-pointer list-none items-center justify-between gap-2 rounded-lg px-3 py-2 text-[11px] font-semibold uppercase tracking-wider select-none hover:bg-white/5 [&::-webkit-details-marker]:hidden {{ $activa ? 'text-white' : 'text-marca-100/60 hover:text-white' }}">
            <span class="flex items-center gap-2">
                {{ $titulo }}
                @if ($pendiente)
                    <span class="h-2 w-2 rounded-full bg-amber-400 group-open:hidden" aria-label="Tiene avisos"></span>
                @endif
            </span>
            <svg class="h-4 w-4 shrink-0 transition-transform group-open:rotate-180" viewBox="0 0 24 24" fill="none"
                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m6 9 6 6 6-6" />
            </svg>
        </summary>

        <div class="mt-1 flex flex-col gap-1 border-l border-white/10 pl-2 ml-3">
            {!! $contenido !!}
        </div>
    </details>
@else
    <div {{ $attributes->class(['mt-6 flex flex-col gap-1']) }}>
        <p class="mb-1 px-3 text-[11px] font-semibold uppercase tracking-wider text-marca-100/50">
            {{ $titulo }}
        </p>

        {!! $contenido !!}
    </div>
@endif

@once
    <script>
        // Recuerda qué secciones del menú se dejaron abiertas o cerradas (la de la página actual siempre abierta)
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('details[data-menu-seccion]').forEach(d => {
                const clave = d.dataset.menuSeccion;
                try {
                    const guardado = localStorage.getItem(clave);
                    if (!d.hasAttribute('data-activa') && guardado !== null) d.open = guardado === '1';
                } catch (e) {}
                d.addEventListener('toggle', () => {
                    try { localStorage.setItem(clave, d.open ? '1' : '0'); } catch (e) {}
                });
            });
        });
    </script>
@endonce
