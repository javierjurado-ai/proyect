<?php

namespace App\Services;

use App\Models\Articulo;
use App\Models\ArticuloSerie;
use App\Models\Enums\EstadoSerie;
use App\Models\Enums\TipoMantenimiento;
use App\Models\Incidencia;
use App\Models\Mantenimiento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mantenimiento de equipos con nº de serie.
 *
 * Un parte abierto (fecha_fin NULL) = unidad EN_REPARACION: no se puede servir.
 * - Se abre a mano (revisión, reinstalación...) o al devolver con incidencia de daño.
 * - Al terminarlo la unidad vuelve a DISPONIBLE y se cierran sus incidencias en reparación.
 * - Al resolver la incidencia o dar de baja la unidad, el parte se cierra.
 * Revisión periódica: Articulo::revision_dias. Una unidad disponible la tiene pendiente
 * si su última revisión terminada (o su alta) es de hace más de esos días.
 */
class MantenimientoService
{
    public function abierto(ArticuloSerie $unidad): ?Mantenimiento
    {
        return Mantenimiento::where('articulo_serie_id', $unidad->id)->whereNull('fecha_fin')->latest('id')->first();
    }

    // Abre un parte y deja la unidad en reparación
    public function abrir(ArticuloSerie $unidad, array $datos, ?int $incidenciaId = null): Mantenimiento
    {
        return DB::transaction(function () use ($unidad, $datos, $incidenciaId) {
            $unidad = ArticuloSerie::lockForUpdate()->findOrFail($unidad->id);

            if (! $unidad->almacen_id) {
                throw ValidationException::withMessages(['unidad' => "La unidad {$unidad->numero_serie} no está en un almacén."]);
            }
            if ($unidad->estado === EstadoSerie::EnReparacion && $this->abierto($unidad)) {
                throw ValidationException::withMessages(['unidad' => "La unidad {$unidad->numero_serie} ya tiene un mantenimiento en curso."]);
            }
            if (! in_array($unidad->estado, [EstadoSerie::Disponible, EstadoSerie::EnReparacion], true)) {
                throw ValidationException::withMessages(['unidad' => "La unidad {$unidad->numero_serie} no está disponible."]);
            }

            $parte = Mantenimiento::create([
                'articulo_serie_id' => $unidad->id,
                'tipo'              => $datos['tipo'] ?? TipoMantenimiento::Revision->value,
                'descripcion'       => $datos['descripcion'] ?? null,
                'fecha_inicio'      => today(),
                'fecha_prevista'    => $datos['fecha_prevista'] ?? null,
                'proveedor_id'      => $datos['proveedor_id'] ?? null,
                'incidencia_id'     => $incidenciaId,
                'persona_id'        => Auth::user()->persona_id,
            ]);

            $unidad->update(['estado' => EstadoSerie::EnReparacion]);

            return $parte;
        });
    }

    // Termina el parte en curso (o registra uno si la unidad estaba en reparación sin parte) y la deja disponible
    public function terminar(ArticuloSerie $unidad, array $datos): Mantenimiento
    {
        return DB::transaction(function () use ($unidad, $datos) {
            $unidad = ArticuloSerie::lockForUpdate()->findOrFail($unidad->id);
            if ($unidad->estado !== EstadoSerie::EnReparacion) {
                throw ValidationException::withMessages(['unidad' => "La unidad {$unidad->numero_serie} no está en mantenimiento."]);
            }

            $parte = $this->abierto($unidad) ?? Mantenimiento::create([
                'articulo_serie_id' => $unidad->id,
                'tipo'              => TipoMantenimiento::Reparacion->value,
                'descripcion'       => 'Estaba en reparación sin parte abierto',
                'fecha_inicio'      => today(),
                'persona_id'        => Auth::user()->persona_id,
            ]);

            $parte->update([
                'fecha_fin'    => today(),
                'resultado'    => $datos['resultado'] ?? null,
                'coste'        => round((float) ($datos['coste'] ?? 0), 2),
                'proveedor_id' => $datos['proveedor_id'] ?? $parte->proveedor_id,
                'cerrado_por'  => Auth::user()->persona_id,
            ]);

            $unidad->update(['estado' => EstadoSerie::Disponible]);

            Incidencia::where('articulo_serie_id', $unidad->id)->whereNull('resuelta_at')
                ->update(['resuelta_at' => now(), 'resuelta_por' => Auth::user()->persona_id]);

            return $parte;
        });
    }

    // Revisión hecha en el momento, sin dejar la unidad fuera de servicio
    public function registrarRevision(ArticuloSerie $unidad, ?string $resultado = null): Mantenimiento
    {
        if (! in_array($unidad->estado, [EstadoSerie::Disponible, EstadoSerie::EnReparacion], true) || ! $unidad->almacen_id) {
            throw ValidationException::withMessages(['unidad' => "La unidad {$unidad->numero_serie} no está en un almacén."]);
        }

        return Mantenimiento::create([
            'articulo_serie_id' => $unidad->id,
            'tipo'              => TipoMantenimiento::Revision->value,
            'fecha_inicio'      => today(),
            'fecha_fin'         => today(),
            'resultado'         => $resultado ?: 'Revisada, todo correcto',
            'persona_id'        => Auth::user()->persona_id,
            'cerrado_por'       => Auth::user()->persona_id,
        ]);
    }

    // Cierra los partes en curso sin tocar el estado de la unidad (baja, incidencia resuelta...)
    public function cerrar(array $serieIds, string $resultado): void
    {
        if (! $serieIds) {
            return;
        }

        Mantenimiento::whereIn('articulo_serie_id', $serieIds)->whereNull('fecha_fin')->update([
            'fecha_fin'   => today(),
            'resultado'   => $resultado,
            'cerrado_por' => Auth::user()->persona_id,
        ]);
    }

    // Fecha en la que toca la próxima revisión (null si el artículo no tiene revisión periódica)
    public function proximaRevision(ArticuloSerie $unidad, ?Articulo $articulo = null, ?Carbon $ultima = null): ?Carbon
    {
        $articulo ??= $unidad->articulo;
        if (! $articulo?->revision_dias) {
            return null;
        }

        $ultima ??= Mantenimiento::where('articulo_serie_id', $unidad->id)->where('tipo', TipoMantenimiento::Revision->value)
            ->whereNotNull('fecha_fin')->max('fecha_fin');
        $desde = $ultima ? Carbon::parse($ultima) : ($unidad->fecha_alta ? Carbon::parse($unidad->fecha_alta) : today());

        return $desde->copy()->startOfDay()->addDays($articulo->revision_dias);
    }

    // Unidades disponibles con la revisión periódica vencida (o en los próximos $margen días)
    public function revisionesPendientes(int $margen = 0, ?array $almacenIds = null): Collection
    {
        $articulos = Articulo::whereNotNull('revision_dias')->where('revision_dias', '>', 0)->get()->keyBy('id');
        if ($articulos->isEmpty()) {
            return collect();
        }

        $unidades = ArticuloSerie::with(['articulo', 'almacen'])
            ->whereIn('articulo_id', $articulos->keys())
            ->where('estado', EstadoSerie::Disponible->value)
            ->whereNotNull('almacen_id')
            ->when($almacenIds, fn ($q) => $q->whereIn('almacen_id', $almacenIds))
            ->orderBy('numero_serie')->get();

        $ultimas = Mantenimiento::whereIn('articulo_serie_id', $unidades->pluck('id'))
            ->where('tipo', TipoMantenimiento::Revision->value)->whereNotNull('fecha_fin')
            ->selectRaw('articulo_serie_id, MAX(fecha_fin) AS ultima')->groupBy('articulo_serie_id')
            ->pluck('ultima', 'articulo_serie_id');

        $limite = today()->addDays($margen);

        return $unidades->map(function ($u) use ($articulos, $ultimas) {
            $u->proxima_revision = $this->proximaRevision($u, $articulos[$u->articulo_id], isset($ultimas[$u->id]) ? Carbon::parse($ultimas[$u->id]) : null);
            $u->ultima_revision = isset($ultimas[$u->id]) ? Carbon::parse($ultimas[$u->id]) : null;

            return $u;
        })->filter(fn ($u) => $u->proxima_revision && $u->proxima_revision->lte($limite))
            ->sortBy(fn ($u) => $u->proxima_revision)->values();
    }
}
