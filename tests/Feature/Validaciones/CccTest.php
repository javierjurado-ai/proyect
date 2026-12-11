<?php

namespace Tests\Feature\Validaciones;

use App\Models\EmpresaCcc;
use App\Services\EmpresaService;
use Tests\Concerns\CreaDatosDePrueba;
use Tests\Concerns\DocumentosDePrueba;
use Tests\TestCase;

/**
 * Código de cuenta de cotización (régimen general): 11 cifras = provincia (2) + número (7) + control (2),
 * y el control es (provincia y número como un solo número) mod 97.
 */
class CccTest extends TestCase
{
    use CreaDatosDePrueba, DocumentosDePrueba;

    public function test_un_ccc_valido_se_acepta(): void
    {
        $ccc = $this->cccValido();

        $this->assertSame($ccc, EmpresaCcc::normalizar($ccc));
    }

    public function test_espacios_y_guiones_no_importan(): void
    {
        // 281234567 mod 97 = 42
        $this->assertSame('28123456742', EmpresaCcc::normalizar('28 1234567 42'));
        $this->assertSame('28123456742', EmpresaCcc::normalizar('28-1234567-42'));
    }

    public function test_control_equivocado(): void
    {
        $ccc = $this->cccValido();
        $mal = substr($ccc, 0, 9) . str_pad((string) (((int) substr($ccc, 9)) + 1) % 100, 2, '0', STR_PAD_LEFT);

        $this->assertNull(EmpresaCcc::normalizar($mal));
    }

    public function test_numero_de_cifras_equivocado(): void
    {
        $this->assertNull(EmpresaCcc::normalizar('2812345674'));     // 10
        $this->assertNull(EmpresaCcc::normalizar('281234567420'));   // 12
        $this->assertNull(EmpresaCcc::normalizar(''));
    }

    public function test_control_con_cero_delante(): void
    {
        // 280000006 mod 97 = 0 → control «00»
        $this->assertSame('28000000600', EmpresaCcc::normalizar('28000000600'));
        $this->assertNull(EmpresaCcc::normalizar('2800000060'));
    }

    public function test_no_se_guarda_un_ccc_invalido(): void
    {
        $this->expectException(\DomainException::class);
        app(EmpresaService::class)->guardarCcc($this->empresaDePrueba(), ['ccc' => '28123456799']);
    }

    public function test_el_mismo_ccc_no_puede_estar_dos_veces(): void
    {
        $ccc = $this->cccValido();
        app(EmpresaService::class)->guardarCcc($this->empresaDePrueba(), ['ccc' => $ccc]);

        $this->expectException(\DomainException::class);
        app(EmpresaService::class)->guardarCcc($this->empresaDePrueba(), ['ccc' => $ccc]);
    }

    public function test_desde_el_formulario_avisa_del_ccc_invalido(): void
    {
        $this->entrarComo('admin');
        $empresa = $this->empresaDePrueba();

        $this->from(route('empresa.visualizar', $empresa))
            ->post(route('empresa.ccc.guardarccc', $empresa), ['ccc' => '28123456799'])
            ->assertRedirect();

        $this->assertSame(0, EmpresaCcc::where('empresa_id', $empresa->id)->count());
    }
}
