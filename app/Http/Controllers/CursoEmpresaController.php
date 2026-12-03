<?php

namespace App\Http\Controllers;

use App\Models\Curso;
use App\Models\Empresa;
use App\Services\CursoEmpresaService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * Empresas de un curso (la lógica, en CursoEmpresaService): precio pactado con cada una
 * e informe a la RLT. Las empresas de los alumnos entran solas; aquí se añaden las demás.
 *
 * Las validaciones van fuera del try: si no, el catch (Throwable) se tragaría la
 * ValidationException y el usuario vería un error genérico en vez de los errores del formulario.
 */
class CursoEmpresaController extends Controller
{
    public function __construct(private CursoEmpresaService $cursoEmpresa) {}

    ///////////////////Añadir empresas////////////////////////

    // Una empresa suelta o la de un presupuesto aceptado (con su precio)
    public function agregar(Request $request, Curso $curso)
    {
        $datos = $request->validate([
            'empresa_id'     => ['nullable', 'required_without:presupuesto_id', 'integer', Rule::exists('empresa', 'id')],
            'presupuesto_id' => ['nullable', 'integer', Rule::exists('presupuesto', 'id')],
        ], ['empresa_id.required_without' => 'Elige una empresa o un presupuesto aceptado.']);

        try {
            if (! empty($datos['presupuesto_id'])) {
                $presupuesto = $this->cursoEmpresa->agregarPresupuesto($curso, (int) $datos['presupuesto_id']);

                return $this->volver($curso, $presupuesto->empresa?->nombre . ' añadida con el precio del presupuesto ' . $presupuesto->numero . '.');
            }

            $this->cursoEmpresa->agregarEmpresa($curso, (int) $datos['empresa_id']);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'No se ha podido añadir la empresa al curso.');
        }

        return $this->volver($curso, 'Empresa añadida al curso. Indica su precio.');
    }

    ///////////////////Precio y RLT////////////////////////

    public function precio(Request $request, Curso $curso, Empresa $empresa)
    {
        $datos = $request->validate([
            'directos'     => 'required|numeric|min:0|max:99999999',
            'indirectos'   => 'required|numeric|min:0|max:99999999',
            'organizacion' => 'required|numeric|min:0|max:99999999',
            'salariales'   => 'nullable|numeric|min:0|max:99999999',
        ]);

        try {
            $calculo = $this->cursoEmpresa->guardarPrecio($curso, $empresa, $datos);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'No se ha podido guardar el precio de ' . $empresa->nombre . '.');
        }

        // Fuera de los límites de FUNDAE: se guarda, pero se avisa de lo que no se puede declarar
        if ($calculo['errores']) {
            return $this->volver($curso, null, 'Precio de ' . $empresa->nombre . ' guardado, pero FUNDAE no lo admite así: '
                . implode(' ', $calculo['errores']));
        }

        $mensaje = 'Precio de ' . $empresa->nombre . ' guardado. Bonificable: '
            . number_format($calculo['bonificable'], 2, ',', '.') . ' €.';

        return $this->volver($curso, $calculo['avisos'] ? $mensaje . ' ' . implode(' ', $calculo['avisos']) : $mensaje);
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

        try {
            $this->cursoEmpresa->guardarRlt($curso, $empresa, $datos);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'No se ha podido guardar la RLT de ' . $empresa->nombre . '.');
        }

        return $this->volver($curso, 'RLT de ' . $empresa->nombre . ' guardada.');
    }

    ///////////////////Quitar empresas////////////////////////

    public function quitar(Curso $curso, Empresa $empresa)
    {
        try {
            $this->cursoEmpresa->quitar($curso, $empresa);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'No se ha podido quitar ' . $empresa->nombre . ' del curso.');
        }

        return $this->volver($curso, $empresa->nombre . ' quitada del curso.');
    }

    ///////////////////Auxiliares////////////////////////

    // Vuelve a la pestaña de empresas del curso con un mensaje de éxito o de error
    private function volver(Curso $curso, ?string $ok, ?string $error = null)
    {
        return redirect()->route('curso.visualizar', [$curso, 'pestana' => 'empresas'])
            ->with($error ? 'error' : 'ok', $error ?? $ok);
    }

    // Error en una acción: regla de negocio (DomainException) → su mensaje; error técnico → se registra y mensaje genérico
    private function errorAccion(Throwable $e, Curso $curso, string $mensaje)
    {
        if ($e instanceof DomainException) {
            return $this->volver($curso, null, $e->getMessage());
        }

        report($e);

        return $this->volver($curso, null, $mensaje);
    }
}
