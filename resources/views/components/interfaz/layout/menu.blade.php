@props([
    'rol' => '',
    'contadores' => [],
])

<aside id="menu"
    class="fixed inset-y-0 left-0 z-30 flex w-60 shrink-0 -translate-x-full flex-col overflow-y-auto bg-marca-950 px-4 py-5 text-white transition-transform lg:static lg:translate-x-0">

    <a href="{{ \Illuminate\Support\Facades\Route::has('inicio') ? route('inicio') : url('/view/inicio') }}"
        class="mb-8 flex items-center gap-3 px-2 text-lg font-bold">
        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-amber-400 text-marca-950">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M22 10 12 5 2 10l10 5 10-5Z" />
                <path d="M6 12v5c3 2 9 2 12 0v-5" />
            </svg>
        </span>
        {{ config('app.name') }}
    </a>

    @if (strtoupper($rol) === 'ADMINISTRADOR')
    {{-- Menú del ADMINISTRADOR: cada sección es un desplegable --}}
    <nav aria-label="Menú principal" class="flex flex-1 flex-col">
        <x-interfaz.layout.menu-enlace :rol="$rol" ruta="inicio.index">Inicio</x-interfaz.layout.menu-enlace>

        <x-interfaz.layout.menu-seccion titulo="Académico" desplegable>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="curso.crearTablaCurso">Cursos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="formacion.index">Formaciones</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="fundae.exportar">Exportar a FUNDAE</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="centro.index">Centros</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="alumno.index">Alumnos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="docente.index">Docentes</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="materialAlumnos.index">Recibís</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        <x-interfaz.layout.menu-seccion titulo="Inventario" desplegable>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="logistica.index" :contador="$contadores['logistica'] ?? null">Logística</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="pedidosLogistica.index" :contador="$contadores['pedidos'] ?? null">Pedidos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="traspaso.index" :contador="$contadores['traspasos'] ?? null">Traspasos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="incidencia.index" :contador="$contadores['incidencias'] ?? null">Incidencias</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="mantenimiento.index">Mantenimiento</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="disponibilidad.index">Disponibilidad</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="compra.index">Compras</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="almacen.index">Almacenes</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="articulo.index">Artículos</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        <x-interfaz.layout.menu-seccion titulo="Comercial" desplegable>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="empresa.index">Empresas</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="presupuesto.index" :contador="$contadores['presupuestos'] ?? null">Presupuestos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="credito.index">Créditos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="comercial.agenda">Agenda</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="comercial.objetivos">Objetivos</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        {{-- Sistema: fijo abajo del todo --}}
        <x-interfaz.layout.menu-seccion titulo="Sistema" desplegable class="mt-auto border-t border-white/10 pt-3">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="persona.index" :contador="$contadores['usuarios'] ?? null">Usuarios</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>
    </nav>
    @elseif (strtoupper($rol) === 'COORDINADOR')
    {{-- Menú del COORDINADOR: agrupado por secciones --}}
    <nav aria-label="Menú principal" class="flex flex-1 flex-col">
        <x-interfaz.layout.menu-enlace :rol="$rol" ruta="inicio.index">Inicio</x-interfaz.layout.menu-enlace>

        <x-interfaz.layout.menu-seccion titulo="Académico">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="curso.crearTablaCurso">Cursos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="formacion.index">Formaciones</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="fundae.exportar">Exportar a FUNDAE</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="centro.index">Centros</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="alumno.index">Alumnos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="docente.index">Docentes</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="materialAlumnos.index">Recibís</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        <x-interfaz.layout.menu-seccion titulo="Gestión">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="logistica.index" :contador="$contadores['logistica'] ?? null">Logística</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="empresa.index">Empresas</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="presupuesto.index" :contador="$contadores['presupuestos'] ?? null">Presupuestos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="credito.index">Créditos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="facturacion.index">Facturas</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>
    </nav>
    @elseif (strtoupper($rol) === 'LOGISTA')
    {{-- Menú del LOGISTA: agrupado por secciones --}}
    <nav aria-label="Menú principal" class="flex flex-1 flex-col">
        <x-interfaz.layout.menu-enlace :rol="$rol" ruta="inicio.index">Inicio</x-interfaz.layout.menu-enlace>

        <x-interfaz.layout.menu-seccion titulo="Operaciones">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="pedidosLogistica.index" :contador="$contadores['pedidos'] ?? null">Pedidos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="traspaso.index" :contador="$contadores['traspasos'] ?? null">Traspasos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="incidencia.index" :contador="$contadores['incidencias'] ?? null">Incidencias</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="mantenimiento.index">Mantenimiento</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="materialAlumnos.index">Recibís</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="disponibilidad.index">Disponibilidad</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="compra.index">Compras</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        <x-interfaz.layout.menu-seccion titulo="Catálogo">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="almacen.index">Almacenes</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="articulo.index">Artículos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="empresa.index">Empresas</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>
    </nav>
    @elseif (strtoupper($rol) === 'COMERCIAL')
    {{-- Menú del COMERCIAL --}}
    <nav aria-label="Menú principal" class="flex flex-1 flex-col">
        <x-interfaz.layout.menu-enlace :rol="$rol" ruta="inicio.index">Inicio</x-interfaz.layout.menu-enlace>

        <x-interfaz.layout.menu-seccion titulo="Ventas">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="comercial.agenda">Agenda</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="empresa.index">Empresas</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="presupuesto.index" :contador="$contadores['presupuestos'] ?? null">Presupuestos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="credito.index">Créditos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="curso.crearTablaCurso">Cursos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="facturacion.index">Facturas</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>
    </nav>
    @else
    {{-- Resto de roles (ALUMNO, DOCENTE…): solo Inicio --}}
    <nav aria-label="Menú principal" class="flex flex-1 flex-col">
        <x-interfaz.layout.menu-enlace :rol="$rol" ruta="inicio.index">Inicio</x-interfaz.layout.menu-enlace>
    </nav>
    @endif
</aside>