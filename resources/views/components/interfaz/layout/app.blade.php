@props([
    'titulo' => 'Inicio',
    'rol' => null,
    'usuario' => '',
    'contadores' => [],
])

@php
    // Acepta el enum TipoRol o un texto
    $rol = $rol instanceof \BackedEnum ? $rol->value : strtoupper((string) $rol);
@endphp

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <title>{{ $titulo }} · Savia</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap"
        rel="stylesheet">

    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    {{-- Colores de la marca: bg-marca-950, text-marca-900, etc. --}}
    <style type="text/tailwindcss">
        @theme {
            --font-sans: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif;
            --color-marca-50: #F1F5EF;
            --color-marca-100: #CFE0D1;
            --color-marca-700: #557A69;
            --color-marca-800: #3E5A4F;
            --color-marca-900: #314A40;
            --color-marca-950: #24382F;
        }
    </style>

    <style>
        {{-- Scrollbar estilizada para el menú lateral --}}
        .menu-scroll {
            scrollbar-width: thin;
            scrollbar-color: rgba(207, 227, 228, 0.28) transparent;
        }

        .menu-scroll::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .menu-scroll::-webkit-scrollbar-track {
            background: transparent;
        }

        .menu-scroll::-webkit-scrollbar-thumb {
            background-color: rgba(207, 227, 228, 0.28);
            border-radius: 9999px;
        }

        .menu-scroll::-webkit-scrollbar-thumb:hover {
            background-color: rgba(207, 227, 228, 0.48);
        }

        {{-- Filas de tabla que se pueden pulsar (ver el script del final) --}}
        tbody tr.fila-enlace { cursor: pointer; }
        tbody tr.fila-enlace:hover { background-color: rgb(250 250 249); }
    </style>
</head>

<body class="bg-[#F6F4EE] font-sans text-slate-800 antialiased">
    <div class="flex min-h-screen">
        <x-interfaz.layout.menu :rol="$rol" :contadores="$contadores" />

        {{-- Fondo oscuro detrás del menú en móvil --}}
        <div id="fondo-menu" class="fixed inset-0 z-20 hidden bg-black/40 lg:hidden"></div>

        <div class="flex min-w-0 flex-1 flex-col">
            <x-interfaz.layout.barra-superior :usuario="$usuario" :rol="$rol" />

            <main class="flex-1 px-4 py-8 sm:px-6 lg:px-8">
                {{ $slot }}
            </main>
        </div>
    </div>

    {{-- Abrir y cerrar el menú en móvil --}}
    <script>
        const menu = document.getElementById('menu');
        const fondo = document.getElementById('fondo-menu');
        const botonMenu = document.getElementById('abrir-menu');

        function alternarMenu() {
            const abierto = menu.classList.toggle('-translate-x-full') === false;
            fondo.classList.toggle('hidden', !abierto);
            botonMenu.setAttribute('aria-expanded', abierto);
        }

        botonMenu.addEventListener('click', alternarMenu);
        fondo.addEventListener('click', alternarMenu);
    </script>

    {{--
        Filas que se pueden pulsar en todas las tablas: al pulsar una celda se abre el detalle de esa fila,
        es decir, el primer enlace de la fila que no sea un botón (normalmente el nombre). Si solo tiene
        «Editar», se abre la edición. No se activa:
          · al pulsar un enlace, botón, campo o formulario de la fila (hacen lo suyo);
          · en filas con campos para rellenar (asistencia, recuentos…), para no perder lo escrito;
          · en filas con data-href u onclick propio (cada vista ya las gestiona);
          · en Facturas y Compras (las lleva otra persona del equipo).
    --}}
    <script>
        (() => {
            if (/^\/(view\/facturas|view\/compras|factura)/.test(location.pathname)) return;

            const esBoton = a => a.matches('[download], [target="_blank"], [href^="mailto:"], [href^="tel:"], [href="#"]')
                || /\bbg-amber-500\b/.test(a.className) || a.closest('form');

            // Enlace de detalle de una fila (o null si no se puede pulsar)
            const enlaceDe = fila => {
                // La vista ya gestiona la fila (data-href u onclick propio)
                if (fila.dataset.href || fila.hasAttribute('onclick')) return null;
                // Campos para rellenar que forman parte de un formulario más grande que la fila
                // (asistencia, recuentos…): se deja quieta para no perder lo escrito
                const rellenar = [...fila.querySelectorAll('input:not([type=hidden]), select, textarea')]
                    .some(c => !c.form || !fila.contains(c.form));
                if (rellenar) return null;
                const enlaces = [...fila.querySelectorAll('a[href]')]
                    .filter(a => !a.matches('[download], [target="_blank"], [href^="mailto:"], [href^="tel:"], [href="#"]'));
                return enlaces.find(a => !esBoton(a)) ?? enlaces[0] ?? null;
            };

            const marcar = () => document.querySelectorAll('main tbody tr:not(.fila-enlace)').forEach(fila => {
                if (enlaceDe(fila)) fila.classList.add('fila-enlace');
            });
            marcar();
            // Los listados que se recargan al filtrar (sin recargar la página)
            new MutationObserver(marcar).observe(document.querySelector('main'), { childList: true, subtree: true });

            document.addEventListener('click', e => {
                const fila = e.target.closest('main tbody tr.fila-enlace');
                if (!fila || e.target.closest('a, button, input, select, textarea, label, form, summary, details')) return;
                if (window.getSelection().toString()) return;   // estaba seleccionando texto
                const enlace = enlaceDe(fila);
                if (!enlace) return;
                if (e.ctrlKey || e.metaKey) window.open(enlace.href, '_blank'); else location.href = enlace.href;
            });
        })();
    </script>
    @stack('scripts')
</body>

</html>