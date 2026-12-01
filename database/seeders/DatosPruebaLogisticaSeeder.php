<?php

namespace Database\Seeders;

use App\Models\MovimientoAlmacen;
use App\Models\PeticionesLogistica;
use Database\Seeders\Concerns\AyudasSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Todo lo necesario para ver funcionando la parte de logística:
 * alquiler de material, albaranes, incidencias, mantenimiento, reservas por fechas y material de alumnos.
 *
 *   php artisan db:seed --class=DatosPruebaLogisticaSeeder
 *
 * Antes hay que ejecutar en MySQL todos los scripts de database/sql/.
 * Se puede ejecutar varias veces: lo que ya está creado no se repite.
 */
class DatosPruebaLogisticaSeeder extends Seeder
{
    use AyudasSeeder;

    // Tarifas de alquiler de prueba (solo se ponen si el artículo no tiene ya una)
    private const TARIFAS = [
        'EQ-PORT'   => [5.00, 'DIA'],
        'EQ-TABLET' => [3.00, 'DIA'],
        'EQ-PROY'   => [35.00, 'CURSO'],
        'OT-EPI'    => [2.00, 'DIA'],
        'MO-PIZ'    => [15.00, 'CURSO'],
    ];

    public function run(): void
    {
        $this->comprobarBaseDeDatos();

        // 1. Tarifas de alquiler
        foreach (self::TARIFAS as $codigo => [$precio, $por]) {
            DB::table('articulo')->where('codigo', $codigo)->whereNull('precio_alquiler')
                ->update(['precio_alquiler' => $precio, 'alquiler_por' => $por]);
        }
        $this->command?->info('Tarifas de alquiler: portátil 5 €/día, tablet 3 €/día, proyector 35 €/curso, kit EPI 2 €/día, pizarra 15 €/curso.');

        // 2. Incidencias (sus pedidos ya salen con alquiler, porque se sirven con tarifa)
        $this->call(IncidenciaSeeder::class);

        // 3. Mantenimiento (antes que las reservas, para que cuenten los equipos en el taller)
        $this->call(MantenimientoSeeder::class);

        // 4. Reservas por fechas
        $this->call(ReservasSeeder::class);

        // 5. Material que se queda el alumno (entregas y recibí)
        $this->call(MaterialAlumnosSeeder::class);

        // 6. Un albarán firmado de ejemplo
        $this->albaranFirmado();

        $this->command?->newLine();
        $this->command?->info('Listo. Entra como logista (usuario "logista") y mira:');
        $this->command?->line('  · Pedidos: los marcados "Datos de prueba…" (columna Alquiler, albaranes, incidencias, "Faltan N para sus fechas").');
        $this->command?->line('  · Incidencias: en reparación y cargos sin facturar.');
        $this->command?->line('  · Disponibilidad: casillas rojas en las fechas de R1/R2, R4 y R5/R6.');
        $this->command?->line('  · Mantenimiento: 2 equipos en curso (uno retrasado), revisiones pendientes e historial.');
        $this->command?->line('  · Recibís (también como coordinador): un curso completo, otro a medias y el resto pendientes.');
        $this->command?->line('  · Artículos → Portátil: tarifa, revisión cada 90 días; pincha un nº de serie para ver su historial.');
    }

    private function comprobarBaseDeDatos(): void
    {
        $faltan = collect([
            '2026_12_01_alquiler_material.sql' => Schema::hasColumn('articulo', 'precio_alquiler') && Schema::hasColumn('factura_linea', 'peticiones_logistica_id'),
            '2026_12_01_albaranes.sql'         => Schema::hasColumn('movimiento_almacen', 'documento_firmado'),
            '2026_12_01_incidencias.sql'       => Schema::hasTable('incidencia') && Schema::hasColumn('peticion_producto', 'cantidad_perdida'),
            '2026_12_01_mantenimiento.sql'     => Schema::hasTable('mantenimiento') && Schema::hasColumn('articulo', 'revision_dias'),
            '2026_12_01_material_alumnos.sql'  => Schema::hasTable('entrega_material') && Schema::hasTable('recibi_material'),
        ])->reject()->keys();

        if ($faltan->isNotEmpty()) {
            throw new RuntimeException('Antes ejecuta en MySQL (database/sql/): ' . $faltan->implode(', '));
        }
    }

    // Marca como firmado el albarán de entrega del pedido A de incidencias
    private function albaranFirmado(): void
    {
        $pedido = PeticionesLogistica::where('observaciones', 'like', IncidenciaSeeder::MARCA . ' (A)%')->first();
        $salida = $pedido ? MovimientoAlmacen::where('peticiones_logistica_id', $pedido->id)->where('tipo', 'SALIDA_CURSO')->first() : null;
        if (! $salida || $salida->documento_firmado) {
            return;
        }

        $ruta = 'albaranes/' . $salida->fecha->year . '/' . $salida->numero_albaran . '-prueba.pdf';
        Storage::disk('local')->put($ruta, $this->pdfDePrueba($salida->numero_albaran . ' firmado (documento de prueba)'));

        $salida->update([
            'documento_firmado' => $ruta,
            'firmado_por'       => 'Responsable del cliente (prueba)',
            'fecha_firma'       => $salida->fecha->toDateString(),
        ]);
        $this->command?->info("Albarán {$salida->numero_albaran} marcado como firmado.");
    }

    // PDF mínimo de una página con un texto
    private function pdfDePrueba(string $texto): string
    {
        $texto = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], iconv('UTF-8', 'Windows-1252//TRANSLIT', $texto));
        $contenido = "BT /F1 18 Tf 60 760 Td ($texto) Tj ET";
        $objetos = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
            '<< /Length ' . strlen($contenido) . " >>\nstream\n$contenido\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];

        $pdf = "%PDF-1.4\n";
        $posiciones = [];
        foreach ($objetos as $i => $obj) {
            $posiciones[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n$obj\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objetos) + 1) . "\n0000000000 65535 f \n";
        foreach ($posiciones as $pos) {
            $pdf .= sprintf("%010d 00000 n \n", $pos);
        }

        return $pdf . 'trailer << /Size ' . (count($objetos) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
    }
}
