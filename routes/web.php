<?php

use App\Events\EnviarMensaje;
use Illuminate\Support\Facades\Route;
use App\Models\PeticionesLogistica;
use App\Http\Controllers\AlumnoController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DocenteController;
use App\Http\Controllers\CentroController;
use App\Http\Controllers\ComunicacionFundaeController;
use App\Http\Controllers\CursoController;
use App\Http\Controllers\EmpresaController;
use App\Http\Controllers\FormacionController;
use App\Http\Controllers\PersonaController;
use App\Http\Controllers\CreditoFormativoController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\PresupuestoController;
use App\Http\Controllers\PeticionesLogisticaController;
use App\Http\Controllers\AlbaranController;
use App\Http\Controllers\IncidenciaController;
use App\Http\Controllers\DisponibilidadController;
use App\Http\Controllers\InventarioController;
use App\Http\Controllers\MantenimientoController;
use App\Http\Controllers\MaterialAlumnosController;
use App\Http\Controllers\FacturacionController;
use App\Http\Controllers\AlmacenController;
use App\Http\Controllers\ArticuloController;
use App\Http\Controllers\ComercialController;
use App\Http\Controllers\CursoCoordinacionController;
use App\Http\Controllers\CursoEmpresaController;
use App\Http\Controllers\MovimientoAlmacenController;
use App\Http\Controllers\FacturaController;
use App\Http\Controllers\FacturaEmpresaProveedoraController;
use App\Http\Controllers\FundaeExportacionController;
use App\Http\Controllers\MensajeController;
use App\Http\Controllers\PermisoController;
use App\Http\Controllers\RolController;
use App\Http\Middleware\DesactivarDebugbarAdmin;
use App\Models\PeticionMensajes;
use App\Models\PeticionTicket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Rutas públicas (solo para quien NO ha iniciado sesión)
|--------------------------------------------------------------------------
*/

Route::middleware('guest', DesactivarDebugbarAdmin::class)->group(function () {
    Route::get('/persona/iniciarSesion', [AuthController::class, 'mostrarInicioSesion'])->name('login');
    Route::post('/persona/iniciarSesion', [AuthController::class, 'iniciarSesion'])->middleware('throttle:5,1');
});


/*
|--------------------------------------------------------------------------
| Rutas protegidas (si no hay sesión, redirige a la ruta "login")
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'activo', DesactivarDebugbarAdmin::class])->group(function () {
    // La vista chat.blade.php no está en el repositorio: si no existe, vuelve al inicio en vez de dar error
    Route::get('/chat', fn() => view()->exists('chat') ? view('chat') : redirect()->route('inicio.indice'))
        ->middleware('auth')->name('chat');

    Route::post('/mensajes', function (Request $request) {
        $datos = $request->validate(['mensaje' => 'required|string|max:500']);

        $peticion = PeticionMensajes::create([
            'mensaje'      => $datos['mensaje'],
            'fecha_creada' => now()->toDateString(),
            'hora_creada'  => now()->toTimeString(),
            'persona_id'   => $request->user()->persona_id,
        ]);

        EnviarMensaje::dispatch($peticion);

        return response()->noContent();
    })->middleware('auth')->name('mensajes');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // La portada lleva al inicio de cada rol
    Route::get('/', fn() => redirect()->route('inicio.indice'));

    // Inicio: cada rol ve el suyo
    Route::get('/view/inicio', [InicioController::class, 'mostrarPaginaInicio'])->name('inicio.indice');

    Route::get('/cursos/{curso}/tickets/{ticket?}', [MensajeController::class, 'visualizarTicket'])
        ->name('ticket.indice');

    Route::post('/cursos/{curso}/tickets/{ticket}/mensajes', [MensajeController::class, 'enviarMensaje'])
        ->name('ticket.mensajes.store');
    Broadcast::channel('ticket.{ticket}', function ($user, PeticionTicket $ticket) {
        return true; // Cambia esto por tu regla real: quién puede ver este ticket
    });
    /*
    |----------------------------------------------------------------------
    | Formación, empresas y administración (todos menos LOGISTA)
    |----------------------------------------------------------------------
    */
    Route::middleware('rol:ADMINISTRADOR,COORDINADOR,COMERCIAL,SUPERADMINISTRADOR')->group(function () {
        // Ruta de pruebas: solo el administrador (bórrala antes de entregar)
        Route::get('/probar-logistica', function () {
            abort_unless(\App\Models\Rol::principal(auth()->user()->persona_id) === 'ADMINISTRADOR', 403);
            return PeticionesLogistica::all();
        });


        // Formulario web de Contactos de Centro
        Route::get('/view/formulario/crearContactoCentro', [CentroController::class, 'crearContactoFormulario'])->name('centro_contactos.crearCentro');
        Route::post('/view/formularioContactoCentro', [CentroController::class, 'crearContacto'])->name('centro_contactos.store');

        // Rutas web para la gestión de Cursos (Editar, Actualizar y Eliminar)
        Route::get('/view/formulario/crearTablaCurso', [CursoController::class, 'crearTabla'])->name('curso.crearTablaCurso');
        Route::get('/view/curso/{curso}', [CursoController::class, 'visualizarCurso'])->name('curso.visualizar');

        // Empresas del curso: precio pactado y RLT
        Route::post('/curso/{curso}/empresas', [CursoEmpresaController::class, 'agregar'])->name('curso.empresa.agregar');
        Route::put('/curso/{curso}/empresas/{empresa}/precio', [CursoEmpresaController::class, 'precio'])->name('curso.empresa.precio');
        Route::put('/curso/{curso}/empresas/{empresa}/rlt', [CursoEmpresaController::class, 'rlt'])->name('curso.empresa.rlt');
        Route::delete('/curso/{curso}/empresas/{empresa}', [CursoEmpresaController::class, 'quitar'])->name('curso.empresa.quitar');

        Route::get('/view/formulario/editarCurso/{id}', [CursoController::class, 'editarCursoFormulario'])->name('curso.editarCurso')->whereNumber('id');
        Route::put('/view/formulario/actualizarCurso/{id}', [CursoController::class, 'actualizarCursoWeb'])->name('curso.actualizarCurso')->whereNumber('id');

        Route::get('/view/formulario/crearCurso', [CursoController::class, 'crearFormulario'])->name('curso.crearFormulario');
        Route::post('/view/formularioCurso', [CursoController::class, 'agregarCurso'])->name('curso.agregarCurso');
        Route::get('/curso/{curso}/calendario/crear', [CursoController::class, 'crearFormularioDia'])->name('curso.dia.crearCalendario');
        Route::post('/curso/{curso}/calendario', [CursoController::class, 'guardarDia'])->name('curso.calendario.guardarDia');
        Route::post('/curso/{curso}/calendario/generar', [CursoController::class, 'generarDias'])->name('curso.calendario.generar');
        Route::get('/curso/{curso}/calendario/{dia}/editar', [CursoController::class, 'editarFormularioDia'])->name('curso.calendario.editarDia')->whereNumber('dia');
        Route::put('/curso/{curso}/calendario/{dia}', [CursoController::class, 'actualizarDia'])->name('curso.calendario.actualizarDia')->whereNumber('dia');
        Route::delete('/curso/{curso}/calendario/{dia}', [CursoController::class, 'cancelarDia'])->name('curso.calendario.eliminarDia')->whereNumber('dia');

        // Rutas web para la gestión de Centros (Editar, Actualizar y Eliminar)
        Route::get('/view/listadoCentro', [CentroController::class, 'indice'])->name('centro.indice');
        Route::get('/view/formulario/crearCentro', [CentroController::class, 'crearFormulario'])->name('centro.crearFormulario');
        Route::post('/view/formulario/crearCentro', [CentroController::class, 'crearCentro'])->name('centro.crearCentro');
        Route::get('/view/formulario/editarCentro/{id}', [CentroController::class, 'editarCentroFormulario'])->name('centro.editarCentro')->whereNumber('id');
        Route::put('/view/formulario/actualizarCentro/{id}', [CentroController::class, 'actualizarCentroWeb'])->name('centro.actualizarCentro')->whereNumber('id');

        #Route::delete('/centro/{id}', [CentroController::class, 'eliminarCentroWeb'])->name('centro.destroy')->whereNumber('id');

        // Rutas para la visualización detallada y pestañas de Centros
        Route::get('/view/centro/{centro}', [CentroController::class, 'visualizarCentro'])->name('centro.visualizar');
        Route::get('/view/centro/{centro}/aulas', [CentroController::class, 'crearTablaPorAula'])->name('centro.aulas');

        // Pedir material para el curso: el comercial no (solo administrador y coordinador)
        Route::get('/curso/{curso}/formularioLogistica', [CursoController::class, 'crearFormularioLogistica'])->name('curso.logistica.formularioLogistica')->middleware('rol:ADMINISTRADOR,COORDINADOR,SUPERADMINISTRADOR');
        Route::post('/curso/{curso}/carrito', [CursoController::class, 'crearPeticionLogistica'])->name('curso.logistica.crearPeticionLogistica')->middleware('rol:ADMINISTRADOR,COORDINADOR,SUPERADMINISTRADOR');
        Route::post('/curso/{curso}/logistica/enviar', [CursoController::class, 'enviarPeticionesLogistica'])->name('curso.logistica.enviar')->middleware('rol:ADMINISTRADOR,COORDINADOR,SUPERADMINISTRADOR');
        Route::delete('/curso/{curso}/carrito/{linea}', [CursoController::class, 'quitarLineaLogistica'])->name('curso.logistica.quitar')->middleware('rol:ADMINISTRADOR,COORDINADOR,SUPERADMINISTRADOR')->whereNumber('linea');

        // Rutas web para la gestión de Formaciones (Editar, Actualizar y Eliminar)
        Route::get('/view/listadoFormacion', [FormacionController::class, 'indice'])->name('formacion.indice');
        Route::get('/view/formacion/{id}', [FormacionController::class, 'visualizar'])->name('formacion.visualizar')->whereNumber('id');
        Route::get('/view/formulario/crearFormacion', [FormacionController::class, 'crearFormulario'])->name('formacion.crearFormulario');
        Route::post('/view/formulario/crearFormacion', [FormacionController::class, 'crearFormacion'])->name('formacion.crearFormacion');
        Route::get('/view/formulario/editarFormacion/{id}', [FormacionController::class, 'editarFormacionFormulario'])->name('formacion.editarFormacion')->whereNumber('id');
        Route::put('/view/formulario/actualizarFormacion/{id}', [FormacionController::class, 'actualizarFormacionWeb'])->name('formacion.actualizarFormacion')->whereNumber('id');

        #Route::delete('/formacion/{id}', [FormacionController::class, 'eliminarFormacionWeb'])->name('formacion.destroy')->whereNumber('id');

        // Rutas web para la gestión de Presupuestos (Editar, Actualizar y Eliminar)
        Route::get('/view/listadoPresupuesto', [PresupuestoController::class, 'indice'])->name('presupuesto.indice');
        Route::get('/view/formulario/crearPresupuesto', [PresupuestoController::class, 'crearFormulario'])->name('presupuesto.crearFormulario');
        Route::post('/view/formulario/crearPresupuesto', [PresupuestoController::class, 'crearPresupuesto'])->name('presupuesto.crearPresupuesto');
        Route::get('/view/formulario/editarPresupuesto/{id}', [PresupuestoController::class, 'editarPresupuesto'])->name('presupuesto.editarPresupuesto')->whereNumber('id');
        Route::put('/view/formulario/actualizarPresupuesto/{id}', [PresupuestoController::class, 'actualizarPresupuesto'])->name('presupuesto.actualizarPresupuesto')->whereNumber('id');
        Route::delete('/presupuesto/{id}', [PresupuestoController::class, 'eliminarPresupuesto'])->name('presupuesto.eliminarPresupuesto')->whereNumber('id');
        Route::patch('/presupuesto/{presupuesto}/aceptar', [PresupuestoController::class, 'aceptar'])
            ->name('presupuesto.aceptar');

        Route::patch('/presupuesto/{presupuesto}/pagar', [PresupuestoController::class, 'pagar'])
            ->name('presupuesto.pagar');

        Route::patch('/presupuesto/{presupuesto}/cancelar', [PresupuestoController::class, 'cancelar'])
            ->name('presupuesto.cancelar');
        Route::get('/view/presupuesto/{id}', [PresupuestoController::class, 'ver'])->name('presupuesto.ver')->whereNumber('id');
        Route::get('/view/presupuesto/{id}/imprimir', [PresupuestoController::class, 'imprimir'])->name('presupuesto.imprimir')->whereNumber('id');
        Route::post('/view/presupuesto/{id}/firmado', [PresupuestoController::class, 'subirFirmado'])->name('presupuesto.firmado.subir')->whereNumber('id');
        Route::get('/view/presupuesto/{id}/firmado', [PresupuestoController::class, 'descargarFirmado'])->name('presupuesto.firmado.descargar')->whereNumber('id');
        Route::patch('/presupuesto/{presupuesto}/enviar', [PresupuestoController::class, 'enviar'])->name('presupuesto.enviar');
        Route::patch('/presupuesto/{presupuesto}/rechazar', [PresupuestoController::class, 'rechazar'])->name('presupuesto.rechazar');

        // Rutas para el módulo de Aulas
        Route::get('/aulas', [CursoController::class, 'crearTablaAula'])->name('aula.indice');

        // Rutas para editar, actualizar y eliminar aulas
        Route::get('/aula/{id}/editar', [CursoController::class, 'editarAulaFormulario'])->name('aula.editarAula');
        Route::put('/aula/{id}', [CursoController::class, 'actualizarAula'])->name('aula.actualizarAula');
        Route::delete('/aula/{id}', [CursoController::class, 'eliminarAula'])->name('aula.eliminarAula');

        // Crear y guardar un aula desde el centro (el centro va en la URL)
        Route::get('/view/centro/{centro_id}/aula/crear', [CursoController::class, 'crearFormularioAula'])->name('aula.crearAula')->whereNumber('centro_id');
        Route::post('/view/centro/{centro_id}/aula/guardar', [CursoController::class, 'guardarAula'])->name('aula.guardarAula')->whereNumber('centro_id');

        // Comunicaciones FUNDAE
        Route::get('/view/comunicacionFundae', [ComunicacionFundaeController::class, 'indice'])->name('fundae.indice');
    });

    /*
    |----------------------------------------------------------------------
    | Peticiones de logística (el comercial no las ve)
    |----------------------------------------------------------------------
    */
    Route::middleware('rol:ADMINISTRADOR,COORDINADOR,LOGISTA,SUPERADMINISTRADOR')->group(function () {
        // Material que se queda el alumno: entregas y recibí firmado (FUNDAE)
        Route::get('/view/recibis', [MaterialAlumnosController::class, 'indice'])->name('materialAlumnos.indice');
        Route::get('/view/curso/{curso}/material-alumnos', [MaterialAlumnosController::class, 'ver'])->name('materialAlumnos.ver');
        Route::post('/view/curso/{curso}/material-alumnos', [MaterialAlumnosController::class, 'guardar'])->name('materialAlumnos.guardar');
        Route::get('/view/curso/{curso}/material-alumnos/recibi', [MaterialAlumnosController::class, 'imprimir'])->name('materialAlumnos.imprimir');
        Route::post('/view/curso/{curso}/material-alumnos/recibi', [MaterialAlumnosController::class, 'subirRecibi'])->name('materialAlumnos.recibi.subir');
        Route::get('/view/recibis/{id}', [MaterialAlumnosController::class, 'verRecibi'])->name('materialAlumnos.recibi.ver')->whereNumber('id');
        Route::delete('/view/recibis/{id}', [MaterialAlumnosController::class, 'borrarRecibi'])->name('materialAlumnos.recibi.borrar')->whereNumber('id');

        Route::get('/view/logistica', [PeticionesLogisticaController::class, 'indice'])->name('logistica.indice');
    });

    /*
    |----------------------------------------------------------------------
    | Empresas: entran todos, pero cada rol solo ve su tipo (lo filtra EmpresaController)
    |   ADMINISTRADOR todas · COORDINADOR formadoras y clientes · COMERCIAL clientes · LOGISTA proveedores
    |----------------------------------------------------------------------
    */
    Route::middleware('rol:ADMINISTRADOR,COORDINADOR,COMERCIAL,LOGISTA,SUPERADMINISTRADOR')->group(function () {
        Route::get('/view/listadoEmpresa', [EmpresaController::class, 'indice'])->name('empresa.indice');
        Route::get('/view/empresa/{empresa}', [EmpresaController::class, 'visualizarEmpresa'])->name('empresa.visualizar')->whereNumber('empresa');
        Route::get('/view/formulario/crearEmpresa', [EmpresaController::class, 'mostrarFormulario'])->name('empresa.formularioEmpresa');
        Route::post('/view/formulario/crearEmpresa', [EmpresaController::class, 'guardarEmpresaWeb'])->name('empresa.crearEmpresa');
        Route::get('/view/formulario/editarEmpresa/{id}', [EmpresaController::class, 'vistaEditar'])->name('empresa.editar')->whereNumber('id');
        Route::put('/view/formulario/actualizarEmpresa/{id}', [EmpresaController::class, 'actualizarEmpresaWeb'])->name('empresa.actualizar')->whereNumber('id');

        #Route::delete('/empresa/{id}', [EmpresaController::class, 'eliminarEmpresaWeb'])->name('empresa.eliminar')->whereNumber('id');

        // Cuentas de cotización (el controlador deja solo a administrador, coordinador y comercial)
        Route::post('/empresa/{empresa}/ccc', [EmpresaController::class, 'guardarCcc'])->name('empresa.ccc.guardarccc');
        Route::patch('/empresa/{empresa}/ccc/{ccc}', [EmpresaController::class, 'altaFundaeCcc'])->name('empresa.ccc.alta');
        Route::delete('/empresa/{empresa}/ccc/{ccc}', [EmpresaController::class, 'borrarCcc'])->name('empresa.ccc.eliminarccc');
    });

    /*
    |----------------------------------------------------------------------
    | Almacén: pedidos de cursos, traspasos, almacenes, artículos y movimientos (solo LOGISTA y ADMINISTRADOR)
    |----------------------------------------------------------------------
    */
    Route::middleware('rol:ADMINISTRADOR,LOGISTA,SUPERADMINISTRADOR')->group(function () {
        // Vistas
        Route::get('/view/pedidosLogistica', [PeticionesLogisticaController::class, 'vistaPedidos'])->name('pedidosLogistica.indice');
        Route::get('/view/pedidosLogistica/{id}', [PeticionesLogisticaController::class, 'vistaPeticion'])->name('pedidosLogistica.visualizar')->whereNumber('id');
        Route::get('/view/traspasos', [PeticionesLogisticaController::class, 'vistaTraspasos'])->name('traspaso.indice');
        Route::get('/view/traspasos/crear', [PeticionesLogisticaController::class, 'formularioTraspaso'])->name('traspaso.formularioTraspaso');
        Route::post('/view/traspasos', [PeticionesLogisticaController::class, 'guardarTraspaso'])->name('traspaso.crearTraspaso');

        // Albaranes de entrega, devolución y traspaso (uno por movimiento)
        Route::get('/view/albaran/{id}', [AlbaranController::class, 'imprimir'])->name('albaran.imprimir')->whereNumber('id');
        Route::post('/view/albaran/{id}/firmado', [AlbaranController::class, 'subirFirmado'])->name('albaran.firmado.subir')->whereNumber('id');
        Route::get('/view/albaran/{id}/firmado', [AlbaranController::class, 'verFirmado'])->name('albaran.firmado.ver')->whereNumber('id');

        // Ajustes, bajas y recuentos de un almacén
        Route::get('/view/almacen/{id}/ajuste', [InventarioController::class, 'formularioAjuste'])->name('inventario.ajuste')->whereNumber('id');
        Route::post('/view/almacen/{id}/ajuste', [InventarioController::class, 'guardarAjuste'])->name('inventario.ajuste.guardar')->whereNumber('id');
        Route::get('/view/almacen/{id}/recuento', [InventarioController::class, 'formularioRecuento'])->name('inventario.recuento')->whereNumber('id');
        Route::post('/view/almacen/{id}/recuento', [InventarioController::class, 'guardarRecuento'])->name('inventario.recuento.guardar')->whereNumber('id');

        // Mantenimiento de equipos e historial de cada unidad
        Route::get('/view/mantenimiento', [MantenimientoController::class, 'indice'])->name('mantenimiento.indice');
        Route::get('/view/unidades/{id}', [MantenimientoController::class, 'unidad'])->name('mantenimiento.unidad')->whereNumber('id');
        Route::post('/view/unidades/{id}/mantenimiento', [MantenimientoController::class, 'abrir'])->name('mantenimiento.abrir')->whereNumber('id');
        Route::post('/view/unidades/{id}/mantenimiento/terminar', [MantenimientoController::class, 'terminar'])->name('mantenimiento.terminar')->whereNumber('id');
        Route::post('/view/unidades/{id}/revision', [MantenimientoController::class, 'revisar'])->name('mantenimiento.revisar')->whereNumber('id');

        // Material libre por día (reservas de los pedidos pendientes)
        Route::get('/view/disponibilidad', [DisponibilidadController::class, 'indice'])->name('disponibilidad.indice');

        // Incidencias de las devoluciones (material dañado, incompleto o perdido)
        Route::get('/view/incidencias', [IncidenciaController::class, 'indice'])->name('incidencia.indice');
        Route::post('/view/incidencias/{id}/resolver', [IncidenciaController::class, 'resolver'])->name('incidencia.resolver')->whereNumber('id');

        // Almacenes: qué hay en cada uno, alta, edición y baja
        Route::get('/view/almacen', [AlmacenController::class, 'indice'])->name('almacen.indice');
        Route::get('/view/almacen/crear', [AlmacenController::class, 'crearFormulario'])->name('almacen.formularioAlmacen');
        Route::post('/view/almacen', [AlmacenController::class, 'guardar'])->name('almacen.guardarAlmacen');
        Route::get('/view/almacen/{id}/editar', [AlmacenController::class, 'editarFormulario'])->name('almacen.editarAlmacen')->whereNumber('id');
        Route::put('/view/almacen/{id}', [AlmacenController::class, 'actualizar'])->name('almacen.actualizarAlmacen')->whereNumber('id');
        Route::delete('/view/almacen/{id}', [AlmacenController::class, 'eliminar'])->name('almacen.eliminarAlmacen')->whereNumber('id');

        // Artículos: el catálogo, por separado de los almacenes
        Route::get('/view/articulos', [ArticuloController::class, 'indice'])->name('articulo.indice');
        Route::get('/view/articulos/crear', [ArticuloController::class, 'crearFormulario'])->name('articulo.formularioArticulo');
        Route::post('/view/articulos', [ArticuloController::class, 'guardar'])->name('articulo.guardarArticulo');
        Route::get('/view/articulos/{id}', [ArticuloController::class, 'visualizar'])->name('articulo.visualizar')->whereNumber('id');
        Route::get('/view/articulos/{id}/editar', [ArticuloController::class, 'editarFormulario'])->name('articulo.editarArticulo')->whereNumber('id');
        Route::put('/view/articulos/{id}', [ArticuloController::class, 'actualizar'])->name('articulo.actualizarArticulo')->whereNumber('id');
        Route::delete('/view/articulos/{id}', [ArticuloController::class, 'eliminar'])->name('articulo.eliminarArticulo')->whereNumber('id');

        // Servir y devolver: desde los formularios (/view/...) y por la API (/peticionesLogistica/..., responde JSON)
        Route::post('/view/pedidosLogistica/{id}/servir', [PeticionesLogisticaController::class, 'servirPeticion'])->name('pedidosLogistica.servir')->whereNumber('id');
        Route::post('/view/pedidosLogistica/{id}/devolver', [PeticionesLogisticaController::class, 'devolverPeticion'])->name('pedidosLogistica.devolver')->whereNumber('id');
        Route::post('/view/pedidosLogistica/{id}/lineas/{linea}/articulo', [PeticionesLogisticaController::class, 'asignarArticulo'])->name('pedidosLogistica.asignarArticulo')->whereNumber(['id', 'linea']);
        Route::post('/view/pedidosLogistica/{id}/almacen', [PeticionesLogisticaController::class, 'cambiarAlmacen'])->name('pedidosLogistica.cambiarAlmacen')->whereNumber('id');
        Route::post('/peticionesLogistica/{id}/servir', [PeticionesLogisticaController::class, 'servirPeticion'])->whereNumber('id');
        Route::post('/peticionesLogistica/{id}/devolver', [PeticionesLogisticaController::class, 'devolverPeticion'])->whereNumber('id');

        Route::post('/movimientoAlmacen', [MovimientoAlmacenController::class, 'registrarMovimiento']);
    });

    // CRM comercial: contactos, seguimiento, encomienda, agenda
    Route::middleware('rol:ADMINISTRADOR,COMERCIAL,SUPERADMINISTRADOR')->group(function () {
        Route::get('/view/agenda', [ComercialController::class, 'agenda'])->name('comercial.agenda');
        Route::post('/empresa/{empresa}/contactos', [ComercialController::class, 'guardarContacto'])->name('empresa.contacto.guardarContacto');
        Route::put('/empresa/{empresa}/contactos/{contacto}', [ComercialController::class, 'guardarContacto'])->name('empresa.contacto.actualizarContacto');
        Route::delete('/empresa/{empresa}/contactos/{contacto}', [ComercialController::class, 'borrarContacto'])->name('empresa.contacto.eliminarContacto');
        #Route::post('/empresa/{empresa}/acciones', [ComercialController::class, 'guardarAccion'])->name('empresa.accion.store');
        Route::patch('/accion-comercial/{accion}/hecha', [ComercialController::class, 'hecha'])->name('comercial.accion.hecha');
        Route::post('/empresa/{empresa}/encomienda', [ComercialController::class, 'encomienda'])->name('empresa.encomienda');
        Route::post('/empresa/rapida', [EmpresaController::class, 'crearRapida'])->name('empresa.crearRapida');
    });
    Route::middleware('rol:ADMINISTRADOR,COORDINADOR,COMERCIAL,SUPERADMINISTRADOR')->group(function () {
        Route::get('/empresa/{empresa}/encomienda', [ComercialController::class, 'descargarEncomienda'])->name('empresa.encomienda.descargar');
    });
    Route::middleware('rol:ADMINISTRADOR,SUPERADMINISTRADOR')->group(function () {
        Route::get('/view/objetivos-comerciales', [ComercialController::class, 'objetivos'])->name('comercial.objetivos');
        Route::post('/view/objetivos-comerciales', [ComercialController::class, 'guardarObjetivos'])->name('comercial.objetivos.guardar');
        Route::get('/view/permiso/indice', [PermisoController::class, 'indice'])->name('permiso.indice');
        Route::post('/view/permiso/guardar', [PermisoController::class, 'guardar'])->name('permiso.guardar');
        Route::put('/view/permiso/editar/{permiso}', [PermisoController::class, 'actualizar'])->name('permiso.actualizar');
        Route::get('/view/rol/indice', [RolController::class, 'indice'])->name('rol.indice');
        Route::post('/view/rol/guardar', [RolController::class, 'guardar'])->name('rol.guardar');
        Route::get('/view/rol/{rol}/permisos', [RolController::class, 'permisos'])->name('rol.permisos');
        Route::put('/view/rol/{rol}/permisos', [RolController::class, 'sincronizarPermisos'])->name('rol.sincronizarPermisos');
    });

    // Facturas emitidas a clientes (LOGISTA no las ve)
    Route::middleware('rol:ADMINISTRADOR,COMERCIAL,SUPERADMINISTRADOR')->group(function () {
        // Pantallas de facturación

        Route::post('/view/facturas/alquiler/{curso}', [FacturacionController::class, 'crearAlquiler'])->name('facturacion.crearAlquiler')->whereNumber('curso');
        Route::post('/view/facturas/cargos/{curso}', [FacturacionController::class, 'crearCargos'])->name('facturacion.crearCargos')->whereNumber('curso');
        Route::delete('/view/facturas/{id}/cobros/{cobro}', [FacturacionController::class, 'eliminarCobro'])->name('facturacion.cobro.eliminar')->whereNumber(['id', 'cobro']);
        Route::post('/view/facturas/{id}/rectificar', [FacturacionController::class, 'rectificar'])->name('facturacion.rectificar')->whereNumber('id');

        Route::get('/factura/listar', [FacturaController::class, 'listarFacturas']);
        Route::get('/factura/pendientesFacturar', [FacturaController::class, 'pendientesFacturar']);
        Route::get('/factura/alquileresPendientes', [FacturaController::class, 'alquileresPendientes']);
        Route::post('/factura/alquiler/{curso}', [FacturaController::class, 'facturarAlquiler'])->whereNumber('curso');
        Route::get('/factura/cargosPendientes', [FacturaController::class, 'cargosPendientes']);
        Route::post('/factura/cargos/{curso}', [FacturaController::class, 'facturarCargos'])->whereNumber('curso');
        Route::get('/factura/series', [FacturaController::class, 'listarSeries']);
        Route::post('/factura/series', [FacturaController::class, 'agregarSerie']);
        Route::get('/factura/{id}', [FacturaController::class, 'obtenerFacturaPorID'])->whereNumber('id');
        Route::post('/factura', [FacturaController::class, 'agregarFactura']);
        Route::put('/factura/{id}', [FacturaController::class, 'actualizarFactura'])->whereNumber('id');
        Route::delete('/factura/{id}', [FacturaController::class, 'eliminarFactura'])->whereNumber('id');
        Route::post('/factura/{id}/emitir', [FacturaController::class, 'emitirFactura'])->whereNumber('id');
        Route::post('/factura/{id}/rectificar', [FacturaController::class, 'rectificarFactura'])->whereNumber('id');
        Route::post('/factura/{id}/cobros', [FacturaController::class, 'registrarCobro'])->whereNumber('id');
        Route::delete('/factura/{id}/cobros/{cobroId}', [FacturaController::class, 'eliminarCobro'])->whereNumber(['id', 'cobroId']);
    });

    // Compras (facturas de proveedores): solo LOGISTA (las suyas) y ADMINISTRADOR (todas)
    Route::middleware('rol:ADMINISTRADOR,LOGISTA,SUPERADMINISTRADOR')->group(function () {
        Route::get('/view/compras', [FacturaEmpresaProveedoraController::class, 'indice'])->name('compra.indice');
        Route::get('/view/compras/crear', [FacturaEmpresaProveedoraController::class, 'crearFormulario'])->name('compra.formularioCompra');
        Route::post('/view/compras', [FacturaEmpresaProveedoraController::class, 'agregarFacturaProveedora'])->name('compra.agregarCompra');
        Route::get('/view/compras/{id}', [FacturaEmpresaProveedoraController::class, 'vistaCompra'])->name('compra.visualizar')->whereNumber('id');
        Route::post('/view/compras/{id}/anular', [FacturaEmpresaProveedoraController::class, 'anularFacturaProveedora'])->name('compra.anular')->whereNumber('id');

        Route::get('/facturaProveedora/listar', [FacturaEmpresaProveedoraController::class, 'listarFacturasProveedora']);
        Route::get('/facturaProveedora/{id}', [FacturaEmpresaProveedoraController::class, 'obtenerFacturaProveedoraPorID'])->whereNumber('id');
        Route::post('/facturaProveedora', [FacturaEmpresaProveedoraController::class, 'agregarFacturaProveedora']);
        Route::put('/facturaProveedora/{id}', [FacturaEmpresaProveedoraController::class, 'actualizarFacturaProveedora'])->whereNumber('id');
        Route::delete('/facturaProveedora/{id}', [FacturaEmpresaProveedoraController::class, 'eliminarFacturaProveedora'])->whereNumber('id');
        Route::post('/facturaProveedora/{id}/pagar', [FacturaEmpresaProveedoraController::class, 'marcarPagada'])->name('compra.pagar')->whereNumber('id');
        Route::post('/facturaProveedora/{id}/anular', [FacturaEmpresaProveedoraController::class, 'anularFacturaProveedora'])->whereNumber('id');
    });

    // XML de FUNDAE de cada curso (pestaña FUNDAE del curso)
    Route::middleware('rol:ADMINISTRADOR,COORDINADOR,SUPERADMINISTRADOR')->group(function () {
        Route::post('/view/facturas/curso/{curso}/empresa/{empresa}', [FacturacionController::class, 'crearCurso'])->name('facturacion.crearCurso')->whereNumber(['curso', 'empresa']);
        Route::get('/view/fundae/exportar', [FundaeExportacionController::class, 'indice'])->name('fundae.exportar');
        #Route::post('/view/fundae/exportar', [FundaeExportacionController::class, 'descargar'])->name('fundae.exportar.descargar');
        Route::post('/curso/{curso}/fundae/xml/{tipo}', [FundaeExportacionController::class, 'descargarCurso'])->name('curso.fundae.xml')->whereIn('tipo', ['acciones', 'inicio', 'fin']);
        Route::get('/curso/{curso}/fundae/xml/archivo/{nombre}', [FundaeExportacionController::class, 'archivoCurso'])->name('curso.fundae.xml.archivo');
        Route::get('/view/facturas/{id}', [FacturacionController::class, 'ver'])->name('facturacion.ver')->whereNumber('id');
        Route::post('/view/facturas/{id}/emitir', [FacturacionController::class, 'emitir'])->name('facturacion.emitir')->whereNumber('id');
        Route::post('/view/facturas/{id}/cobros', [FacturacionController::class, 'cobrar'])->name('facturacion.cobrar')->whereNumber('id');
        Route::get('/view/facturas/{id}/imprimir', [FacturacionController::class, 'imprimir'])->name('facturacion.imprimir')->whereNumber('id');
        Route::delete('/view/facturas/{id}', [FacturacionController::class, 'eliminar'])->name('facturacion.eliminar')->whereNumber('id');
        Route::get('/view/facturas', [FacturacionController::class, 'indice'])->name('facturacion.indice');
    });

    // Créditos formativos FUNDAE (pantalla web): también el coordinador.
    // Van en /view/creditos para no chocar con la API JSON /credito
    Route::middleware('rol:ADMINISTRADOR,COORDINADOR,COMERCIAL,SUPERADMINISTRADOR')->group(function () {
        Route::get('/view/creditos', [CreditoFormativoController::class, 'indice'])->name('credito.indice');
        Route::get('/view/creditos/crear', [CreditoFormativoController::class, 'crearFormulario'])->name('credito.formularioCredito');
        Route::post('/view/creditos', [CreditoFormativoController::class, 'guardarCredito'])->name('credito.guardarCredito');
        Route::get('/view/creditos/{id}/editar', [CreditoFormativoController::class, 'editarFormulario'])->name('credito.editarCredito')->whereNumber('id');
        Route::put('/view/creditos/{id}', [CreditoFormativoController::class, 'actualizarCreditoWeb'])->name('credito.actualizarCredito')->whereNumber('id');
        #Route::delete('/view/creditos/{id}', [CreditoFormativoController::class, 'eliminarCreditoWeb'])->name('credito.destroy')->whereNumber('id');
    });


    // Trabajo del coordinador dentro del curso: FUNDAE, asistencia, cierre, diplomas y expediente
    Route::middleware('rol:ADMINISTRADOR,COORDINADOR,SUPERADMINISTRADOR')->group(function () {
        Route::patch('/curso/{curso}/fundae/{comunicacion}/enviada', [CursoCoordinacionController::class, 'enviarComunicacion'])->name('curso.fundae.enviar');
        Route::post('/curso/{curso}/fundae', [CursoCoordinacionController::class, 'nuevaComunicacion'])->name('curso.fundae.nueva');
        Route::delete('/curso/{curso}/fundae/{comunicacion}', [CursoCoordinacionController::class, 'borrarComunicacion'])->name('curso.fundae.borrar');
        Route::get('/curso/{curso}/fundae/{comunicacion}/justificante', [CursoCoordinacionController::class, 'verJustificante'])->name('curso.fundae.justificante');
        Route::post('/curso/{curso}/asistencia/{dia}', [CursoCoordinacionController::class, 'guardarAsistencia'])->name('curso.asistencia.guardar')->whereNumber('dia');
        Route::post('/curso/{curso}/datos-alumnos', [CursoCoordinacionController::class, 'guardarDatosAlumnos'])->name('curso.alumnos.datos');
        Route::post('/curso/{curso}/teleformacion', [CursoCoordinacionController::class, 'guardarTeleformacion'])->name('curso.asistencia.teleformacion');
        Route::post('/curso/{curso}/plataforma', [CursoCoordinacionController::class, 'guardarPlataforma'])->name('curso.plataforma.guardar');
        Route::post('/curso/{curso}/tutorias', [CursoCoordinacionController::class, 'guardarTutoria'])->name('curso.tutoria.guardar');
        Route::delete('/curso/{curso}/tutorias/{tutoria}', [CursoCoordinacionController::class, 'borrarTutoria'])->name('curso.tutoria.borrar')->whereNumber('tutoria');
        Route::get('/view/curso/{curso}/hoja-firmas', [CursoCoordinacionController::class, 'hojaFirmas'])->name('curso.firmas.hoja');
        Route::post('/curso/{curso}/firmas/{dia}', [CursoCoordinacionController::class, 'subirFirmas'])->name('curso.firmas.subir')->whereNumber('dia');
        Route::get('/curso/{curso}/firmas/{dia}', [CursoCoordinacionController::class, 'verFirmas'])->name('curso.firmas.ver')->whereNumber('dia');
        Route::post('/curso/{curso}/cerrar', [CursoCoordinacionController::class, 'cerrar'])->name('curso.cerrar');
        Route::post('/curso/{curso}/reabrir', [CursoCoordinacionController::class, 'reabrir'])->name('curso.reabrir');
        Route::post('/curso/{curso}/cancelar', [CursoCoordinacionController::class, 'cancelar'])->name('curso.cancelar');
        Route::get('/view/curso/{curso}/diplomas', [CursoCoordinacionController::class, 'diplomas'])->name('curso.diplomas');
        Route::post('/curso/{curso}/seguimiento-alumnos', [CursoCoordinacionController::class, 'seguimientoAlumnos'])->name('curso.seguimiento');
        Route::post('/curso/{curso}/documentos', [CursoCoordinacionController::class, 'subirDocumento'])->name('curso.documento.subir');
        Route::get('/curso/{curso}/documentos/{documento}', [CursoCoordinacionController::class, 'verDocumento'])->name('curso.documento.ver');
        Route::delete('/curso/{curso}/documentos/{documento}', [CursoCoordinacionController::class, 'borrarDocumento'])->name('curso.documento.borrar');
    });

    Route::middleware('rol:ADMINISTRADOR,COORDINADOR,SUPERADMINISTRADOR')->group(function () {

        // Personas
        Route::get('/view/persona', [PersonaController::class, 'indice'])->name('persona.indice');
        // Las personas no se borran: se quedan como histórico (cursos, contratos, facturas, FUNDAE…)
        Route::get('/view/formularioPersona', [PersonaController::class, 'formularioPersona'])->name('persona.formularioPersona');
        Route::post('/view/formularioPersona', [PersonaController::class, 'guardarPersona'])->name('persona.guardarPersona'); // actualmente guarda la persona y la redirige a la vista de la persona creada
        Route::get('/view/formularioPersona/{id}/editar', [PersonaController::class, 'editarFormulario'])->name('persona.editarPersona')->whereNumber('id');
        Route::get('/view/formularioPersona/{id}/baja', [PersonaController::class, 'bajaUsuario'])->name('persona.baja')->whereNumber('id');
        Route::get('/view/formularioPersona/{id}/alta', [PersonaController::class, 'altaUsuario'])->name('persona.alta')->whereNumber('id');
        Route::post('/persona', [PersonaController::class, 'guardarPersona'])->name('persona.crearPersona');
        Route::put('/persona/{id}', [PersonaController::class, 'actualizarPersona'])->name('persona.actualizarPersona');
        Route::get('/persona/listar', [PersonaController::class, 'listarPersona']);
        Route::get('/persona/{id}', [PersonaController::class, 'obtenerUsuarioPorID']);
        Route::get('/persona/{persona}/ver', [PersonaController::class, 'visualizarPersona'])->name('persona.visualizar');

        // Alumnos del curso
        Route::get('/view/formulario/crearTablaAlumno/{id}', [CursoController::class, 'crearTablaPorAlumno'])->name('curso.crearTablaPorAlumno');
        Route::get('/curso/{curso}/alumnos', [CursoController::class, 'agregarAlumnos'])->name('curso.alumno.agregarAlumno');
        Route::post('/curso/{curso}/alumnos', [CursoController::class, 'guardarAlumnos'])->name('curso.alumno.guardarAlumno');
        Route::post('/curso/{curso}/alumnos/importar', [CursoController::class, 'importarAlumnos'])->name('curso.alumno.importarAlumnos');
        Route::delete('/curso/{curso}/alumno/{cursoAlumno}', [CursoController::class, 'bajaAlumno'])->name('curso.alumno.bajaAlumno');
        Route::patch('/curso/{cursoId}/alumno/{cursoAlumnoId}/alta', [CursoController::class, 'altaAlumno'])->name('curso.alumno.altaAlumno');

        // Docentes del curso
        Route::get('/view/formulario/crearTablaDocente/{id}', [CursoController::class, 'crearTablaPorDocente'])->name('curso.crearTablaPorDocente');
        Route::get('/curso/{curso}/docentes', [CursoController::class, 'agregarDocentes'])->name('curso.docente.agregarDocente');
        Route::post('/curso/{curso}/docentes', [CursoController::class, 'guardarDocentes'])->name('curso.docente.guardarDocente');
        Route::patch('/curso/{cursoId}/docente/{cursoDocenteId}/baja', [CursoController::class, 'bajaDocente'])->name('curso.docente.bajaDocente');
        Route::patch('/curso/{cursoId}/docente/{cursoDocenteId}/alta', [CursoController::class, 'altaDocente'])->name('curso.docente.altaDocente');

        Route::post('/curso/rolDocente/{id}', [CursoController::class, 'agregarRolDocente']);
        Route::post('/curso/CursoDocente/{id}', [CursoController::class, 'agregarCursoDocente']);

        // Listados de alumnos y docentes
        Route::get('/view/alumnos', [AlumnoController::class, 'indice'])->name('alumno.indice');
        Route::get('/view/alumnos/{persona}', [AlumnoController::class, 'visualizar'])->name('alumno.visualizar')->whereNumber('persona');
        Route::post('/view/alumnos/{persona}/baja', [AlumnoController::class, 'darDeBaja'])->name('alumno.baja')->whereNumber('persona');
        Route::post('/view/alumnos/{persona}/reactivar', [AlumnoController::class, 'reactivar'])->name('alumno.reactivar')->whereNumber('persona');
        Route::get('/view/docentes', [DocenteController::class, 'indice'])->name('docente.indice');
        Route::get('/view/docentes/{persona}', [DocenteController::class, 'visualizar'])->name('docente.visualizar')->whereNumber('persona');
        Route::post('/view/docentes/{persona}/baja', [DocenteController::class, 'darDeBaja'])->name('docente.baja')->whereNumber('persona');
        Route::post('/view/docentes/{persona}/reactivar', [DocenteController::class, 'reactivar'])->name('docente.reactivar')->whereNumber('persona');

        // Contratos de los docentes: un contrato por docente y empresa; se modifican las horas de cada curso
        Route::get('/view/docentes/{persona}/contratos/{contrato}/imprimir', [DocenteController::class, 'imprimirContrato'])
            ->name('docente.contrato.imprimir')->whereNumber(['persona', 'contrato']);
        Route::get('/view/docentes/{persona}/cursos/{asignacion}/modificar', [DocenteController::class, 'modificarContrato'])
            ->name('docente.contrato.modificar')->whereNumber(['persona', 'asignacion']);
        Route::post('/view/docentes/{persona}/cursos/{asignacion}/modificar', [DocenteController::class, 'guardarModificacion'])
            ->name('docente.contrato.guardar')->whereNumber(['persona', 'asignacion']);
        Route::get('/view/docentes/contratos/anexo/{modificacion}', [DocenteController::class, 'descargarAnexo'])
            ->name('docente.contrato.anexo')->whereNumber('modificacion');
        Route::get('/view/docentes/contratos/anexo/{modificacion}/imprimir', [DocenteController::class, 'imprimirAnexo'])
            ->name('docente.contrato.anexo.imprimir')->whereNumber('modificacion');
    });
});
