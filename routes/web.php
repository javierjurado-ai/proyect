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
use App\Http\Controllers\MovimientoAlmacenController;
use App\Http\Controllers\FacturaController;
use App\Http\Controllers\FacturaEmpresaProveedoraController;
use App\Http\Controllers\MensajeController;
use App\Models\PeticionMensajes;
use App\Models\PeticionTicket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Rutas públicas (solo para quien NO ha iniciado sesión)
|--------------------------------------------------------------------------
*/

Route::get('/persona/iniciarSesion', [AuthController::class, 'mostrarInicioSesion'])->name('login');
Route::post('/persona/iniciarSesion', [AuthController::class, 'iniciarSesion']);


Route::post('/persona/crearUsuario', [AuthController::class, 'crearUsuario'])->name('persona.crearUsuario');


/*
|--------------------------------------------------------------------------
| Rutas protegidas (si no hay sesión, redirige a la ruta "login")
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    // La vista chat.blade.php no está en el repositorio: si no existe, vuelve al inicio en vez de dar error
    Route::get('/chat', fn () => view()->exists('chat') ? view('chat') : redirect()->route('inicio.index'))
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
    Route::get('/', fn() => redirect()->route('inicio.index'));

    // Inicio: cada rol ve el suyo
    Route::get('/view/inicio', [InicioController::class, 'mostrarPaginaInicio'])->name('inicio.index');

    Route::get('/cursos/{curso}/tickets/{ticket?}', [MensajeController::class, 'visualizarTicket'])
        ->name('ticket.index');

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
    Route::middleware('rol:ADMINISTRADOR,COORDINADOR,COMERCIAL')->group(function () {
        // Ruta de pruebas: solo el administrador (bórrala antes de entregar)
        Route::get('/probar-logistica', function () {
            abort_unless(\App\Models\Rol::principal(auth()->user()->persona_id) === 'ADMINISTRADOR', 403);
            return PeticionesLogistica::all();
        });




        // Rutas para el controlador de persona
        Route::get('/persona/listar', [PersonaController::class, 'listarPersona']);
        Route::get('/persona/{id}', [PersonaController::class, 'obtenerUsuarioPorID']);

        Route::put('/persona/{id}', [PersonaController::class, 'actualizarPersona']);
        Route::delete('/persona/{id}', [PersonaController::class, 'eliminarPersona']);
        Route::get('/persona/{curso}/crear', [PersonaController::class, 'create'])->name('persona.crear');

        // Rutas para el controlador de comunicaciones FUNDAE
        Route::get('/comunicacionFundae/listar', [ComunicacionFundaeController::class, 'listarComunicacionesFundae']);
        Route::get('/comunicacionFundae/{id}', [ComunicacionFundaeController::class, 'obtenerComunicacionFundaePorID']);
        Route::post('/comunicacionFundae', [ComunicacionFundaeController::class, 'agregarComunicacionFundae']);
        Route::put('/comunicacionFundae/{id}', [ComunicacionFundaeController::class, 'actualizarComunicacionFundae']);
        Route::delete('/comunicacionFundae/{id}', [ComunicacionFundaeController::class, 'eliminarComunicacionFundae']);

        // Rutas para el controlador de créditos formativos
        Route::get('/credito', [CreditoFormativoController::class, 'listarCredito']);
        Route::get('/credito/{id}', [CreditoFormativoController::class, 'obtenerCredito']);
        Route::post('/credito', [CreditoFormativoController::class, 'crearCredito']);
        Route::put('/credito/{id}', [CreditoFormativoController::class, 'actualizarCredito']);
        Route::delete('/credito/{id}', [CreditoFormativoController::class, 'eliminarCredito']);


        // Rutas para el controlador de curso
        Route::get('/curso/listar', [CursoController::class, 'listarCurso']);
        Route::get('/curso/{id}', [CursoController::class, 'obtenerCursoPorID']);

        Route::put('/curso/{id}', [CursoController::class, 'actualizarCurso']);

        Route::post('/curso/rolDocente/{id}', [CursoController::class, 'agregarRolDocente']);
        Route::post('/curso/CursoDocente/{id}', [CursoController::class, 'agregarCursoDocente']);
        Route::post('/curso/rolAlumno/{id}', [CursoController::class, 'agregarRolAlumno']);
        Route::post('/curso/CursoAlumno/{id}', [CursoController::class, 'agregarCursoAlumno']);

        // API JSON de Contactos de Centro
        Route::get('/centro-contactos/listar', [CentroController::class, 'listarContactos']);
        Route::get('/centro-contactos/{id}', [CentroController::class, 'obtenerContactoPorID']);
        Route::post('/api/centro-contactos', [CentroController::class, 'agregarContacto']);
        Route::put('/centro-contactos/{id}', [CentroController::class, 'actualizarContacto']);
        Route::delete('/centro-contactos/{id}', [CentroController::class, 'eliminarContacto']);

        Route::post('/rol/{id}', [CentroController::class, 'agregarRolCoordinador']);

        Route::get('/view/persona', [PersonaController::class, 'index'])->name('persona.index');
        Route::get('/view/formularioPersona', [PersonaController::class, 'create'])->name('persona.crearFormulario');
        Route::put('/persona/{id}', [PersonaController::class, 'update'])->name('persona.update');
        Route::delete('/view/persona/{id}', [PersonaController::class, 'eliminarPersona'])->name('persona.eliminar');

        Route::get('/view/formularioPersona/crear', [PersonaController::class, 'create'])->name('persona.create');
        Route::post('/view/formularioPersona', [PersonaController::class, 'store'])->name('persona.store');

        // Views

        Route::get('/view/formulario/crearTablaDocente/{id}', [CursoController::class, 'crearTablaPorDocente'])->name('curso.crearTablaPorDocente');
        Route::get('/view/formulario/crearTablaAlumno/{id}', [CursoController::class, 'crearTablaPorAlumno'])->name('curso.crearTablaPorAlumno');

        // Formulario web de Contactos de Centro
        Route::get('/view/formulario/crearContactoCentro', [CentroController::class, 'crearContactoFormulario'])->name('centro_contactos.create');
        Route::post('/view/formularioContactoCentro', [CentroController::class, 'storeContacto'])->name('centro_contactos.store');

        // Rutas web para la gestión de Cursos (Editar, Actualizar y Eliminar)
        Route::get('/view/formulario/crearTablaCurso', [CursoController::class, 'crearTabla'])->name('curso.crearTablaCurso');
        Route::get('/view/curso/{curso}', [CursoController::class, 'visualizarCurso'])->name('curso.visualizar');
        // Empresas del curso: precio pactado y RLT
        Route::post('/curso/{curso}/empresas', [\App\Http\Controllers\CursoEmpresaController::class, 'agregar'])->name('curso.empresa.agregar');
        Route::put('/curso/{curso}/empresas/{empresa}/precio', [\App\Http\Controllers\CursoEmpresaController::class, 'precio'])->name('curso.empresa.precio');
        Route::put('/curso/{curso}/empresas/{empresa}/rlt', [\App\Http\Controllers\CursoEmpresaController::class, 'rlt'])->name('curso.empresa.rlt');
        Route::delete('/curso/{curso}/empresas/{empresa}', [\App\Http\Controllers\CursoEmpresaController::class, 'quitar'])->name('curso.empresa.quitar');
        Route::get('/view/formulario/editarCurso/{id}', [CursoController::class, 'editarCursoFormulario'])->name('curso.edit')->whereNumber('id');
        Route::put('/view/formulario/actualizarCurso/{id}', [CursoController::class, 'actualizarCursoWeb'])->name('curso.update')->whereNumber('id');
        Route::delete('/curso/{id}', [CursoController::class, 'eliminarCursoWeb'])->name('curso.destroy')->whereNumber('id');
        Route::get('/view/formulario/crearCurso', [CursoController::class, 'crearFormulario'])->name('curso.crearFormulario');
        Route::post('/view/formularioCurso', [CursoController::class, 'agregarCurso'])->name('curso.agregarCurso');
        Route::delete('/curso/{curso}/alumno/{cursoAlumno}', [CursoController::class, 'eliminarCursoAlumno'])->name('curso.alumno.destroy');
        Route::get('/curso/{curso}/alumnos', [CursoController::class, 'agregarAlumnos'])->name('curso.alumno.create');
        Route::post('/curso/{curso}/alumnos', [CursoController::class, 'guardarAlumnos'])->name('curso.alumno.store');
        Route::get('/curso/{curso}/docentes', [CursoController::class, 'agregarDocentes'])->name('curso.docente.create');
        Route::post('/curso/{curso}/docentes', [CursoController::class, 'guardarDocentes'])->name('curso.docente.store');
        Route::get('/curso/{curso}/calendario/crear', [CursoController::class, 'crearFormularioDia'])->name('curso.dia.create');
        Route::post('/curso/{curso}/calendario', [CursoController::class, 'guardarDia'])->name('curso.calendario.store');
        Route::post('/curso/{curso}/calendario/generar', [CursoController::class, 'generarDias'])->name('curso.calendario.generar');
        Route::get('/curso/{curso}/calendario/{dia}/editar', [CursoController::class, 'editarFormularioDia'])->name('curso.calendario.edit')->whereNumber('dia');
        Route::put('/curso/{curso}/calendario/{dia}', [CursoController::class, 'actualizarDia'])->name('curso.calendario.update')->whereNumber('dia');
        Route::delete('/curso/{curso}/calendario/{dia}', [CursoController::class, 'cancelarDia'])->name('curso.calendario.destroy')->whereNumber('dia');

        // Rutas web para la gestión de Centros (Editar, Actualizar y Eliminar)
        Route::get('/view/listadoCentro', [CentroController::class, 'index'])->name('centro.index');
        Route::get('/view/formulario/crearCentro', [CentroController::class, 'crearFormulario'])->name('centro.crearFormulario');
        Route::post('/view/formulario/crearCentro', [CentroController::class, 'store'])->name('centro.store');
        Route::get('/view/formulario/editarCentro/{id}', [CentroController::class, 'editarCentroFormulario'])->name('centro.edit')->whereNumber('id');
        Route::put('/view/formulario/actualizarCentro/{id}', [CentroController::class, 'actualizarCentroWeb'])->name('centro.update')->whereNumber('id');
        Route::delete('/centro/{id}', [CentroController::class, 'eliminarCentroWeb'])->name('centro.destroy')->whereNumber('id');

        // Rutas para la visualización detallada y pestañas de Centros
        Route::get('/view/centro/{centro}', [CentroController::class, 'visualizarCentro'])->name('centro.visualizar');
        Route::get('/view/centro/{centro}/aulas', [CentroController::class, 'crearTablaPorAula'])->name('centro.aulas');

        // Pedir material para el curso: el comercial no (solo administrador y coordinador)
        Route::get('/curso/{curso}/formularioLogistica', [CursoController::class, 'crearFormularioLogistica'])->name('curso.logistica.store')->middleware('rol:ADMINISTRADOR,COORDINADOR');
        Route::post('/curso/{curso}/carrito', [CursoController::class, 'crearPeticionLogistica'])->name('curso.logistica.create')->middleware('rol:ADMINISTRADOR,COORDINADOR');
        Route::post('/curso/{curso}/logistica/enviar', [CursoController::class, 'enviarPeticionesLogistica'])->name('curso.logistica.enviar')->middleware('rol:ADMINISTRADOR,COORDINADOR');
        Route::delete('/curso/{curso}/carrito/{linea}', [CursoController::class, 'quitarLineaLogistica'])->name('curso.logistica.quitar')->middleware('rol:ADMINISTRADOR,COORDINADOR')->whereNumber('linea');

        // Las rutas de Empresas están más abajo, en su propio grupo (también entra LOGISTA)

        // Rutas web para la gestión de Formaciones (Editar, Actualizar y Eliminar)
        Route::get('/view/listadoFormacion', [FormacionController::class, 'index'])->name('formacion.index');
        Route::get('/view/formulario/crearFormacion', [FormacionController::class, 'crearFormulario'])->name('formacion.crearFormulario');
        Route::post('/view/formulario/crearFormacion', [FormacionController::class, 'store'])->name('formacion.store');
        Route::get('/view/formulario/editarFormacion/{id}', [FormacionController::class, 'editarFormacionFormulario'])->name('formacion.edit')->whereNumber('id');
        Route::put('/view/formulario/actualizarFormacion/{id}', [FormacionController::class, 'actualizarFormacionWeb'])->name('formacion.update')->whereNumber('id');
        Route::delete('/formacion/{id}', [FormacionController::class, 'eliminarFormacionWeb'])->name('formacion.destroy')->whereNumber('id');

        // Rutas web para la gestión de Presupuestos (Editar, Actualizar y Eliminar)
        Route::get('/view/listadoPresupuesto', [PresupuestoController::class, 'index'])->name('presupuesto.index');
        Route::get('/view/formulario/crearPresupuesto', [PresupuestoController::class, 'create'])->name('presupuesto.create');
        Route::post('/view/formulario/crearPresupuesto', [PresupuestoController::class, 'store'])->name('presupuesto.store');
        Route::get('/view/formulario/editarPresupuesto/{id}', [PresupuestoController::class, 'edit'])->name('presupuesto.edit')->whereNumber('id');
        Route::put('/view/formulario/actualizarPresupuesto/{id}', [PresupuestoController::class, 'update'])->name('presupuesto.update')->whereNumber('id');
        Route::delete('/presupuesto/{id}', [PresupuestoController::class, 'destroy'])->name('presupuesto.destroy')->whereNumber('id');
        Route::patch('/presupuesto/{presupuesto}/aceptar', [PresupuestoController::class, 'aceptar'])
            ->name('presupuesto.aceptar');

        Route::patch('/presupuesto/{presupuesto}/pagar', [PresupuestoController::class, 'pagar'])
            ->name('presupuesto.pagar');

        Route::patch('/presupuesto/{presupuesto}/cancelar', [PresupuestoController::class, 'cancelar'])
            ->name('presupuesto.cancelar');
        Route::get('/view/presupuesto/{id}', [PresupuestoController::class, 'ver'])->name('presupuesto.ver')->whereNumber('id');
        Route::get('/view/presupuesto/{id}/imprimir', [PresupuestoController::class, 'imprimir'])->name('presupuesto.imprimir')->whereNumber('id');
        Route::patch('/presupuesto/{presupuesto}/enviar', [PresupuestoController::class, 'enviar'])->name('presupuesto.enviar');
        Route::patch('/presupuesto/{presupuesto}/rechazar', [PresupuestoController::class, 'rechazar'])->name('presupuesto.rechazar');

        // Rutas para el módulo de Aulas
        Route::get('/aulas', [CursoController::class, 'crearTablaAula'])->name('aula.index');

        // Rutas para editar, actualizar y eliminar aulas
        Route::get('/aula/{id}/editar', [CursoController::class, 'editarAulaFormulario'])->name('aula.edit');
        Route::put('/aula/{id}', [CursoController::class, 'actualizarAula'])->name('aula.update');
        Route::delete('/aula/{id}', [CursoController::class, 'eliminarAula'])->name('aula.destroy');

        // Crear y guardar un aula desde el centro (el centro va en la URL)
        Route::get('/view/centro/{centro_id}/aula/crear', [CursoController::class, 'crearFormularioAula'])->name('aula.create')->whereNumber('centro_id');
        Route::post('/view/centro/{centro_id}/aula/guardar', [CursoController::class, 'guardarAula'])->name('aula.store')->whereNumber('centro_id');


        // Alumnos y docentes (solo administrador y coordinador; lo comprueba el controlador)
        Route::get('/view/alumnos', [AlumnoController::class, 'index'])->name('alumno.index');
        Route::get('/view/alumnos/{persona}', [AlumnoController::class, 'visualizar'])->name('alumno.visualizar')->whereNumber('persona');
        Route::get('/view/docentes', [DocenteController::class, 'index'])->name('docente.index');
        Route::get('/view/docentes/{persona}', [DocenteController::class, 'visualizar'])->name('docente.visualizar')->whereNumber('persona');

        // Comunicaciones FUNDAE
        Route::get('/view/comunicacionFundae', [ComunicacionFundaeController::class, 'index'])->name('fundae.index');
    });

    /*
    |----------------------------------------------------------------------
    | Peticiones de logística (el comercial no las ve)
    |----------------------------------------------------------------------
    */
    Route::middleware('rol:ADMINISTRADOR,COORDINADOR,LOGISTA')->group(function () {
        // Material que se queda el alumno: entregas y recibí firmado (FUNDAE)
        Route::get('/view/recibis', [MaterialAlumnosController::class, 'index'])->name('materialAlumnos.index');
        Route::get('/view/curso/{curso}/material-alumnos', [MaterialAlumnosController::class, 'ver'])->name('materialAlumnos.ver');
        Route::post('/view/curso/{curso}/material-alumnos', [MaterialAlumnosController::class, 'guardar'])->name('materialAlumnos.guardar');
        Route::get('/view/curso/{curso}/material-alumnos/recibi', [MaterialAlumnosController::class, 'imprimir'])->name('materialAlumnos.imprimir');
        Route::post('/view/curso/{curso}/material-alumnos/recibi', [MaterialAlumnosController::class, 'subirRecibi'])->name('materialAlumnos.recibi.subir');
        Route::get('/view/recibis/{id}', [MaterialAlumnosController::class, 'verRecibi'])->name('materialAlumnos.recibi.ver')->whereNumber('id');
        Route::delete('/view/recibis/{id}', [MaterialAlumnosController::class, 'borrarRecibi'])->name('materialAlumnos.recibi.borrar')->whereNumber('id');

        Route::get('/view/logistica', [PeticionesLogisticaController::class, 'index'])->name('logistica.index');
        Route::get('/peticionesLogistica/listar', [PeticionesLogisticaController::class, 'listarPeticionesLogistica']);
        Route::get('/peticionesLogistica/{id}', [PeticionesLogisticaController::class, 'obtenerPeticionLogisticaPorID']);
        Route::post('/peticionesLogistica', [PeticionesLogisticaController::class, 'agregarPeticionLogistica']);
        Route::put('/peticionesLogistica/{id}', [PeticionesLogisticaController::class, 'actualizarPeticionLogistica']);
        Route::delete('/peticionesLogistica/{id}', [PeticionesLogisticaController::class, 'eliminarPeticionLogistica']);
    });

    /*
    |----------------------------------------------------------------------
    | Empresas: entran todos, pero cada rol solo ve su tipo (lo filtra EmpresaController)
    |   ADMINISTRADOR todas · COORDINADOR formadoras y clientes · COMERCIAL clientes · LOGISTA proveedores
    |----------------------------------------------------------------------
    */
    Route::middleware('rol:ADMINISTRADOR,COORDINADOR,COMERCIAL,LOGISTA')->group(function () {
        Route::get('/view/listadoEmpresa', [EmpresaController::class, 'index'])->name('empresa.index');
        Route::get('/view/empresa/{empresa}', [EmpresaController::class, 'visualizarEmpresa'])->name('empresa.visualizar')->whereNumber('empresa');
        Route::get('/view/formulario/crearEmpresa', [EmpresaController::class, 'mostrarFormulario'])->name('empresa.create');
        Route::post('/view/formulario/crearEmpresa', [EmpresaController::class, 'agregarEmpresa'])->name('empresa.store');
        Route::get('/view/formulario/editarEmpresa/{id}', [EmpresaController::class, 'vistaEditar'])->name('empresa.editar')->whereNumber('id');
        Route::put('/view/formulario/actualizarEmpresa/{id}', [EmpresaController::class, 'actualizarEmpresaWeb'])->name('empresa.actualizar')->whereNumber('id');
        Route::delete('/empresa/{id}', [EmpresaController::class, 'eliminarEmpresaWeb'])->name('empresa.eliminar')->whereNumber('id');
    });

    /*
    |----------------------------------------------------------------------
    | Almacén: pedidos de cursos, traspasos, almacenes, artículos y movimientos (solo LOGISTA y ADMINISTRADOR)
    |----------------------------------------------------------------------
    */
    Route::middleware('rol:ADMINISTRADOR,LOGISTA')->group(function () {
        // Vistas
        Route::get('/view/pedidosLogistica', [PeticionesLogisticaController::class, 'vistaPedidos'])->name('pedidosLogistica.index');
        Route::get('/view/pedidosLogistica/{id}', [PeticionesLogisticaController::class, 'vistaPeticion'])->name('pedidosLogistica.visualizar')->whereNumber('id');
        Route::get('/view/traspasos', [PeticionesLogisticaController::class, 'vistaTraspasos'])->name('traspaso.index');
        Route::get('/view/traspasos/crear', [PeticionesLogisticaController::class, 'formularioTraspaso'])->name('traspaso.create');
        Route::post('/view/traspasos', [PeticionesLogisticaController::class, 'guardarTraspaso'])->name('traspaso.store');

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
        Route::get('/view/mantenimiento', [MantenimientoController::class, 'index'])->name('mantenimiento.index');
        Route::get('/view/unidades/{id}', [MantenimientoController::class, 'unidad'])->name('mantenimiento.unidad')->whereNumber('id');
        Route::post('/view/unidades/{id}/mantenimiento', [MantenimientoController::class, 'abrir'])->name('mantenimiento.abrir')->whereNumber('id');
        Route::post('/view/unidades/{id}/mantenimiento/terminar', [MantenimientoController::class, 'terminar'])->name('mantenimiento.terminar')->whereNumber('id');
        Route::post('/view/unidades/{id}/revision', [MantenimientoController::class, 'revisar'])->name('mantenimiento.revisar')->whereNumber('id');

        // Material libre por día (reservas de los pedidos pendientes)
        Route::get('/view/disponibilidad', [DisponibilidadController::class, 'index'])->name('disponibilidad.index');

        // Incidencias de las devoluciones (material dañado, incompleto o perdido)
        Route::get('/view/incidencias', [IncidenciaController::class, 'index'])->name('incidencia.index');
        Route::post('/view/incidencias/{id}/resolver', [IncidenciaController::class, 'resolver'])->name('incidencia.resolver')->whereNumber('id');

        // Almacenes: qué hay en cada uno, alta, edición y baja
        Route::get('/view/almacen', [AlmacenController::class, 'index'])->name('almacen.index');
        Route::get('/view/almacen/crear', [AlmacenController::class, 'crearFormulario'])->name('almacen.create');
        Route::post('/view/almacen', [AlmacenController::class, 'guardar'])->name('almacen.store');
        Route::get('/view/almacen/{id}/editar', [AlmacenController::class, 'editarFormulario'])->name('almacen.edit')->whereNumber('id');
        Route::put('/view/almacen/{id}', [AlmacenController::class, 'actualizar'])->name('almacen.update')->whereNumber('id');
        Route::delete('/view/almacen/{id}', [AlmacenController::class, 'eliminar'])->name('almacen.destroy')->whereNumber('id');

        // Artículos: el catálogo, por separado de los almacenes
        Route::get('/view/articulos', [ArticuloController::class, 'index'])->name('articulo.index');
        Route::get('/view/articulos/crear', [ArticuloController::class, 'crearFormulario'])->name('articulo.create');
        Route::post('/view/articulos', [ArticuloController::class, 'guardar'])->name('articulo.store');
        Route::get('/view/articulos/{id}', [ArticuloController::class, 'visualizar'])->name('articulo.visualizar')->whereNumber('id');
        Route::get('/view/articulos/{id}/editar', [ArticuloController::class, 'editarFormulario'])->name('articulo.edit')->whereNumber('id');
        Route::put('/view/articulos/{id}', [ArticuloController::class, 'actualizar'])->name('articulo.update')->whereNumber('id');
        Route::delete('/view/articulos/{id}', [ArticuloController::class, 'eliminar'])->name('articulo.destroy')->whereNumber('id');

        // Servir y devolver: desde los formularios (/view/...) y por la API (/peticionesLogistica/..., responde JSON)
        Route::post('/view/pedidosLogistica/{id}/servir', [PeticionesLogisticaController::class, 'servirPeticion'])->name('pedidosLogistica.servir')->whereNumber('id');
        Route::post('/view/pedidosLogistica/{id}/devolver', [PeticionesLogisticaController::class, 'devolverPeticion'])->name('pedidosLogistica.devolver')->whereNumber('id');
        Route::post('/view/pedidosLogistica/{id}/lineas/{linea}/articulo', [PeticionesLogisticaController::class, 'asignarArticulo'])->name('pedidosLogistica.asignarArticulo')->whereNumber(['id', 'linea']);
        Route::post('/view/pedidosLogistica/{id}/almacen', [PeticionesLogisticaController::class, 'cambiarAlmacen'])->name('pedidosLogistica.cambiarAlmacen')->whereNumber('id');
        Route::post('/peticionesLogistica/{id}/servir', [PeticionesLogisticaController::class, 'servirPeticion'])->whereNumber('id');
        Route::post('/peticionesLogistica/{id}/devolver', [PeticionesLogisticaController::class, 'devolverPeticion'])->whereNumber('id');

        // API JSON
        Route::get('/almacen/listar', [AlmacenController::class, 'listarAlmacenes']);
        Route::get('/almacen/{id}', [AlmacenController::class, 'obtenerAlmacenPorID'])->whereNumber('id');
        Route::get('/almacen/{id}/stock', [AlmacenController::class, 'stockAlmacen'])->whereNumber('id');
        Route::post('/almacen', [AlmacenController::class, 'agregarAlmacen']);
        Route::put('/almacen/{id}', [AlmacenController::class, 'actualizarAlmacen'])->whereNumber('id');
        Route::delete('/almacen/{id}', [AlmacenController::class, 'eliminarAlmacen'])->whereNumber('id');

        Route::get('/articulo/listar', [ArticuloController::class, 'listarArticulos']);
        Route::get('/articulo/bajoMinimo', [ArticuloController::class, 'articulosBajoMinimo']);
        Route::get('/articulo/{id}', [ArticuloController::class, 'obtenerArticuloPorID'])->whereNumber('id');
        Route::post('/articulo', [ArticuloController::class, 'agregarArticulo']);
        Route::put('/articulo/{id}', [ArticuloController::class, 'actualizarArticulo'])->whereNumber('id');
        Route::delete('/articulo/{id}', [ArticuloController::class, 'eliminarArticulo'])->whereNumber('id');
        Route::get('/articulo/{id}/unidades', [ArticuloController::class, 'listarUnidades'])->whereNumber('id');
        Route::put('/articulo/{id}/unidades/{unidadId}/estado', [ArticuloController::class, 'cambiarEstadoUnidad'])->whereNumber(['id', 'unidadId']);

        Route::get('/movimientoAlmacen/listar', [MovimientoAlmacenController::class, 'listarMovimientos']);
        Route::get('/movimientoAlmacen/{id}', [MovimientoAlmacenController::class, 'obtenerMovimientoPorID'])->whereNumber('id');
        Route::post('/movimientoAlmacen', [MovimientoAlmacenController::class, 'registrarMovimiento']);
    });

    // CRM comercial: contactos, seguimiento, encomienda, agenda
    Route::middleware('rol:ADMINISTRADOR,COMERCIAL')->group(function () {
        Route::get('/view/agenda', [\App\Http\Controllers\ComercialController::class, 'agenda'])->name('comercial.agenda');
        Route::post('/empresa/{empresa}/contactos', [\App\Http\Controllers\ComercialController::class, 'guardarContacto'])->name('empresa.contacto.store');
        Route::put('/empresa/{empresa}/contactos/{contacto}', [\App\Http\Controllers\ComercialController::class, 'guardarContacto'])->name('empresa.contacto.update');
        Route::delete('/empresa/{empresa}/contactos/{contacto}', [\App\Http\Controllers\ComercialController::class, 'borrarContacto'])->name('empresa.contacto.destroy');
        Route::post('/empresa/{empresa}/acciones', [\App\Http\Controllers\ComercialController::class, 'guardarAccion'])->name('empresa.accion.store');
        Route::patch('/accion-comercial/{accion}/hecha', [\App\Http\Controllers\ComercialController::class, 'hecha'])->name('comercial.accion.hecha');
        Route::post('/empresa/{empresa}/encomienda', [\App\Http\Controllers\ComercialController::class, 'encomienda'])->name('empresa.encomienda');
    });
    Route::middleware('rol:ADMINISTRADOR,COORDINADOR,COMERCIAL')->group(function () {
        Route::get('/empresa/{empresa}/encomienda', [\App\Http\Controllers\ComercialController::class, 'descargarEncomienda'])->name('empresa.encomienda.descargar');
    });
    Route::middleware('rol:ADMINISTRADOR')->group(function () {
        Route::get('/view/objetivos-comerciales', [\App\Http\Controllers\ComercialController::class, 'objetivos'])->name('comercial.objetivos');
        Route::post('/view/objetivos-comerciales', [\App\Http\Controllers\ComercialController::class, 'guardarObjetivos'])->name('comercial.objetivos.guardar');
    });

    // Facturas emitidas a clientes (LOGISTA no las ve)
    Route::middleware('rol:ADMINISTRADOR,COMERCIAL')->group(function () {
        // Pantallas de facturación
        Route::get('/view/facturas', [FacturacionController::class, 'index'])->name('facturacion.index');
        Route::get('/view/facturas/{id}', [FacturacionController::class, 'ver'])->name('facturacion.ver')->whereNumber('id');
        Route::get('/view/facturas/{id}/imprimir', [FacturacionController::class, 'imprimir'])->name('facturacion.imprimir')->whereNumber('id');
        Route::post('/view/facturas/curso/{curso}/empresa/{empresa}', [FacturacionController::class, 'crearCurso'])->name('facturacion.crearCurso')->whereNumber(['curso', 'empresa']);
        Route::post('/view/facturas/alquiler/{curso}', [FacturacionController::class, 'crearAlquiler'])->name('facturacion.crearAlquiler')->whereNumber('curso');
        Route::post('/view/facturas/cargos/{curso}', [FacturacionController::class, 'crearCargos'])->name('facturacion.crearCargos')->whereNumber('curso');
        Route::post('/view/facturas/{id}/emitir', [FacturacionController::class, 'emitir'])->name('facturacion.emitir')->whereNumber('id');
        Route::delete('/view/facturas/{id}', [FacturacionController::class, 'eliminar'])->name('facturacion.eliminar')->whereNumber('id');
        Route::post('/view/facturas/{id}/cobros', [FacturacionController::class, 'cobrar'])->name('facturacion.cobrar')->whereNumber('id');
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
    Route::middleware('rol:ADMINISTRADOR,LOGISTA')->group(function () {
        Route::get('/view/compras', [FacturaEmpresaProveedoraController::class, 'index'])->name('compra.index');
        Route::get('/view/compras/crear', [FacturaEmpresaProveedoraController::class, 'crearFormulario'])->name('compra.create');
        Route::post('/view/compras', [FacturaEmpresaProveedoraController::class, 'agregarFacturaProveedora'])->name('compra.store');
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

    // Créditos formativos FUNDAE (pantalla web): también el coordinador.
    // Van en /view/creditos para no chocar con la API JSON /credito
    Route::middleware('rol:ADMINISTRADOR,COORDINADOR,COMERCIAL')->group(function () {
        Route::get('/view/creditos', [CreditoFormativoController::class, 'index'])->name('credito.index');
        Route::get('/view/creditos/crear', [CreditoFormativoController::class, 'crearFormulario'])->name('credito.create');
        Route::post('/view/creditos', [CreditoFormativoController::class, 'guardarCredito'])->name('credito.store');
        Route::get('/view/creditos/{id}/editar', [CreditoFormativoController::class, 'editarFormulario'])->name('credito.edit')->whereNumber('id');
        Route::put('/view/creditos/{id}', [CreditoFormativoController::class, 'actualizarCreditoWeb'])->name('credito.update')->whereNumber('id');
        Route::delete('/view/creditos/{id}', [CreditoFormativoController::class, 'eliminarCreditoWeb'])->name('credito.destroy')->whereNumber('id');
    });


    // Trabajo del coordinador dentro del curso: FUNDAE, asistencia, cierre, diplomas y expediente
    Route::middleware('rol:ADMINISTRADOR,COORDINADOR')->group(function () {
        Route::patch('/curso/{curso}/fundae/{comunicacion}/enviada', [\App\Http\Controllers\CursoCoordinacionController::class, 'enviarComunicacion'])->name('curso.fundae.enviar');
        Route::post('/curso/{curso}/fundae', [\App\Http\Controllers\CursoCoordinacionController::class, 'nuevaComunicacion'])->name('curso.fundae.nueva');
        Route::delete('/curso/{curso}/fundae/{comunicacion}', [\App\Http\Controllers\CursoCoordinacionController::class, 'borrarComunicacion'])->name('curso.fundae.borrar');
        Route::get('/curso/{curso}/fundae/{comunicacion}/justificante', [\App\Http\Controllers\CursoCoordinacionController::class, 'verJustificante'])->name('curso.fundae.justificante');
        Route::post('/curso/{curso}/asistencia/{dia}', [\App\Http\Controllers\CursoCoordinacionController::class, 'guardarAsistencia'])->name('curso.asistencia.guardar')->whereNumber('dia');
        Route::post('/curso/{curso}/datos-alumnos', [\App\Http\Controllers\CursoCoordinacionController::class, 'guardarDatosAlumnos'])->name('curso.alumnos.datos');
        Route::post('/curso/{curso}/teleformacion', [\App\Http\Controllers\CursoCoordinacionController::class, 'guardarTeleformacion'])->name('curso.asistencia.teleformacion');
        Route::get('/view/curso/{curso}/hoja-firmas', [\App\Http\Controllers\CursoCoordinacionController::class, 'hojaFirmas'])->name('curso.firmas.hoja');
        Route::post('/curso/{curso}/firmas/{dia}', [\App\Http\Controllers\CursoCoordinacionController::class, 'subirFirmas'])->name('curso.firmas.subir')->whereNumber('dia');
        Route::get('/curso/{curso}/firmas/{dia}', [\App\Http\Controllers\CursoCoordinacionController::class, 'verFirmas'])->name('curso.firmas.ver')->whereNumber('dia');
        Route::post('/curso/{curso}/cerrar', [\App\Http\Controllers\CursoCoordinacionController::class, 'cerrar'])->name('curso.cerrar');
        Route::post('/curso/{curso}/reabrir', [\App\Http\Controllers\CursoCoordinacionController::class, 'reabrir'])->name('curso.reabrir');
        Route::post('/curso/{curso}/cancelar', [\App\Http\Controllers\CursoCoordinacionController::class, 'cancelar'])->name('curso.cancelar');
        Route::get('/view/curso/{curso}/diplomas', [\App\Http\Controllers\CursoCoordinacionController::class, 'diplomas'])->name('curso.diplomas');
        Route::post('/curso/{curso}/seguimiento-alumnos', [\App\Http\Controllers\CursoCoordinacionController::class, 'seguimientoAlumnos'])->name('curso.seguimiento');
        Route::post('/curso/{curso}/documentos', [\App\Http\Controllers\CursoCoordinacionController::class, 'subirDocumento'])->name('curso.documento.subir');
        Route::get('/curso/{curso}/documentos/{documento}', [\App\Http\Controllers\CursoCoordinacionController::class, 'verDocumento'])->name('curso.documento.ver');
        Route::delete('/curso/{curso}/documentos/{documento}', [\App\Http\Controllers\CursoCoordinacionController::class, 'borrarDocumento'])->name('curso.documento.borrar');
    });

    Route::middleware('rol:ADMINISTRADOR,COORDINADOR')->group(function () {

        // Personas
        Route::get('/view/persona', [PersonaController::class, 'index'])->name('persona.index');
        Route::get('/view/formularioPersona', [PersonaController::class, 'create'])->name('persona.crearFormulario');
        Route::get('/view/formularioPersona/crear', [PersonaController::class, 'create'])->name('persona.create');
        Route::post('/view/formularioPersona', [PersonaController::class, 'store'])->name('persona.store');
        Route::get('/view/formularioPersona/{id}/editar', [PersonaController::class, 'editarFormulario'])->name('persona.edit')->whereNumber('id');
        Route::post('/persona', [PersonaController::class, 'agregarPersona'])->name('persona.crearPersona');
        Route::put('/persona/{id}', [PersonaController::class, 'update'])->name('persona.update');
        Route::get('/persona/listar', [PersonaController::class, 'listarPersona']);
        Route::get('/persona/{id}', [PersonaController::class, 'obtenerUsuarioPorID']);
        Route::delete('/persona/{id}', [PersonaController::class, 'eliminarPersona']);

        // Alumnos del curso
        Route::get('/view/formulario/crearTablaAlumno/{id}', [CursoController::class, 'crearTablaPorAlumno'])->name('curso.crearTablaPorAlumno');
        Route::get('/curso/{curso}/alumnos', [CursoController::class, 'agregarAlumnos'])->name('curso.alumno.create');
        Route::post('/curso/{curso}/alumnos', [CursoController::class, 'guardarAlumnos'])->name('curso.alumno.store');
        Route::delete('/curso/{curso}/alumno/{cursoAlumno}', [CursoController::class, 'eliminarCursoAlumno'])->name('curso.alumno.destroy');
        Route::get('/persona/{curso}/crear', [PersonaController::class, 'create'])->name('persona.crear');
        Route::post('/curso/rolAlumno/{id}', [CursoController::class, 'agregarRolAlumno']);
        Route::post('/curso/CursoAlumno/{id}', [CursoController::class, 'agregarCursoAlumno']);

        // Docentes del curso
        Route::get('/view/formulario/crearTablaDocente/{id}', [CursoController::class, 'crearTablaPorDocente'])->name('curso.crearTablaPorDocente');
        Route::get('/curso/{curso}/docentes', [CursoController::class, 'agregarDocentes'])->name('curso.docente.create');
        Route::post('/curso/{curso}/docentes', [CursoController::class, 'guardarDocentes'])->name('curso.docente.store');
        Route::post('/curso/rolDocente/{id}', [CursoController::class, 'agregarRolDocente']);
        Route::post('/curso/CursoDocente/{id}', [CursoController::class, 'agregarCursoDocente']);

        // Listados de alumnos y docentes
        Route::get('/view/alumnos', [AlumnoController::class, 'index'])->name('alumno.index');
        Route::get('/view/alumnos/{persona}', [AlumnoController::class, 'visualizar'])->name('alumno.visualizar')->whereNumber('persona');
        Route::get('/view/docentes', [DocenteController::class, 'index'])->name('docente.index');
        Route::get('/view/docentes/{persona}', [DocenteController::class, 'visualizar'])->name('docente.visualizar')->whereNumber('persona');
    });
});
