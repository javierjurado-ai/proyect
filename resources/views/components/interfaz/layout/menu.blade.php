@props([
    'rol' => '',
    'contadores' => [],
])

<aside id="menu"
    class="menu-scroll fixed inset-y-0 left-0 z-30 flex w-60 shrink-0 -translate-x-full flex-col overflow-y-auto bg-marca-800 px-4 py-5 text-white transition-transform lg:sticky lg:top-0 lg:h-screen lg:translate-x-0">

    <a href="{{ \Illuminate\Support\Facades\Route::has('inicio') ? route('inicio') : url('/view/inicio') }}"
        class="mb-8 flex items-center gap-3 px-2 text-lg font-bold">
        <x-interfaz.logo class="h-9 w-9" claro />
        <span class="flex flex-col leading-none">Savia<span class="mt-1 text-[11px] font-medium text-marca-100">Formación bonificada</span></span>
    </a>

    @if (strtoupper($rol) === 'ADMINISTRADOR')
    {{-- Menú del ADMINISTRADOR: cada sección es un desplegable --}}
    <nav aria-label="Menú principal" class="flex flex-1 flex-col">
        <x-interfaz.layout.menu-enlace :rol="$rol" ruta="inicio.index">Inicio</x-interfaz.layout.menu-enlace>

        <x-interfaz.layout.menu-seccion titulo="Académico" desplegable>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="curso.crearTablaCurso">Cursos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="formacion.index">Formaciones</x-interfaz.layout.menu-enlace>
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
        <x-interfaz.layout.menu-seccion titulo="Sistema" desplegable >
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