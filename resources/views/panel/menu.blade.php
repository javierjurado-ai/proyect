@props([
    'rol' => '',
    'contadores' => [],
])

<aside id="menu"
    class="fixed inset-y-0 left-0 z-30 flex w-60 shrink-0 -translate-x-full flex-col overflow-y-auto bg-marca-800 px-4 py-5 text-white transition-transform lg:static lg:translate-x-0">

    <a href="{{ \Illuminate\Support\Facades\Route::has('inicio') ? route('inicio') : url('/') }}"
        class="mb-8 flex items-center gap-3 px-2 text-lg font-bold">
        <x-interfaz.logo class="h-9 w-9" claro />
        <span class="flex flex-col leading-none">Savia<span class="mt-1 text-[11px] font-medium text-marca-100">Formación
                bonificada</span></span>
    </a>

    <nav aria-label="Menú principal" class="flex flex-col">
        <x-interfaz.layout.menu-enlace :rol="$rol" ruta="inicio"
            icono="inicio">Inicio</x-interfaz.layout.menu-enlace>

        <x-interfaz.layout.menu-seccion titulo="Formación" :rol="$rol"
            roles="ADMINISTRADOR,COORDINADOR,COMERCIAL,SUPERADMINISTRADOR">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="curso.crearTablaCurso" icono="libro"
                roles="ADMINISTRADOR,COORDINADOR,COMERCIAL,SUPERADMINISTRADOR">Cursos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="formacion.indice" icono="libro"
                roles="ADMINISTRADOR,COORDINADOR,SUPERADMINISTRADOR">Formaciones</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="aula.indice" icono="edificio"
                roles="ADMINISTRADOR,COORDINADOR,SUPERADMINISTRADOR">Aulas</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="centro.indice" icono="edificio"
                roles="ADMINISTRADOR,COORDINADOR,SUPERADMINISTRADOR">Centros</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="alumno.indice" icono="personas"
                roles="ADMINISTRADOR,COORDINADOR,SUPERADMINISTRADOR">Alumnos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="docente.indice" icono="personas"
                roles="ADMINISTRADOR,COORDINADOR,SUPERADMINISTRADOR">Docentes</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="logistica.indice" icono="caja"
                roles="ADMINISTRADOR,COORDINADOR,SUPERADMINISTRADOR"
                :contador="$contadores['logistica'] ?? null">Logística</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="fundae.indice" icono="mensaje"
                roles="ADMINISTRADOR,COORDINADOR,SUPERADMINISTRADOR" :contador="$contadores['fundae'] ?? null">Comunicaciones
                FUNDAE</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        <x-interfaz.layout.menu-seccion titulo="Comercial" :rol="$rol"
            roles="ADMINISTRADOR,COMERCIAL,SUPERADMINISTRADOR">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="empresa.indice" icono="edificio"
                roles="ADMINISTRADOR,COMERCIAL,SUPERADMINISTRADOR">Empresas</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="presupuesto.indice" icono="dinero"
                roles="ADMINISTRADOR,COMERCIAL,SUPERADMINISTRADOR"
                :contador="$contadores['presupuestos'] ?? null">Presupuestos</x-interfaz.layout.menu-enlace>
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="credito.indice" icono="dinero"
                roles="ADMINISTRADOR,COMERCIAL,SUPERADMINISTRADOR">Créditos</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>

        <x-interfaz.layout.menu-seccion titulo="Administración" :rol="$rol"
            roles="ADMINISTRADOR,SUPERADMINISTRADOR">
            <x-interfaz.layout.menu-enlace :rol="$rol" ruta="usuario.indice" icono="ajustes"
                roles="ADMINISTRADOR,SUPERADMINISTRADOR" :contador="$contadores['usuarios'] ?? null">Usuarios y
                roles</x-interfaz.layout.menu-enlace>
        </x-interfaz.layout.menu-seccion>
    </nav>
    <div class="arbol mt-auto pt-6 shrink-0">
        <div class="estrella"></div>
        <div class="capa c1"></div>
        <div class="capa c2"></div>
        <div class="capa c3"></div>
        <div class="tronco"></div>
    </div>
</aside>
<style>
    .arbol {
    display: flex;
    flex-direction: column;
    align-items: center;
    transform: scale(.6);
    transform-origin: bottom center;
}
    .capa {
        width: 0;
        height: 0;
        border-left: 60px solid transparent;
        border-right: 60px solid transparent;
        border-bottom: 80px solid #1b8a3a;
        margin-top: -35px;
        position: relative;
        filter: drop-shadow(0 0 0 red);
        animation: luces 1.2s infinite alternate;
    }

    .c1 {
        border-bottom-width: 70px;
        margin-top: 0;
    }

    .c2 {
        border-left-width: 80px;
        border-right-width: 80px;
        animation-delay: .4s;
    }

    .c3 {
        border-left-width: 100px;
        border-right-width: 100px;
        animation-delay: .8s;
    }

    .tronco {
        width: 30px;
        height: 40px;
        background: #6b3f1d;
    }

    .estrella {
        width: 20px;
        height: 20px;
        background: gold;
        clip-path: polygon(50% 0, 61% 35%, 98% 35%, 68% 57%, 79% 91%, 50% 70%, 21% 91%, 32% 57%, 2% 35%, 39% 35%);
        animation: brillo 1s infinite alternate;
    }

    @keyframes luces {
        from {
            filter: drop-shadow(0 0 4px #ff3b3b);
        }

        to {
            filter: drop-shadow(0 0 10px #ffd700);
        }
    }

    @keyframes brillo {
        from {
            transform: scale(1);
        }

        to {
            transform: scale(1.3);
        }
    }
</style>
