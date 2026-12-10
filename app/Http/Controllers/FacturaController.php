<?php

namespace App\Http\Controllers;

use App\Services\FacturaService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * API de facturas (JSON). La lógica, en FacturaService.
 *
 * Las validaciones van fuera del try (Laravel devuelve el 422 con los errores como siempre).
 * Las reglas de negocio llegan como DomainException con el status en el código.
 */
class FacturaController extends Controller
{
    public function __construct(private FacturaService $facturas) {}

    ///////////////////Facturas////////////////////////

    // ?estado=, ?empresa_id=, ?curso_id=, ?anio=
    public function listarFacturas(Request $request)
    {
        try {
            return response()->json($this->facturas->listar($request->only('estado', 'empresa_id', 'curso_id', 'anio')));
        } catch (Throwable $e) {
            return $this->error($e, 'No se han podido listar las facturas.');
        }
    }

    // Factura con líneas y cobros
    public function obtenerFacturaPorID($id)
    {
        try {
            return response()->json($this->facturas->obtener($id));
        } catch (Throwable $e) {
            return $this->error($e, 'No se ha podido obtener la factura.');
        }
    }

    // Factura en BORRADOR con sus líneas
    public function agregarFactura(Request $request)
    {
        $datos = $request->validate(FacturaService::reglasFactura());

        try {
            return response()->json($this->facturas->crear($datos), 201);
        } catch (Throwable $e) {
            return $this->error($e, 'No se ha podido crear la factura.');
        }
    }

    // Actualiza un BORRADOR (sustituye todas sus líneas)
    public function actualizarFactura(Request $request, $id)
    {
        // Las reglas dependen de la factura (las rectificativas admiten cantidades negativas)
        try {
            $reglas = $this->facturas->reglasActualizacion($id);
        } catch (Throwable $e) {
            return $this->error($e, 'No se ha podido actualizar la factura.');
        }

        $datos = $request->validate($reglas);

        try {
            return response()->json($this->facturas->actualizar($id, $datos));
        } catch (Throwable $e) {
            return $this->error($e, 'No se ha podido actualizar la factura.');
        }
    }

    // Solo BORRADOR
    public function eliminarFactura($id)
    {
        try {
            $this->facturas->eliminar($id);
        } catch (Throwable $e) {
            return $this->error($e, 'No se ha podido eliminar la factura.');
        }

        return response()->json(['mensaje' => 'Factura eliminada']);
    }

    ///////////////////Emisión y rectificativas////////////////////////

    public function emitirFactura(Request $request, $id)
    {
        $datos = $request->validate(['fecha_emision' => 'nullable|date']);

        try {
            return response()->json($this->facturas->emitir($id, $datos['fecha_emision'] ?? null));
        } catch (Throwable $e) {
            return $this->error($e, 'No se ha podido emitir la factura.');
        }
    }

    public function rectificarFactura(Request $request, $id)
    {
        $datos = $request->validate(FacturaService::reglasRectificar());

        try {
            return response()->json($this->facturas->rectificar($id, $datos), 201);
        } catch (Throwable $e) {
            return $this->error($e, 'No se ha podido crear la rectificativa.');
        }
    }

    ///////////////////Cobros////////////////////////

    public function registrarCobro(Request $request, $id)
    {
        $datos = $request->validate(FacturaService::reglasCobro());

        try {
            return response()->json($this->facturas->registrarCobro($id, $datos), 201);
        } catch (Throwable $e) {
            return $this->error($e, 'No se ha podido registrar el cobro.');
        }
    }

    public function eliminarCobro($id, $cobroId)
    {
        try {
            $factura = $this->facturas->eliminarCobro($id, $cobroId);
        } catch (Throwable $e) {
            return $this->error($e, 'No se ha podido eliminar el cobro.');
        }

        return response()->json(['mensaje' => 'Cobro eliminado', 'factura' => $factura]);
    }

    ///////////////////Alquiler y cargos////////////////////////

    public function alquileresPendientes()
    {
        try {
            return response()->json($this->facturas->alquileresPendientes());
        } catch (Throwable $e) {
            return $this->error($e, 'No se han podido calcular los alquileres pendientes.');
        }
    }

    public function facturarAlquiler(Request $request, $cursoId)
    {
        $datos = $request->validate(FacturaService::reglasAlquilerCargos());

        try {
            return response()->json($this->facturas->facturarAlquiler($cursoId, $datos), 201);
        } catch (Throwable $e) {
            return $this->error($e, 'No se ha podido facturar el alquiler.');
        }
    }

    public function cargosPendientes()
    {
        try {
            return response()->json($this->facturas->cargosPendientes());
        } catch (Throwable $e) {
            return $this->error($e, 'No se han podido calcular los cargos pendientes.');
        }
    }

    public function facturarCargos(Request $request, $cursoId)
    {
        $datos = $request->validate(FacturaService::reglasAlquilerCargos());

        try {
            return response()->json($this->facturas->facturarCargos($cursoId, $datos), 201);
        } catch (Throwable $e) {
            return $this->error($e, 'No se han podido facturar los cargos.');
        }
    }

    ///////////////////Pendiente de facturar y series////////////////////////

    public function pendientesFacturar()
    {
        try {
            return response()->json($this->facturas->pendientesFacturar());
        } catch (Throwable $e) {
            return $this->error($e, 'No se ha podido calcular lo pendiente de facturar.');
        }
    }

    public function listarSeries()
    {
        try {
            return response()->json($this->facturas->listarSeries());
        } catch (Throwable $e) {
            return $this->error($e, 'No se han podido listar las series.');
        }
    }

    // Serie nueva (p. ej. F y R de cada año nuevo)
    public function agregarSerie(Request $request)
    {
        $datos = $request->validate(FacturaService::reglasSerie($request->input('anio')), [
            'codigo.unique' => 'Ya existe esa serie para ese año.',
        ]);

        try {
            return response()->json($this->facturas->crearSerie($datos), 201);
        } catch (Throwable $e) {
            return $this->error($e, 'No se ha podido crear la serie.');
        }
    }

    ///////////////////Auxiliares////////////////////////

    // Regla de negocio → su mensaje y su status (404, 409, 422); error técnico → se registra y 500
    private function error(Throwable $e, string $mensaje): JsonResponse
    {
        if ($e instanceof DomainException) {
            $status = $e->getCode() >= 400 && $e->getCode() < 500 ? $e->getCode() : 422;

            return response()->json(['mensaje' => $e->getMessage()], $status);
        }

        report($e);

        return response()->json(['mensaje' => $mensaje], 500);
    }
}