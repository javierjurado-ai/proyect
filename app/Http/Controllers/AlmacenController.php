<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Services\AlmacenGestionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * Vistas web de los almacenes.
 * (el catálogo de artículos va aparte, en ArticuloController; la lógica, en AlmacenGestionService)
 */
class AlmacenController extends Controller
{
    use Concerns\DatosUsuario;

    public function __construct(private AlmacenGestionService $almacenService) {}

    ///////////////////Listado y ficha////////////////////////

    // Almacén elegido (?almacen_id=): su stock y sus últimos movimientos, y la lista de todos los almacenes
    public function indice(Request $request)
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();

            return view('almacen.indice', compact('rol', 'nombre') + $this->almacenService->datosindice(
                (int) $request->query('almacen_id'),
                fn () => $this->misAlmacenes()->first()
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido cargar los almacenes.');
        }
    }

    ///////////////////Formulario de almacén////////////////////////

    public function crearFormulario()
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();

            return view('almacen.formulario', compact('rol', 'nombre') + $this->almacenService->desplegables());
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del almacén.');
        }
    }

    public function guardar(Request $request)
    {
        $datos = $this->validarWeb($request);

        try {
            $almacen = $this->almacenService->crear($datos);

            return redirect()->route('almacen.indice', ['almacen_id' => $almacen->id])
                ->with('exito', 'Almacén «' . $almacen->nombre . '» creado.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar el almacén.');
        }
    }

    public function editarFormulario($id)
    {
        $almacen = Almacen::findOrFail($id);

        try {
            [$rol, $nombre] = $this->rolYNombre();

            return view('almacen.formulario', compact('rol', 'nombre', 'almacen') + $this->almacenService->desplegables());
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del almacén.');
        }
    }

    public function actualizar(Request $request, $id)
    {
        $almacen = Almacen::findOrFail($id);
        $datos = $this->validarWeb($request);

        try {
            $this->almacenService->actualizar($almacen, $datos);

            return redirect()->route('almacen.indice', $almacen->activo ? ['almacen_id' => $almacen->id] : [])
                ->with('exito', 'Almacén «' . $almacen->nombre . '» actualizado.');
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['activo' => $e->getMessage()]);
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido actualizar el almacén.');
        }
    }

    public function eliminar($id)
    {
        $almacen = Almacen::findOrFail($id);
        $nombre = $almacen->nombre; // antes de borrar

        try {
            $this->almacenService->eliminar($almacen);

            return redirect()->route('almacen.indice')->with('exito', 'Almacén eliminado.');
        } catch (\DomainException $e) {
            return back()->withErrors(['almacen' => $e->getMessage()]);
        } catch (QueryException $e) {
            report($e);

            return back()->withErrors([
                'almacen' => "No se puede eliminar «{$nombre}»: tiene movimientos o peticiones. Puedes desactivarlo.",
            ]);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['almacen' => 'No se ha podido eliminar el almacén.']);
        }
    }

    ///////////////////Validación////////////////////////

    private function validarWeb(Request $request): array
    {
        $datos = $request->validate($this->reglas(), [
            'required'              => 'Este campo es obligatorio.',
            'max'                   => 'Máximo :max caracteres.',
            'centro_id.exists'      => 'El centro elegido no existe.',
            'responsable_id.exists' => 'La persona elegida no existe.',
        ]);
        $datos['activo'] = $request->boolean('activo');

        return $datos;
    }

    private function reglas(): array
    {
        return [
            'nombre'         => 'required|string|max:60',
            'direccion'      => 'required|string|max:150',
            'municipio'      => 'required|string|max:45',
            'provincia'      => 'required|string|max:45',
            'centro_id'      => 'nullable|integer|exists:centro,id',
            'responsable_id' => 'nullable|integer|exists:persona,id',
            'activo'         => 'sometimes|boolean',
        ];
    }

    ///////////////////Auxiliares////////////////////////

    // Error en un formulario o acción: se registra y se vuelve atrás conservando lo escrito
    private function errorAtras(Throwable $e, string $mensaje): RedirectResponse
    {
        report($e);

        return back()->withInput()->with('error', $mensaje);
    }

    // Error al cargar una página: 500 (redirigir atrás podría provocar un bucle)
    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
}