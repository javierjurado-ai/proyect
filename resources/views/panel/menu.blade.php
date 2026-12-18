@props([
    'rol' => '',
    'contadores' => [],
])

<aside id="menu"
    class="fixed inset-y-0 left-0 z-30 flex w-60 shrink-0 -translate-x-full flex-col overflow-y-auto bg-marca-800 px-4 py-5 text-white transition-transform lg:static lg:translate-x-0">

    <a href="{{ route('inicio.indice') }}" class="mb-8 flex items-center gap-3 px-2 text-lg font-bold">
        <x-interfaz.logo class="h-9 w-9" claro />
        <span class="flex flex-col leading-none">Savia<span class="mt-1 text-[11px] font-medium text-marca-100">Formación bonificada</span></span>
    </a>

    <nav aria-label="Menú principal" class="flex flex-col">
        <x-interfaz.layout.menu-enlace ruta="inicio.indice" icono="inicio">Inicio</x-interfaz.layout.menu-enlace>

        <x-interfaz.layout.menu-seccion titulo="Formación">
            <x-interfaz.layout.menu-enlace ruta="curso.crearTablaCurso" icono="libro">Cursos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace ruta="formacion.indice" icono="libro">Formaciones</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace ruta="aula.indice" icono="edificio">Aulas</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace ruta="centro.indice" icono="edificio">Centros</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace ruta="alumno.indice" icono="personas">Alumnos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace ruta="docente.indice" icono="personas">Docentes</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace ruta="logistica.indice" icono="caja" :contador="$contadores['logistica'] ?? null">Logística</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace ruta="fundae.indice" icono="mensaje" :contador="$contadores['fundae'] ?? null">Comunicaciones FUNDAE</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        <x-interfaz.layout.menu-seccion titulo="Comercial">
            <x-interfaz.layout.menu-enlace ruta="empresa.indice" icono="edificio">Empresas</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace ruta="presupuesto.indice" icono="dinero" :contador="$contadores['presupuestos'] ?? null">Presupuestos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace ruta="credito.indice" icono="dinero">Créditos</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        <x-interfaz.layout.menu-seccion titulo="Administración">
            <x-interfaz.layout.menu-enlace ruta="persona.indice" icono="ajustes" :contador="$contadores['usuarios'] ?? null">Usuarios</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace ruta="rol.indice" icono="ajustes">Roles</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace ruta="permiso.indice" icono="ajustes">Permisos</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>
    </nav>
</aside>

