@props([
    'rol' => '',
    'contadores' => [],
])

<aside id="menu"
    class="fixed inset-y-0 left-0 z-30 flex w-60 shrink-0 -translate-x-full flex-col overflow-y-auto bg-marca-800 px-4 py-5 text-white transition-transform lg:static lg:translate-x-0">

    <a href="{{ \Illuminate\Support\Facades\Route::has('inicio') ? route('inicio') : url('/') }}"
        class="mb-8 flex items-center gap-3 px-2 text-lg font-bold">
        <x-interfaz.logo class="h-9 w-9" claro />
        <span class="flex flex-col leading-none">Savia<span class="mt-1 text-[11px] font-medium text-marca-100">Formación bonificada</span></span>
    </a>

    <nav aria-label="Menú principal" class="flex flex-col">
        <x-interfaz.layout.menu-enlace :rol="$rol" ruta="inicio" icono="inicio">Inicio</x-interfaz.layout.menu-enlace>

        <x-interfaz.layout.menu-seccion titulo="Formación" :rol="$rol" roles="ADMINISTRADOR,COORDINADOR,COMERCIAL">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="curso.crearTablaCurso" icono="libro" roles="ADMINISTRADOR,COORDINADOR,COMERCIAL">Cursos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="formacion.index" icono="libro" roles="ADMINISTRADOR,COORDINADOR">Formaciones</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="aula.index" icono="edificio" roles="ADMINISTRADOR,COORDINADOR">Aulas</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="centro.index" icono="edificio" roles="ADMINISTRADOR,COORDINADOR">Centros</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="alumno.index" icono="personas" roles="ADMINISTRADOR,COORDINADOR">Alumnos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="docente.index" icono="personas" roles="ADMINISTRADOR,COORDINADOR">Docentes</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="logistica.index" icono="caja" roles="ADMINISTRADOR,COORDINADOR" :contador="$contadores['logistica'] ?? null">Logística</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="fundae.index" icono="mensaje" roles="ADMINISTRADOR,COORDINADOR" :contador="$contadores['fundae'] ?? null">Comunicaciones FUNDAE</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        <x-interfaz.layout.menu-seccion titulo="Comercial" :rol="$rol" roles="ADMINISTRADOR,COMERCIAL">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="empresa.index" icono="edificio" roles="ADMINISTRADOR,COMERCIAL">Empresas</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="presupuesto.index" icono="dinero" roles="ADMINISTRADOR,COMERCIAL" :contador="$contadores['presupuestos'] ?? null">Presupuestos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="credito.index" icono="dinero" roles="ADMINISTRADOR,COMERCIAL">Créditos</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        <x-interfaz.layout.menu-seccion titulo="Administración" :rol="$rol" roles="ADMINISTRADOR">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="usuario.index" icono="ajustes" roles="ADMINISTRADOR" :contador="$contadores['usuarios'] ?? null">Usuarios y roles</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>
    </nav>
</aside>