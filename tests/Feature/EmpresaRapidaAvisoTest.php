<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Usuario;
use App\Notifications\EmpresaPendienteDeCompletar;
use App\Services\EmpresaService;
use Illuminate\Notifications\DatabaseNotification;
use Tests\TestCase;

/** Alta rápida de empresa desde el presupuesto: si la crea un comercial, se avisa al administrador */
class EmpresaRapidaAvisoTest extends TestCase
{
    private function crearRapida(string $nombre)
    {
        return $this->postJson(route('empresa.crearRapida'), ['nombre' => $nombre, 'codigo_postal' => '28001']);
    }

    private function avisosDe(Empresa $empresa)
    {
        return DatabaseNotification::where('type', EmpresaPendienteDeCompletar::class)
            ->where('data->empresa_id', $empresa->id);
    }

    public function test_si_la_crea_el_comercial_se_avisa_al_administrador(): void
    {
        $this->entrarComo('comercial');

        $r = $this->crearRapida('Empresa rápida del comercial')->assertCreated();
        $this->assertNotNull($r->json('mensaje'));

        $empresa = Empresa::findOrFail($r->json('id'));
        $admin   = Usuario::where('usuario', 'admin')->first();

        $this->assertSame(1, $admin->unreadNotifications()->where('type', EmpresaPendienteDeCompletar::class)
            ->where('data->empresa_id', $empresa->id)->count());
    }

    public function test_el_comercial_no_recibe_su_propio_aviso(): void
    {
        $comercial = $this->entrarComo('comercial');
        $this->crearRapida('Otra empresa rápida')->assertCreated();

        $this->assertSame(0, $comercial->unreadNotifications()->count());
    }

    public function test_si_la_crea_el_administrador_no_hay_aviso(): void
    {
        $this->entrarComo('admin');

        $r = $this->crearRapida('Empresa rápida del admin')->assertCreated();

        $this->assertNull($r->json('mensaje'));
        $this->assertSame(0, $this->avisosDe(Empresa::findOrFail($r->json('id')))->count());
    }

    public function test_al_completarla_el_aviso_queda_leido(): void
    {
        $this->entrarComo('comercial');
        $empresa = Empresa::findOrFail($this->crearRapida('Empresa para completar')->json('id'));
        $this->assertSame(1, $this->avisosDe($empresa)->whereNull('read_at')->count());

        app(EmpresaService::class)->marcarEmpresaCompletada($empresa);

        $this->assertSame(0, $this->avisosDe($empresa)->whereNull('read_at')->count());
    }

    public function test_el_admin_ve_la_campana_con_el_aviso(): void
    {
        $this->entrarComo('comercial');
        $this->crearRapida('Empresa de la campana')->assertCreated();

        $this->entrarComo('admin');
        $this->get(route('inicio.indice'))
            ->assertOk()
            ->assertSee('Empresa por completar: Empresa de la campana');
    }
}
