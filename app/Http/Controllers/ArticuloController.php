<?php

namespace App\Http\Controllers;

use App\Models\Articulo;
use App\Models\Enums\AlquilerPor;
use App\Models\Enums\LOPD;
use App\Models\Enums\TipoArticulo;
use App\Models\Enums\UnidadArticulo;
use App\Services\ArticuloGestionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * Vistas web del catálogo de artículos.
 * (lo que hay en cada almacén va aparte, en AlmacenController; la lógica, en ArticuloGestionService)
 */
class ArticuloController extends Controller
{
    use Concerns\DatosUsuario;

    public function __construct(private ArticuloGestionService $articuloService) {}

    ///////////////////Listado y ficha////////////////////////

    // Catálogo con su stock total (?buscar=, ?tipo=, ?estado=activos|inactivos|todos)
    public function indice(Request $request)
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();

            return view('articulo.indice', compact('rol', 'nombre') + $this->articuloService->datosindice(
                trim((string) $request->query('buscar', '')),
                (string) $request->query('tipo', ''),
                (string) $request->query('estado', 'activos'),
                // Filtros nuevos de la barra (proveedor, almacen_id, stock, serie)
                $this->articuloService->filtrosDe($request)
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el catálogo de artículos.');
        }
    }

    // Ficha del artículo: sus datos, cuánto hay en cada almacén y sus unidades con nº de serie
    public function visualizar($id)
    {
        $articulo = Articulo::findOrFail($id);

        try {
            [$rol, $nombre] = $this->rolYNombre();

            return view('articulo.visualizar', compact('rol', 'nombre') + $this->articuloService->datosFicha($articulo));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la ficha del artículo.');
        }
    }

    ///////////////////Formulario de artículo////////////////////////

    public function crearFormulario()
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();

            return view('articulo.formulario', compact('rol', 'nombre') + $this->articuloService->desplegables());
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del artículo.');
        }
    }

    public function guardar(Request $request)
    {
        $datos = $this->validarWeb($request);

        try {
            $articulo = $this->articuloService->crear($datos);

            return redirect()->route('articulo.visualizar', $articulo->id)
                ->with('exito', 'Artículo «' . $articulo->nombre . '» creado. El stock entra registrando una compra o un ajuste.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar el artículo.');
        }
    }

    public function editarFormulario($id)
    {
        $articulo = Articulo::findOrFail($id);

        try {
            [$rol, $nombre] = $this->rolYNombre();

            return view('articulo.formulario', compact('rol', 'nombre', 'articulo') + $this->articuloService->desplegables());
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del artículo.');
        }
    }

    public function actualizar(Request $request, $id)
    {
        $articulo = Articulo::findOrFail($id);
        $datos = $this->validarWeb($request, $articulo->id);

        try {
            $this->articuloService->actualizar($articulo, $datos);

            return redirect()->route('articulo.visualizar', $articulo->id)
                ->with('exito', 'Artículo «' . $articulo->nombre . '» actualizado.');
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['controla_serie' => $e->getMessage()]);
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido actualizar el artículo.');
        }
    }

    public function eliminar($id)
    {
        $articulo = Articulo::findOrFail($id);
        $nombre = $articulo->nombre; // antes de borrar

        try {
            $this->articuloService->eliminar($articulo);

            return redirect()->route('articulo.indice')->with('exito', 'Artículo eliminado.');
        } catch (\DomainException $e) {
            return back()->withErrors(['articulo' => $e->getMessage()]);
        } catch (QueryException $e) {
            report($e);

            return back()->withErrors([
                'articulo' => "No se puede eliminar «{$nombre}»: tiene movimientos, unidades o peticiones. Puedes desactivarlo.",
            ]);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['articulo' => 'No se ha podido eliminar el artículo.']);
        }
    }

    ///////////////////Validación////////////////////////

    private function validarWeb(Request $request, ?int $id = null): array
    {
        $reglas = $this->reglas($id);
        // En el formulario estos campos siempre se envían
        // (en la API son opcionales: 'sometimes' → 'required')
        foreach (['unidad', 'retornable', 'controla_serie', 'precio_coste', 'tipo_iva', 'stock_minimo'] as $campo) {
            $lista = is_array($reglas[$campo]) ? $reglas[$campo] : explode('|', $reglas[$campo]);
            $reglas[$campo] = array_map(fn ($r) => $r === 'sometimes' ? 'required' : $r, $lista);
        }

        $datos = $request->validate($reglas, [
            'required'                     => 'Este campo es obligatorio.',
            'max'                          => 'Máximo :max caracteres.',
            'numeric'                      => 'Debe ser un número.',
            'integer'                      => 'Debe ser un número entero.',
            'min'                          => 'No puede ser negativo.',
            // Con Rule::enum el mensaje genérico 'enum' no sirve: hay que poner el campo delante
            'tipo.enum'                    => 'El tipo elegido no es válido.',
            'unidad.enum'                  => 'La unidad elegida no es válida.',
            'retornable.enum'              => 'Elige Sí o No.',
            'controla_serie.enum'          => 'Elige Sí o No.',
            'alquiler_por.enum'            => 'Elige por curso o por día.',
            'codigo.unique'                => 'Ya hay otro artículo con ese código.',
            'proveedor_habitual_id.exists' => 'El proveedor elegido no existe.',
        ]);
        $datos['codigo'] = strtoupper(trim($datos['codigo']));
        $datos['activo'] = $request->boolean('activo');

        return $datos;
    }

    private function reglas(?int $id = null): array
    {
        return [
            'codigo'                => ['required', 'string', 'max:20', Rule::unique('articulo', 'codigo')->ignore($id)],
            'nombre'                => 'required|string|max:100',
            'descripcion'           => 'nullable|string|max:300',
            'tipo'                  => ['required', Rule::enum(TipoArticulo::class)],
            'unidad'                => ['sometimes', Rule::enum(UnidadArticulo::class)],
            'retornable'            => ['sometimes', Rule::enum(LOPD::class)],
            'controla_serie'        => ['sometimes', Rule::enum(LOPD::class)],
            'precio_coste'          => 'sometimes|numeric|min:0',
            'precio_venta'          => 'nullable|numeric|min:0',
            'precio_alquiler'       => 'nullable|numeric|min:0',
            'alquiler_por'          => ['sometimes', Rule::enum(AlquilerPor::class)],
            'tipo_iva'              => 'sometimes|numeric|min:0|max:100',
            'stock_minimo'          => 'sometimes|integer|min:0',
            'revision_dias'         => 'nullable|integer|min:1|max:3650',
            'proveedor_habitual_id' => 'nullable|integer|exists:empresa,id',
            'activo'                => 'sometimes|boolean',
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