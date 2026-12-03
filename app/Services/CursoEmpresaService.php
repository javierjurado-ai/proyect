<?php

namespace App\Services;

use App\Models\Coste;
use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\Empresa;
use App\Models\EmpresaRLT;
use App\Models\Enums\EstadoPresupuesto;
use App\Models\GrupoEmpresa;
use App\Models\Presupuesto;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Empresas de un curso: precio pactado con cada una (tabla coste) e informe a la RLT (empresa_rlt).
 * Las empresas de los alumnos entran solas (CursoAlumno::booted); aquí se añaden las demás.
 *
 * Las reglas de negocio que impiden una acción lanzan DomainException con un mensaje para el usuario;
 * cualquier otra excepción es un error técnico.
 */
class CursoEmpresaService
{
    public function __construct(
        private ComercialService $comercial,
        private BonificacionService $bonificacion,
    ) {}

    /* ------------------------------------------------------------------ */
    /*  Añadir empresas                                                    */
    /* ------------------------------------------------------------------ */

    // Añade la empresa de un presupuesto aceptado con su precio y devuelve el presupuesto
    public function agregarPresupuesto(Curso $curso, int $presupuestoId): Presupuesto
    {
        $presupuesto = Presupuesto::with('empresa')->findOrFail($presupuestoId);

        if (! in_array($presupuesto->estado_presupuesto, [EstadoPresupuesto::Aceptado, EstadoPresupuesto::Pagado], true)) {
            throw new DomainException('Solo se añaden presupuestos aceptados.');
        }

        $this->comercial->vincularPresupuesto($curso, $presupuesto);

        return $presupuesto;
    }

    // Añade una empresa sin precio (coste a cero, se indica después)
    public function agregarEmpresa(Curso $curso, int $empresaId): void
    {
        DB::transaction(function () use ($curso, $empresaId) {
            GrupoEmpresa::firstOrCreate(['curso_id' => $curso->id, 'empresa_id' => $empresaId]);
            Coste::firstOrCreate(
                ['curso_id' => $curso->id, 'empresa_id' => $empresaId],
                ['directos' => 0, 'indirectos' => 0, 'organizacion' => 0, 'salariales' => 0]
            );
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Precio y RLT                                                       */
    /* ------------------------------------------------------------------ */

    // $datos: directos, indirectos, organizacion y salariales (opcional).
    // Devuelve el cálculo de BonificacionService con lo guardado (errores y avisos de los límites de FUNDAE).
    // Se guarda aunque pase de los límites: lo que sobra no se bonifica y queda a cargo de la empresa.
    public function guardarPrecio(Curso $curso, Empresa $empresa, array $datos): array
    {
        if ($curso->cerrado_at) {
            throw new DomainException('El grupo está cerrado: reábrelo para cambiar el precio.');
        }

        $datos['salariales'] ??= 0;

        $coste = DB::transaction(function () use ($curso, $empresa, $datos) {
            GrupoEmpresa::firstOrCreate(['curso_id' => $curso->id, 'empresa_id' => $empresa->id]);

            return Coste::updateOrCreate(['curso_id' => $curso->id, 'empresa_id' => $empresa->id], $datos);
        });

        return $this->bonificacion->calcular($curso, $empresa, $coste);
    }

    // Sin informe no se guarda nada más; con informe favorable sobran la discrepancia y su resolución
    public function guardarRlt(Curso $curso, Empresa $empresa, array $datos): void
    {
        if ($datos['informe_rlt'] === 'NO') {
            $datos = ['informe_rlt' => 'NO', 'valor_informe' => null, 'fecha_dis' => null, 'resuelto_15' => null];
        } elseif ($datos['valor_informe'] === 'F') {
            $datos['fecha_dis'] = null;
            $datos['resuelto_15'] = null;
        }

        EmpresaRLT::updateOrCreate(['curso_id' => $curso->id, 'empresa_id' => $empresa->id], $datos);
    }

    /* ------------------------------------------------------------------ */
    /*  Quitar empresas                                                    */
    /* ------------------------------------------------------------------ */

    // Quita la empresa del curso con su coste (y periodos) y su RLT
    public function quitar(Curso $curso, Empresa $empresa): void
    {
        if (CursoAlumno::where('curso_id', $curso->id)->where('empresa_id', $empresa->id)->exists()) {
            throw new DomainException($empresa->nombre . ' tiene alumnos en el curso: no se puede quitar.');
        }
        if ($this->tieneFacturas($curso, $empresa)) {
            throw new DomainException('Ya hay facturas de ' . $empresa->nombre . ' por este curso.');
        }

        DB::transaction(function () use ($curso, $empresa) {
            Coste::where('curso_id', $curso->id)->where('empresa_id', $empresa->id)->get()->each(function ($c) {
                $c->periodos()->delete();
                $c->delete();
            });
            EmpresaRLT::where('curso_id', $curso->id)->where('empresa_id', $empresa->id)->delete();
            GrupoEmpresa::where('curso_id', $curso->id)->where('empresa_id', $empresa->id)->delete();
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    // ¿Hay alguna línea de factura de este curso en una factura de la empresa?
    private function tieneFacturas(Curso $curso, Empresa $empresa): bool
    {
        return DB::table('factura_linea')
            ->join('factura', 'factura.id', '=', 'factura_linea.factura_id')
            ->where('factura_linea.curso_id', $curso->id)
            ->where('factura.empresa_id', $empresa->id)
            ->exists();
    }
}
