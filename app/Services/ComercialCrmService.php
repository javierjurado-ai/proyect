<?php

namespace App\Services;

use App\Http\Controllers\EmpresaController;
use App\Models\AccionComercial;
use App\Models\Empresa;
use App\Models\EmpresaContacto;
use App\Models\Enums\RolEmpresa;
use App\Models\ObjetivoComercial;
use App\Models\Presupuesto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * CRM del comercial: contactos de cada cliente, llamadas y visitas con su próxima acción,
 * contrato de encomienda, agenda y objetivo anual.
 *
 * (Lo de presupuestos y crédito sigue en ComercialService.)
 */
class ComercialCrmService
{
    private const DISCO = 'local';

    /* ------------------------------------------------------------------ */
    /*  Contactos                                                          */
    /* ------------------------------------------------------------------ */

    // Crea o actualiza el contacto. Si es el principal, los demás dejan de serlo
    public function guardarContacto(Empresa $empresa, ?EmpresaContacto $contacto, array $datos): void
    {
        DB::transaction(function () use ($empresa, $contacto, $datos) {
            if ($datos['principal']) {
                EmpresaContacto::where('empresa_id', $empresa->id)->update(['principal' => false]);
            }
            $contacto ? $contacto->update($datos) : $empresa->contactos()->create($datos);
        });
    }

    // Los presupuestos y acciones que lo tenían se quedan sin contacto
    public function borrarContacto(EmpresaContacto $contacto): void
    {
        DB::transaction(function () use ($contacto) {
            Presupuesto::where('contacto_id', $contacto->id)->update(['contacto_id' => null]);
            AccionComercial::where('contacto_id', $contacto->id)->update(['contacto_id' => null]);
            $contacto->delete();
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Seguimiento                                                        */
    /* ------------------------------------------------------------------ */

    // Apunta la acción; lo pendiente con la empresa queda hecho y, si no tenía comercial, pasa a ser suya
    public function guardarAccion(Empresa $empresa, array $datos, int $personaId): void
    {
        DB::transaction(function () use ($empresa, $datos, $personaId) {
            AccionComercial::where('empresa_id', $empresa->id)->whereNotNull('proxima_fecha')->whereNull('proxima_hecha_at')
                ->update(['proxima_hecha_at' => now()]);

            $empresa->accionesComerciales()->create($datos + ['persona_id' => $personaId]);

            if (! $empresa->comercial_id) {
                $empresa->update(['comercial_id' => $personaId]);
            }
        });
    }

    public function marcarHecha(AccionComercial $accion): void
    {
        $accion->update(['proxima_hecha_at' => now()]);
    }

    /* ------------------------------------------------------------------ */
    /*  Encomienda                                                         */
    /* ------------------------------------------------------------------ */

    // $datos: encomienda_fecha y encomienda_baja. El documento, si se sube, sustituye al anterior
    public function guardarEncomienda(Empresa $empresa, array $datos, ?UploadedFile $documento): void
    {
        unset($datos['encomienda_documento']);

        if (! $documento) {
            $empresa->update($datos);

            return;
        }

        $anterior = $empresa->encomienda_documento;
        $ruta     = $documento->store('encomiendas', self::DISCO);
        if ($ruta === false) {
            throw new RuntimeException('No se ha podido guardar el documento de encomienda.');
        }

        try {
            $empresa->update($datos + ['encomienda_documento' => $ruta]);
        } catch (Throwable $e) {
            // Sin guardar en la BD, el archivo nuevo sobra
            Storage::disk(self::DISCO)->delete($ruta);
            throw $e;
        }

        // El anterior solo se borra cuando el nuevo ya está guardado
        if ($anterior) {
            Storage::disk(self::DISCO)->delete($anterior);
        }
    }

    public function tieneEncomienda(Empresa $empresa): bool
    {
        return $empresa->encomienda_documento && Storage::disk(self::DISCO)->exists($empresa->encomienda_documento);
    }

    // Descarga como "encomienda-nombre-de-la-empresa.pdf"
    public function descargarEncomienda(Empresa $empresa): StreamedResponse
    {
        $ext = pathinfo($empresa->encomienda_documento, PATHINFO_EXTENSION);

        /** @var \Illuminate\Filesystem\FilesystemAdapter $disco */
        $disco = Storage::disk(self::DISCO);

        return $disco->download(
            $empresa->encomienda_documento,
            'encomienda-' . str($empresa->nombre)->slug() . '.' . $ext
        );
    }

    /* ------------------------------------------------------------------ */
    /*  Agenda                                                             */
    /* ------------------------------------------------------------------ */

    // Datos de la vista comercial.agenda: próximas acciones (30 días) por grupos y clientes olvidados.
    // $todos: las de todos los comerciales (administrador); si no, las suyas y las de sus empresas
    public function datosAgenda(string $rol, int $personaId, bool $todos): array
    {
        $pendientes = AccionComercial::with(['empresa:id,nombre,telefono', 'contacto', 'persona:id,nombre,primer_apellido'])
            ->whereNotNull('proxima_fecha')->whereNull('proxima_hecha_at')
            ->when(! $todos, fn($q) => $q->where(fn($w) => $w->where('persona_id', $personaId)
                ->orWhereIn('empresa_id', Empresa::where('comercial_id', $personaId)->select('id'))))
            ->whereDate('proxima_fecha', '<=', today()->addDays(30))
            ->orderBy('proxima_fecha')->get();

        $grupos = [
            'Atrasadas'    => $pendientes->filter(fn($a) => $a->proxima_fecha->lt(today())),
            'Hoy'          => $pendientes->filter(fn($a) => $a->proxima_fecha->isToday()),
            'Esta semana'  => $pendientes->filter(fn($a) => $a->proxima_fecha->gt(today()) && $a->proxima_fecha->lte(today()->addDays(7))),
            'Más adelante' => $pendientes->filter(fn($a) => $a->proxima_fecha->gt(today()->addDays(7))),
        ];

        // Clientes sin ningún contacto en 90 días
        $olvidados = Empresa::visiblesPara($rol)->conRol(RolEmpresa::Cliente)->where('activo', true)
            ->when(! $todos, fn($q) => $q->where('comercial_id', $personaId))
            ->where(fn($q) => $q->whereNull('estado_comercial')->orWhere('estado_comercial', '!=', 'PERDIDO'))
            ->whereDoesntHave('accionesComerciales', fn($q) => $q->where('fecha', '>=', now()->subDays(90)))
            ->withMax('accionesComerciales', 'fecha')
            ->orderBy('nombre')->limit(20)->get();

        return compact('grupos', 'olvidados', 'todos');
    }

    /* ------------------------------------------------------------------ */
    /*  Objetivos                                                          */
    /* ------------------------------------------------------------------ */

    // Datos de la vista comercial.objetivos
    public function datosObjetivos(int $anio): array
    {
        return [
            'anio'        => $anio,
            'comerciales' => EmpresaController::comerciales(),
            'objetivos'   => ObjetivoComercial::where('anio', $anio)->pluck('importe', 'persona_id'),
            'vendido'     => $this->vendidoPorComercial($anio),
        ];
    }

    // [persona_id => importe]. Vacío borra el objetivo; las personas que no son comerciales se ignoran
    public function guardarObjetivos(int $anio, array $importes): void
    {
        $validos = EmpresaController::comerciales()->keys();

        DB::transaction(function () use ($anio, $importes, $validos) {
            foreach ($importes as $personaId => $importe) {
                if (! $validos->contains((int) $personaId)) {
                    continue;
                }
                if ($importe === null || $importe === '') {
                    ObjetivoComercial::where(['persona_id' => $personaId, 'anio' => $anio])->delete();
                } else {
                    ObjetivoComercial::updateOrCreate(['persona_id' => $personaId, 'anio' => $anio], ['importe' => $importe]);
                }
            }
        });
    }

    // Aceptado en el año por cada comercial (quien está asignado al presupuesto): [persona_id => importe]
    public function vendidoPorComercial(int $anio): Collection
    {
        return DB::table('presupuesto')
            ->join('presupuesto_persona', 'presupuesto_persona.presupuesto_id', '=', 'presupuesto.id')
            ->whereIn('presupuesto.estado_presupuesto', ['ACEPTADO', 'PAGADO'])
            ->whereYear(DB::raw('COALESCE(presupuesto.fecha_respuesta, presupuesto.fecha_bonificado)'), $anio)
            ->groupBy('presupuesto_persona.persona_id')
            ->selectRaw('presupuesto_persona.persona_id, SUM(presupuesto.importe_bonificado) total')
            ->pluck('total', 'persona_id');
    }
}
