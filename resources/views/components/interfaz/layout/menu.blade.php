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

    @if (in_array(strtoupper($rol), ['ADMINISTRADOR', 'SUPERADMINISTRADOR'], true))
    {{-- Menú del ADMINISTRADOR: cada sección es un desplegable --}}
    <nav aria-label="Menú principal" class="flex flex-1 flex-col">
        <x-interfaz.layout.menu-enlace :rol="$rol" ruta="inicio.indice">Inicio</x-interfaz.layout.menu-enlace>

        <x-interfaz.layout.menu-seccion titulo="Académico" desplegable>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="curso.crearTablaCurso">Cursos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="formacion.indice">Formaciones</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="centro.indice">Centros</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="alumno.indice">Alumnos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="docente.indice">Docentes</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="materialAlumnos.indice">Recibís</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        <x-interfaz.layout.menu-seccion titulo="Inventario" desplegable>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="logistica.indice" :contador="$contadores['logistica'] ?? null">Logística</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="pedidosLogistica.indice" :contador="$contadores['pedidos'] ?? null">Pedidos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="traspaso.indice" :contador="$contadores['traspasos'] ?? null">Traspasos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="incidencia.indice" :contador="$contadores['incidencias'] ?? null">Incidencias</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="mantenimiento.indice">Mantenimiento</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="disponibilidad.indice">Disponibilidad</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="compra.indice">Compras</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="almacen.indice">Almacenes</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="articulo.indice">Artículos</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        <x-interfaz.layout.menu-seccion titulo="Comercial" desplegable>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="empresa.indice">Empresas</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="presupuesto.indice" :contador="$contadores['presupuestos'] ?? null">Presupuestos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="credito.indice">Créditos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="comercial.agenda">Agenda</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="comercial.objetivos">Objetivos</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        {{-- Sistema: fijo abajo del todo --}}
        <x-interfaz.layout.menu-seccion titulo="Sistema" desplegable >
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="persona.indice" :contador="$contadores['usuarios'] ?? null">Usuarios</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="rol.indice" >Roles</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="permiso.indice" >Permisos</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>
    </nav>
    @elseif (strtoupper($rol) === 'COORDINADOR')
    {{-- Menú del COORDINADOR: agrupado por secciones --}}
    <nav aria-label="Menú principal" class="flex flex-1 flex-col">
        <x-interfaz.layout.menu-enlace :rol="$rol" ruta="inicio.indice">Inicio</x-interfaz.layout.menu-enlace>

        <x-interfaz.layout.menu-seccion titulo="Académico">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="curso.crearTablaCurso">Cursos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="formacion.indice">Formaciones</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="centro.indice">Centros</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="alumno.indice">Alumnos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="docente.indice">Docentes</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="materialAlumnos.indice">Recibís</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        <x-interfaz.layout.menu-seccion titulo="Gestión">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="logistica.indice" :contador="$contadores['logistica'] ?? null">Logística</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="empresa.indice">Empresas</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="presupuesto.indice" :contador="$contadores['presupuestos'] ?? null">Presupuestos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="credito.indice">Créditos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="facturacion.indice">Facturas</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>
    </nav>
    @elseif (strtoupper($rol) === 'LOGISTA')
    {{-- Menú del LOGISTA: agrupado por secciones --}}
    <nav aria-label="Menú principal" class="flex flex-1 flex-col">
        <x-interfaz.layout.menu-enlace :rol="$rol" ruta="inicio.indice">Inicio</x-interfaz.layout.menu-enlace>

        <x-interfaz.layout.menu-seccion titulo="Operaciones">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="pedidosLogistica.indice" :contador="$contadores['pedidos'] ?? null">Pedidos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="traspaso.indice" :contador="$contadores['traspasos'] ?? null">Traspasos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="incidencia.indice" :contador="$contadores['incidencias'] ?? null">Incidencias</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="mantenimiento.indice">Mantenimiento</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="materialAlumnos.indice">Recibís</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="disponibilidad.indice">Disponibilidad</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="compra.indice">Compras</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        <x-interfaz.layout.menu-seccion titulo="Catálogo">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="almacen.indice">Almacenes</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="articulo.indice">Artículos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="empresa.indice">Empresas</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>
    </nav>
    @elseif (strtoupper($rol) === 'COMERCIAL')
    {{-- Menú del COMERCIAL --}}
    <nav aria-label="Menú principal" class="flex flex-1 flex-col">
        <x-interfaz.layout.menu-enlace :rol="$rol" ruta="inicio.indice">Inicio</x-interfaz.layout.menu-enlace>

        <x-interfaz.layout.menu-seccion titulo="Ventas">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="comercial.agenda">Agenda</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="empresa.indice">Empresas</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="presupuesto.indice" :contador="$contadores['presupuestos'] ?? null">Presupuestos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="credito.indice">Créditos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="curso.crearTablaCurso">Cursos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="facturacion.indice">Facturas</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>
    </nav>
    @else
    {{-- Resto de roles (ALUMNO, DOCENTE…): solo Inicio --}}
    <nav aria-label="Menú principal" class="flex flex-1 flex-col">
        <x-interfaz.layout.menu-enlace :rol="$rol" ruta="inicio.indice">Inicio</x-interfaz.layout.menu-enlace>
    </nav>
    @endif
</aside>