{{-- Buscador desplegable que filtra en tiempo real --}}
@props([
    'name',
    'label' => null,
    'options' => [],
    'value' => '',
    'placeholder' => 'Escribe o selecciona...',
    'textoTodos' => '-- Todos --',
])

@php
    $uid = 'buscador_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $name);
@endphp

<div class="relative w-full" id="{{ $uid }}_container">
    @if ($label)
        <label for="{{ $uid }}_input" class="mb-1 block text-xs font-medium text-slate-700">
            {{ $label }}
        </label>
    @endif

    <div class="relative">
        <input
            id="{{ $uid }}_input"
            name="{{ $name }}"
            type="text"
            value="{{ old($name, $value) }}"
            placeholder="{{ $placeholder }}"
            autocomplete="off"
            {{ $attributes->merge([
                'class' => 'w-full rounded-lg border border-stone-300 bg-white px-2.5 py-1.5 pr-8 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700',
            ]) }}
        >

        <button
            type="button"
            id="{{ $uid }}_btn"
            tabindice="-1"
            class="absolute inset-y-0 right-0 flex items-center pr-2.5 text-slate-400 hover:text-slate-600"
        >
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
            </svg>
        </button>
    </div>

    <ul
        id="{{ $uid }}_dropdown"
        class="absolute z-50 mt-1 hidden max-h-60 w-full overflow-auto rounded-lg border border-stone-200 bg-white py-1 text-sm shadow-lg"
    >
        <li data-valor="" class="cursor-pointer px-3 py-2 italic text-stone-400 hover:bg-stone-50 opcion-item">
            {{ $textoTodos }}
        </li>

        @foreach ($options as $opcion)
            <li
                data-valor="{{ $opcion }}"
                class="cursor-pointer px-3 py-2 text-stone-700 hover:bg-marca-800 hover:text-white opcion-item"
            >
                {{ $opcion }}
            </li>
        @endforeach

        <li id="{{ $uid }}_vacio" class="hidden px-3 py-2 italic text-stone-400">
            No se encontraron coincidencias
        </li>
    </ul>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const container = document.getElementById('{{ $uid }}_container');
        const input     = document.getElementById('{{ $uid }}_input');
        const dropdown  = document.getElementById('{{ $uid }}_dropdown');
        const btnToggle = document.getElementById('{{ $uid }}_btn');
        const items     = dropdown.querySelectorAll('.opcion-item');
        const sinCoinc  = document.getElementById('{{ $uid }}_vacio');

        if (!container || !input || !dropdown) return;

        // Quita tildes y pasa a minúsculas: "Técnico" → "tecnico"
        const normalizar = (t) => (t ?? '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .trim();

        const abrir  = () => dropdown.classList.remove('hidden');
        const cerrar = () => dropdown.classList.add('hidden');

        const filtrar = () => {
            const texto = normalizar(input.value);
            let visibles = 0;

            items.forEach(item => {
                const valor = item.getAttribute('data-valor');

                // "-- Todos --": solo se muestra si no hay texto escrito
                if (valor === '') {
                    item.classList.toggle('hidden', texto !== '');
                    return;
                }

                const coincide = normalizar(valor).includes(texto);
                item.classList.toggle('hidden', !coincide);
                if (coincide) visibles++;
            });

            // Mensaje de "sin coincidencias" solo si hay texto y nada coincide
            sinCoinc.classList.toggle('hidden', texto === '' || visibles > 0);
        };

        input.addEventListener('focus', () => { filtrar(); abrir(); });

        btnToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            if (dropdown.classList.contains('hidden')) {
                filtrar();
                abrir();
                input.focus();
            } else {
                cerrar();
            }
        });

        input.addEventListener('input', () => { filtrar(); abrir(); });

        dropdown.addEventListener('click', (e) => {
            const li = e.target.closest('li');
            if (!li || li.id === '{{ $uid }}_vacio') return;

            input.value = li.getAttribute('data-valor') ?? '';
            input.dispatchEvent(new Event('change', { bubbles: true })); // avisa al formulario
            cerrar();
        });

        document.addEventListener('click', (e) => {
            if (!container.contains(e.target)) cerrar();
        });
    });
</script>