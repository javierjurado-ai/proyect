@props([
    'titulo',
])

<div {{ $attributes->class(['mt-6 flex flex-col gap-1']) }}>
    <p class="mb-1 px-3 text-[11px] font-semibold uppercase tracking-wider text-marca-100/50">
        {{ $titulo }}
    </p>

    {{ $slot }}
</div>