<?php

namespace App\Http\Controllers;

use App\Models\Coste;
use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\Empresa;
use App\Models\EmpresaRLT;
use App\Models\Enums\EstadoPresupuesto;
use App\Models\GrupoEmpresa;
use App\Models\Presupuesto;
use App\Services\ComercialService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Empresas de un curso: precio pactado con cada una (tabla coste) e informe a la RLT (empresa_rlt).
 * Las empresas de los alumnos entran solas (CursoAlumno::booted); aquí se añaden las demás.
 */
class CursoEmpresaController extends Controller
{
    private const PESTANA = ['pestana' => 'empresas'];

    public function agregar(Request $request, Curso $curso, ComercialService $comercial)
    {
        $datos = $request->validate([
            'empresa_id'     => ['nullable', 'required_without:presupuesto_id', 'integer', Rule::exists('empresa', 'id')],
            'presupuesto_id' => ['nullable', 'integer', Rule::exists('presupuesto', 'id')],
        ], ['empresa_id.required_without' => 'Elige una empresa o un presupuesto aceptado.']);

        if (! empty($datos['presupuesto_id'])) {
            $presupuesto = Presupuesto::findOrFail($datos['presupuesto_id']);
            if (! in_array($presupuesto->estado_presupuesto, [EstadoPresupuesto::Aceptado, EstadoPresupuesto::Pagado], true)) {
                return $this->volver($curso)->with('error', 'Solo se añaden presupuestos aceptados.');
            }
            $comercial->vincularPresupuesto($curso, $presupuesto);

            return $this->volver($curso)->with('ok', $presupuesto->empresa?->nombre . ' añadida con el precio del presupuesto ' . $presupuesto->numero . '.');
        }

        GrupoEmpresa::firstOrCreate(['curso_id' => $curso->id, 'empresa_id' => $datos['empresa_id']]);
        Coste::firstOrCreate(['curso_id' => $curso->id, 'empresa_id' => $datos['empresa_id']], ['directos' => 0, 'indirectos' => 0, 'organizacion' => 0, 'salariales' => 0]);

        return $this->volver($curso)->with('ok', 'Empresa añadida al curso. Indica su precio.');
    }

    public function precio(Request $request, Curso $curso, Empresa $empresa)
    {
        $datos = $request->validate([
            'directos'     => 'required|numeric|min:0|max:99999999',
            'indirectos'   => 'required|numeric|min:0|max:99999999',
            'organizacion' => 'required|numeric|min:0|max:99999999',
            'salariales'   => 'nullable|numeric|min:0|max:99999999',
        ]);
        $datos['salariales'] ??= 0;

        GrupoEmpresa::firstOrCreate(['curso_id' => $curso->id, 'empresa_id' => $empresa->id]);
        Coste::updateOrCreate(['curso_id' => $curso->id, 'empresa_id' => $empresa->id], $datos);

        return $this->volver($curso)->with('ok', 'Precio de ' . $empresa->nombre . ' guardado.');
    }

    public function rlt(Request $request, Curso $curso, Empresa $empresa)
    {
        $datos = $request->validate([
            'informe_rlt'   => ['required', Rule::in(['SI', 'NO'])],
            'valor_informe' => ['nullable', 'required_if:informe_rlt,SI', Rule::in(['F', 'D'])],
            'fecha_dis'     => ['nullable', 'date'],
            'resuelto_15'   => ['nullable', Rule::in(['SI', 'NO'])],
        ], [
            'valor_informe.required_if' => 'Indica si el informe de la RLT es favorable o desfavorable.',
        ]);

        if ($datos['informe_rlt'] === 'NO') {
            $datos = ['informe_rlt' => 'NO', 'valor_informe' => null, 'fecha_dis' => null, 'resuelto_15' => null];
        } elseif ($datos['valor_informe'] === 'F') {
            $datos['fecha_dis'] = null;
            $datos['resuelto_15'] = null;
        }

        EmpresaRLT::updateOrCreate(['curso_id' => $curso->id, 'empresa_id' => $empresa->id], $datos);

        return $this->volver($curso)->with('ok', 'RLT de ' . $empresa->nombre . ' guardada.');
    }

    public function quitar(Curso $curso, Empresa $empresa)
    {
        if (CursoAlumno::where('curso_id', $curso->id)->where('empresa_id', $empresa->id)->exists()) {
            return $this->volver($curso)->with('error', $empresa->nombre . ' tiene alumnos en el curso: no se puede quitar.');
        }
        if (DB::table('factura_linea')->join('factura', 'factura.id', '=', 'factura_linea.factura_id')
            ->where('factura_linea.curso_id', $curso->id)->where('factura.empresa_id', $empresa->id)->exists()) {
            return $this->volver($curso)->with('error', 'Ya hay facturas de ' . $empresa->nombre . ' por este curso.');
        }

        DB::transaction(function () use ($curso, $empresa) {
            Coste::where('curso_id', $curso->id)->where('empresa_id', $empresa->id)->get()->each(function ($c) {
                $c->periodos()->delete();
                $c->delete();
            });
            EmpresaRLT::where('curso_id', $curso->id)->where('empresa_id', $empresa->id)->delete();
            GrupoEmpresa::where('curso_id', $curso->id)->where('empresa_id', $empresa->id)->delete();
        });

        return $this->volver($curso)->with('ok', $empresa->nombre . ' quitada del curso.');
    }

    private function volver(Curso $curso)
    {
        return redirect()->route('curso.visualizar', [$curso] + self::PESTANA);
    }
}
