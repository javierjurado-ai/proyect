<?php

namespace Database\Seeders;

use App\Models\EntregaMaterial;
use App\Models\RecibiMaterial;
use App\Services\MaterialAlumnosService;
use Database\Seeders\Concerns\AyudasSeeder;
use Database\Seeders\Concerns\PruebasLogistica;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Datos de prueba del material que se queda el alumno (menú Recibís).
 *
 *   php artisan db:seed --class=MaterialAlumnosSeeder
 *   (o todo junto: php artisan db:seed --class=DatosPruebaLogisticaSeeder)
 *
 * De los cursos a los que ya se ha servido material no retornable:
 *   - el primero queda completo: todos los alumnos lo han recibido y está la hoja firmada;
 *   - el segundo, a medias: faltan 2 alumnos por recibirlo y no hay hoja firmada;
 *   - el resto, sin registrar (pendientes).
 * Necesita database/sql/2026_12_01_material_alumnos.sql. Si ya hay entregas, no hace nada.
 */
class MaterialAlumnosSeeder extends Seeder
{
    use AyudasSeeder, PruebasLogistica;

    public function run(): void
    {
        if (EntregaMaterial::exists() || RecibiMaterial::exists()) {
            $this->command?->warn('Material de alumnos de prueba: ya había entregas registradas.');
            return;
        }

        $this->prepararPruebas();
        $servicio = app(MaterialAlumnosService::class);
        $cursos = $servicio->cursosConMaterial()->filter(fn ($c) => $c->alumnos()->exists())->values();

        if ($cursos->isEmpty()) {
            $this->command?->warn('Material de alumnos: ningún curso con alumnos tiene material no retornable servido.');
            return;
        }

        $persona = Auth::user()->persona_id;

        DB::transaction(function () use ($cursos, $servicio, $persona) {
            foreach ($cursos->take(2) as $i => $curso) {
                $alumnos = $servicio->alumnos($curso);
                $fecha = ($curso->fecha_inicio && $curso->fecha_inicio->lte(today()) ? $curso->fecha_inicio : today())->toDateString();
                $quienes = $i === 0 ? $alumnos : $alumnos->slice(0, max(0, $alumnos->count() - 2));

                foreach ($quienes as $a) {
                    EntregaMaterial::create([
                        'curso_id'       => $curso->id,
                        'persona_id'     => $a->persona_id,
                        'fecha_entrega'  => $fecha,
                        'registrado_por' => $persona,
                    ]);
                }

                if ($i === 0) {
                    $ruta = 'recibis/' . $curso->id . '/recibi-prueba.pdf';
                    Storage::disk('local')->put($ruta, $this->pdf('Recibi de material firmado - curso ' . $curso->codigo_accion . '/' . $curso->codigo_grupo . ' (prueba)'));
                    RecibiMaterial::create([
                        'curso_id'      => $curso->id,
                        'documento'     => $ruta,
                        'fecha_firma'   => $fecha,
                        'observaciones' => 'Documento de prueba',
                        'subido_por'    => $persona,
                        'fecha_subida'  => now(),
                    ]);
                }
            }
        });

        $this->command?->info('Material de alumnos de prueba: un curso completo, otro a medias y ' . max(0, $cursos->count() - 2) . ' pendientes.');
    }

    // PDF mínimo de una página
    private function pdf(string $texto): string
    {
        $contenido = 'BT /F1 16 Tf 60 760 Td (' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $texto) . ') Tj ET';
        $objetos = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
            '<< /Length ' . strlen($contenido) . " >>\nstream\n$contenido\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $pos = [];
        foreach ($objetos as $i => $o) {
            $pos[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n$o\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objetos) + 1) . "\n0000000000 65535 f \n";
        foreach ($pos as $p) {
            $pdf .= sprintf("%010d 00000 n \n", $p);
        }

        return $pdf . 'trailer << /Size ' . (count($objetos) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
    }
}
