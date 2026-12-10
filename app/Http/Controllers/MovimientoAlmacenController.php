<?php

namespace App\Http\Controllers;

use App\Models\Enums\TipoMovimiento;
use App\Models\MovimientoAlmacen;
use App\Services\AlmacenService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

use Illuminate\Routing\Controller;
class MovimientoAlmacenController extends Controller
{
    public function __construct(private AlmacenService $almacenService)
    {
    }
    // Registrar una entrada de compra, traspaso, ajuste o baja.
    // Lineas: [{articulo_id, cantidad, coste_unitario?, articulo_serie_id? | numero_serie?}]
    public function registrarMovimiento(Request $request)
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in([
                TipoMovimiento::EntradaCompra->value,
                TipoMovimiento::Traspaso->value,
                TipoMovimiento::Ajuste->value,
                TipoMovimiento::Baja->value,
            ])],
            'almacen_origen_id'             => 'nullable|integer|exists:almacen,id',
            'almacen_destino_id'            => 'nullable|integer|exists:almacen,id',
            'proveedor_id'                  => 'nullable|integer|exists:empresa,id',
            'factura_empresa_proveedora_id' => 'nullable|integer|exists:factura_empresa_proveedora,id',
            'referencia'                    => 'nullable|string|max:45',
            'observaciones'                 => 'nullable|string|max:200',
            'lineas'                        => 'required|array|min:1',
            'lineas.*.articulo_id'          => 'required|integer|exists:articulo,id',
            'lineas.*.cantidad'             => 'required|integer|min:1',
            'lineas.*.coste_unitario'       => 'nullable|numeric|min:0',
            'lineas.*.articulo_serie_id'    => 'nullable|integer|exists:articulo_serie,id',
            'lineas.*.numero_serie'         => 'nullable|string|max:60',
        ], [
            'tipo.in' => 'Las salidas y devoluciones de cursos se registran desde la petición de logística.',
        ]);

        $lineas = $datos['lineas'];
        unset($datos['lineas']);
        $datos['persona_id'] = Auth::user()->persona_id;

        $movimiento = $this->almacenService->registrarMovimiento($datos, $lineas);

        return response()->json($movimiento, 201);
    }
}
