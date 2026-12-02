<?php

namespace Database\Seeders\Concerns;

use App\Http\Controllers\PeticionesLogisticaController;
use App\Models\ArticuloSerie;
use App\Models\Curso;
use App\Models\Enums\EstadoSerie;
use App\Models\Enums\TipoMovimiento;
use App\Models\PeticionesLogistica;
use App\Models\Stock;
use App\Models\Usuario;
use App\Services\AlmacenService;
use Database\Seeders\AlmacenSeeder;
use Database\Seeders\PersonaSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Ayudas para los datos de prueba de logística.
 * Sirven y devuelven con los mismos métodos que la pantalla (PeticionesLogisticaController),
 * así que stock, unidades, movimientos, alquiler e incidencias cuadran como en uso real.
 * Requiere AyudasSeeder.
 */
trait PruebasLogistica
{
    protected int $almacen;
    protected int $coordinador;

    // Entra como la logista (servir y devolver registran quién lo hace)
    protected function prepararPruebas(): void
    {
        $logista = Usuario::where('persona_id', $this->personaId(PersonaSeeder::PERSONAL['logista'][5]))->firstOrFail();
        Auth::setUser($logista);

        $this->almacen = $this->almacenId(AlmacenSeeder::MADRID);
        $this->coordinador = $this->personaId(PersonaSeeder::PERSONAL['coordinador'][5]);
    }

    protected function yaCreado(string $marca): bool
    {
        return PeticionesLogistica::where('observaciones', 'like', $marca . '%')->exists();
    }

    // Cursos que aún no han terminado (si no hay, cualquiera), con y sin varias empresas
    protected function cursosParaPruebas(): \Illuminate\Support\Collection
    {
        $cursos = Curso::with('empresas')->has('empresas')->whereDate('fecha_fin', '>=', today())->orderBy('fecha_inicio')->get();

        return $cursos->count() >= 3 ? $cursos : Curso::with('empresas')->has('empresas')->orderBy('id')->get();
    }

    protected function crearPedido(Curso $curso, string $nota, int $diasNecesita, int $diasDevolucion, array $articulos, int $diasPedido = -3): PeticionesLogistica
    {
        $p = PeticionesLogistica::create([
            'curso_id'                  => $curso->id,
            'solicitante_id'            => $this->coordinador,
            'almacen_id'                => $this->almacen,
            'centro_id'                 => $curso->centro_id,
            'fecha'                     => $this->fecha($diasPedido),
            'fecha_necesaria'           => $this->fecha($diasNecesita),
            'fecha_devolucion_prevista' => $this->fecha($diasDevolucion),
            'estado'                    => 'PENDIENTE',
            'observaciones'             => mb_substr($nota, 0, 200),
        ]);

        foreach ($articulos as $codigo => $cantidad) {
            $p->peticionProductos()->create(['articulo_id' => $this->articuloId($codigo), 'cantidad' => $cantidad]);
        }

        return $p;
    }

    protected function servir(PeticionesLogistica $p, int $dias, array $datos = []): void
    {
        $this->llamarControlador('servirPeticion', $p, $datos);
        $this->fecharMovimientos($p, TipoMovimiento::SalidaCurso, $dias);
    }

    protected function devolver(PeticionesLogistica $p, int $dias, array $lineas, array $incidencias = []): void
    {
        $this->llamarControlador('devolverPeticion', $p, ['lineas' => $lineas, 'incidencias' => $incidencias]);
        $this->fecharMovimientos($p, TipoMovimiento::DevolucionCurso, $dias);
        $this->fecharMovimientos($p, TipoMovimiento::Baja, $dias);
        $hora = $this->fecha($dias) . ' 10:30:00';
        DB::table('incidencia')->where('peticiones_logistica_id', $p->id)->update(['fecha' => $hora]);
        DB::table('incidencia')->where('peticiones_logistica_id', $p->id)->whereNotNull('resuelta_at')->update(['resuelta_at' => $hora]);
        DB::table('mantenimiento')->whereIn('incidencia_id', DB::table('incidencia')->where('peticiones_logistica_id', $p->id)->pluck('id'))
            ->update(['fecha_inicio' => $this->fecha($dias)]);
    }

    // Llama al controlador como la pantalla, con respuesta JSON; cualquier error para el seeder
    protected function llamarControlador(string $metodo, PeticionesLogistica $p, array $datos): void
    {
        $request = Request::create('/', 'POST', $datos);
        $request->headers->set('Accept', 'application/json');
        app()->instance('request', $request);

        try {
            $respuesta = app(PeticionesLogisticaController::class)->$metodo($request, $p->id);
        } catch (ValidationException $e) {
            throw new RuntimeException("$metodo del pedido {$p->id}: " . json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
        }
        if ($respuesta->getStatusCode() >= 400) {
            throw new RuntimeException("$metodo del pedido {$p->id}: " . $respuesta->getContent());
        }
    }

    protected function fecharMovimientos(PeticionesLogistica $p, TipoMovimiento $tipo, int $dias): void
    {
        DB::table('movimiento_almacen')->where('peticiones_logistica_id', $p->id)->where('tipo', $tipo->value)
            ->update(['fecha' => $this->fecha($dias) . ' 10:00:00']);
    }

    protected function lineaDe(PeticionesLogistica $p, string $codigo)
    {
        return $p->peticionProductos()->where('articulo_id', $this->articuloId($codigo))->firstOrFail();
    }

    protected function unidadesServidas(PeticionesLogistica $p, string $codigo): array
    {
        return array_map('intval', DB::table('movimiento_almacen_linea as l')
            ->join('movimiento_almacen as m', 'm.id', '=', 'l.movimiento_almacen_id')
            ->where('m.peticiones_logistica_id', $p->id)->where('m.tipo', TipoMovimiento::SalidaCurso->value)
            ->where('l.articulo_id', $this->articuloId($codigo))->whereNotNull('l.articulo_serie_id')
            ->orderBy('l.articulo_serie_id')->pluck('l.articulo_serie_id')->all());
    }

    protected function disponibles(string $codigo): int
    {
        $articuloId = $this->articuloId($codigo);
        $conSerie = DB::table('articulo')->where('id', $articuloId)->value('controla_serie') === 'SI';

        return $conSerie
            ? ArticuloSerie::where('articulo_id', $articuloId)->where('almacen_id', $this->almacen)->where('estado', EstadoSerie::Disponible->value)->count()
            : (int) Stock::where('almacen_id', $this->almacen)->where('articulo_id', $articuloId)->value('cantidad');
    }

    // Unidades con nº de serie disponibles en Madrid; si faltan, alta con un ajuste
    protected function asegurarUnidades(string $codigo, int $minimo, string $prefijo, string $nota): void
    {
        $articuloId = $this->articuloId($codigo);
        $hay = $this->disponibles($codigo);
        if ($hay >= $minimo) {
            return;
        }

        $lineas = [];
        for ($i = 1; count($lineas) < $minimo - $hay; $i++) {
            $ns = sprintf('%s-%04d', $prefijo, $i);
            if (! ArticuloSerie::where('articulo_id', $articuloId)->where('numero_serie', $ns)->exists()) {
                $lineas[] = ['articulo_id' => $articuloId, 'cantidad' => 1, 'numero_serie' => $ns];
            }
        }

        app(AlmacenService::class)->registrarMovimiento([
            'tipo'               => TipoMovimiento::Ajuste,
            'almacen_destino_id' => $this->almacen,
            'persona_id'         => Auth::user()->persona_id,
            'observaciones'      => $nota . ': alta de unidades',
        ], $lineas);
    }

    protected function asegurarStock(string $codigo, int $minimo, string $nota): void
    {
        $hay = $this->disponibles($codigo);
        if ($hay >= $minimo) {
            return;
        }

        app(AlmacenService::class)->registrarMovimiento([
            'tipo'               => TipoMovimiento::Ajuste,
            'almacen_destino_id' => $this->almacen,
            'persona_id'         => Auth::user()->persona_id,
            'observaciones'      => $nota . ': reposición',
        ], [['articulo_id' => $this->articuloId($codigo), 'cantidad' => $minimo - $hay]]);
    }
}
