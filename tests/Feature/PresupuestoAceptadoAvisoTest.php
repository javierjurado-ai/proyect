<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Enums\EstadoPresupuesto;
use App\Models\Formacion;
use App\Models\Presupuesto;
use App\Models\PresupuestoPersona;
use App\Models\Usuario;
use App\Notifications\CursoPendienteDeCrear;
use App\Services\PresupuestoService;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Al aceptarse un presupuesto (se sube el firmado) se avisa al coordinador para que cree el curso */
class PresupuestoAceptadoAvisoTest extends TestCase
{
    private Usuario $coordinador;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->coordinador = $this->entrarComo('coordinador');
    }

    private function presupuestoEnviado(bool $conCoordinador = true): Presupuesto
    {
        $p = Presupuesto::create([
            'empresa_id'         => Empresa::value('id'),
            'formacion_id'       => Formacion::value('id'),
            'numero_alumnos'     => 10,
            'modalidad'          => 'PRESENCIAL',
            'nivel'              => 'BASICO',
            'horas_totales'      => 20,
            'importe_bonificado' => 1000,
            'fecha_bonificado'   => today(),
            'fecha_envio'        => today(),
            'estado_presupuesto' => EstadoPresupuesto::Enviado,
        ]);
        if ($conCoordinador) {
            PresupuestoPersona::create(['presupuesto_id' => $p->id, 'persona_id' => $this->coordinador->persona_id]);
        }

        return $p;
    }

    private function subirFirmado(Presupuesto $p): void
    {
        app(PresupuestoService::class)->guardarFirmado($p, UploadedFile::fake()->create('firmado.pdf', 10, 'application/pdf'));
    }

    private function avisosDe(Presupuesto $p)
    {
        return DatabaseNotification::where('type', CursoPendienteDeCrear::class)->where('data->presupuesto_id', $p->id);
    }

    public function test_al_subir_el_firmado_se_avisa_al_coordinador_asignado(): void
    {
        $p = $this->presupuestoEnviado();
        $this->entrarComo('comercial'); // lo acepta el comercial

        $this->subirFirmado($p);

        $this->assertSame(EstadoPresupuesto::Aceptado, $p->fresh()->estado_presupuesto);
        $this->assertSame(1, $this->coordinador->unreadNotifications()->where('type', CursoPendienteDeCrear::class)->count());
        $this->assertStringContainsString('presupuesto=' . $p->id, $this->avisosDe($p)->first()->data['url']);
    }

    public function test_volver_a_subir_el_firmado_no_duplica_el_aviso(): void
    {
        $p = $this->presupuestoEnviado();
        $this->entrarComo('comercial');

        $this->subirFirmado($p);
        $this->subirFirmado($p->fresh());

        $this->assertSame(1, $this->avisosDe($p)->count());
    }

    public function test_sin_coordinador_asignado_se_avisa_a_los_coordinadores(): void
    {
        $p = $this->presupuestoEnviado(false);
        $this->entrarComo('comercial');

        $this->subirFirmado($p);

        $this->assertSame(1, $this->coordinador->unreadNotifications()->where('type', CursoPendienteDeCrear::class)->count());
    }

    public function test_al_crear_el_curso_el_aviso_queda_hecho(): void
    {
        $p = $this->presupuestoEnviado();
        $this->entrarComo('comercial');
        $this->subirFirmado($p);

        CursoPendienteDeCrear::marcarHecho($p->id);

        $this->assertSame(0, $this->avisosDe($p)->whereNull('read_at')->count());
    }

    public function test_el_coordinador_ve_la_tarea_en_su_inicio(): void
    {
        $p = $this->presupuestoEnviado();
        $this->entrarComo('comercial');
        $this->subirFirmado($p);

        $this->entrarComo('coordinador');
        $this->get(route('inicio.indice'))->assertOk()->assertSee('Presupuesto ' . $p->numero . ' aceptado');
    }
}
