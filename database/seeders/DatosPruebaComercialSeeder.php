<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\AyudasSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Datos para ver funcionando la parte comercial: presupuestos con empresa y cálculo FUNDAE,
 * contactos, seguimiento con próximas acciones, encomiendas, RLT y objetivo anual.
 *
 *   php artisan db:seed --class=DatosPruebaComercialSeeder
 *
 * Antes hay que ejecutar en MySQL database/sql/2026_12_01_comercial.sql.
 * Se puede ejecutar varias veces: lo que ya está creado no se repite.
 */
class DatosPruebaComercialSeeder extends Seeder
{
    use AyudasSeeder;

    public const MARCA = 'Datos de prueba comercial';

    private const CLIENTES = [
        // clave => [sector, encomienda (días desde la firma; null = sin firmar), contactos]
        'TRANS' => ['Transporte y logística', 420, [['Lucía Navarro Gil', 'Responsable de RR. HH.', '916750313', true], ['Jorge Navarro', 'Gerente', '916750312', false]]],
        'DENT'  => ['Sanidad', 300, [['Elena Ríos Mora', 'Gerente', '916612087', true]]],
        'HOTEL' => ['Hostelería', 600, [['Andrés Molina Paz', 'Director de RR. HH.', '954238101', true], ['Sara Vidal', 'Administración', '954238100', false]]],
        'CONS'  => ['Construcción', 200, [['Pilar Esteban Ruiz', 'Técnica de prevención', '976470216', true]]],
        'SUPER' => ['Comercio', 800, [['Ramón Ferrer Llorens', 'Formación', '963781541', true]]],
        'TALL'  => ['Automoción', null, [['Antonio Ruiz Cano', 'Propietario', '916954410', true]]],
    ];

    public function run(): void
    {
        if (! Schema::hasTable('empresa_contacto') || ! Schema::hasColumn('presupuesto', 'empresa_id')) {
            throw new RuntimeException('Antes ejecuta en MySQL database/sql/2026_12_01_comercial.sql');
        }

        $comercial = $this->personaId(PersonaSeeder::PERSONAL['comercial'][5]);

        DB::transaction(function () use ($comercial) {
            $this->clientes($comercial);
            $this->presupuestosExistentes();
            $this->presupuestosNuevos($comercial);
            $this->seguimiento($comercial);
            $this->rlt();
            DB::table('objetivo_comercial')->updateOrInsert(['persona_id' => $comercial, 'anio' => $this->hoy()->year], ['importe' => 30000]);
        });

        $this->command?->info('Listo. Entra como comercial (usuario "comercial") y mira:');
        $this->command?->line('  · Inicio: embudo, % de aceptación, presupuestos que caducan, seguimientos de hoy, crédito sin usar y cobros.');
        $this->command?->line('  · Agenda: una llamada atrasada, otra para hoy y visitas esta semana.');
        $this->command?->line('  · Presupuestos: abre uno para ver el cálculo FUNDAE y el impreso.');
        $this->command?->line('  · Empresas → Talleres Mecánicos Ruiz: sin encomienda (y aviso en sus cursos). Pestaña Comercial en cualquier cliente.');
        $this->command?->line('  · Como administrador: Comercial → Objetivos.');
    }

    private function clientes(int $comercial): void
    {
        foreach (self::CLIENTES as $clave => [$sector, $encomienda, $contactos]) {
            $id = $this->empresaId($clave);
            DB::table('empresa')->where('id', $id)->update([
                'sector'           => $sector,
                'estado_comercial' => 'CLIENTE',
                'comercial_id'     => $comercial,
                'encomienda_fecha' => $encomienda ? $this->fecha(-$encomienda) : null,
            ]);
            if (DB::table('empresa_contacto')->where('empresa_id', $id)->exists()) {
                continue;
            }
            foreach ($contactos as [$nombre, $cargo, $telefono, $principal]) {
                $dominio = EmpresaSeeder::EMPRESAS[$clave]['dominio'] ?? 'cliente.test';
                DB::table('empresa_contacto')->insert([
                    'empresa_id' => $id, 'nombre' => $nombre, 'cargo' => $cargo, 'telefono' => $telefono, 'principal' => $principal,
                    'email' => str($nombre)->before(' ')->lower()->ascii() . '@' . $dominio,
                ]);
            }
        }

        // Un posible cliente, todavía sin crédito ni cursos
        $cif = 'B12345674';
        if (! DB::table('empresa')->where('cif', $cif)->exists()) {
            $id = $this->insertar('empresa', [
                'cif' => $cif, 'nombre' => 'Obrador Panadería Real S.L.', 'direccion' => 'Calle Mayor 12', 'codigo_postal' => '28013',
                'municipio' => 'Madrid', 'provincia' => 'Madrid', 'telefono' => '915550101', 'total_trabajadores' => 7, 'activo' => 1,
                'sector' => 'Alimentación', 'estado_comercial' => 'POTENCIAL', 'comercial_id' => $comercial,
            ]);
            DB::table('rol_empresa')->insert(['empresa_id' => $id, 'rol_id' => $this->idDe('rol', ['rol_empresa' => 'CLIENTE'])]);
            DB::table('empresa_contacto')->insert(['empresa_id' => $id, 'nombre' => 'Rosa Real Díaz', 'cargo' => 'Gerente', 'telefono' => '915550101', 'principal' => true]);
        }
    }

    // Los presupuestos que ya había: empresa (la de más alumnos del curso), modalidad, nivel y desglose
    private function presupuestosExistentes(): void
    {
        $sinEmpresa = DB::table('presupuesto')->whereNull('empresa_id')->get();
        $sueltos = ['DENT', 'HOTEL'];

        foreach ($sinEmpresa as $p) {
            $curso = DB::table('curso')->where('presupuesto_id', $p->id)->first();
            if ($curso) {
                $empresa = DB::table('curso_alumno')->where('curso_id', $curso->id)->selectRaw('empresa_id, COUNT(*) n')
                    ->groupBy('empresa_id')->orderByDesc('n')->value('empresa_id');
                $modalidad = $curso->modalidad;
                $tele = $modalidad === 'MIXTA' ? $curso->horas_teleformacion : null;
                $inicio = $curso->fecha_inicio;
                $fin = $curso->fecha_fin;
                $enviado = \Illuminate\Support\Carbon::parse($p->fecha_bonificado)->subDays(10)->toDateString();
                $extra = ['fecha_envio' => $enviado, 'fecha_respuesta' => \Illuminate\Support\Carbon::parse($enviado)->addDays(5)->toDateString(), 'validez_hasta' => \Illuminate\Support\Carbon::parse($enviado)->addDays(30)->toDateString()];
            } else {
                $empresa = $this->empresaId(array_shift($sueltos) ?? 'DENT');
                $modalidad = 'PRESENCIAL';
                $tele = null;
                $inicio = \Illuminate\Support\Carbon::parse($p->fecha_bonificado)->addDays(5)->toDateString();
                $fin = \Illuminate\Support\Carbon::parse($inicio)->addDays(14)->toDateString();
                $extra = $p->estado_presupuesto === 'ENVIADO'
                    ? ['fecha_envio' => $this->fecha(-26), 'validez_hasta' => $this->fecha(4)]
                    : ['validez_hasta' => $this->fecha(30)];
            }

            $total = (float) $p->importe_bonificado;
            $ind = round($total * 0.10, 2);
            $org = round($total * 0.10, 2);
            DB::table('presupuesto')->where('id', $p->id)->update($extra + [
                'empresa_id' => $empresa, 'modalidad' => $modalidad, 'nivel' => 'BASICO', 'horas_teleformacion' => $tele,
                'fecha_inicio_prevista' => $inicio, 'fecha_fin_prevista' => $fin,
                'coste_directos' => $total - $ind - $org, 'coste_indirectos' => $ind, 'coste_organizacion' => $org,
                'contacto_id' => DB::table('empresa_contacto')->where('empresa_id', $empresa)->where('principal', true)->value('id'),
            ]);
        }
    }

    private function presupuestosNuevos(int $comercial): void
    {
        if (DB::table('presupuesto')->where('observaciones', 'like', self::MARCA . '%')->exists()) {
            return;
        }

        $nuevos = [
            // [empresa, formación, alumnos, horas, modalidad, total, estado, días envío, días validez, días respuesta, motivo]
            ['TRANS', 1009, 10, 20, 'PRESENCIAL', 1800, 'ACEPTADO', -20, 10, -6, null],   // aceptado sin curso: compromete crédito
            ['SUPER', 1014, 15, 30, 'TELEFORMACION', 3375, 'ENVIADO', -25, 2, null, null], // caduca en 2 días
            ['CONS', 1009, 8, 16, 'PRESENCIAL', 1152, 'ENVIADO', -40, -10, null, null],     // caducado
            ['HOTEL', 1014, 12, 20, 'PRESENCIAL', 2400, 'RECHAZADO', -50, -20, -35, 'Lo hará con otra entidad este año'],
            ['DENT', 1009, 6, 12, 'PRESENCIAL', 648, 'ACEPTADO', -90, -60, -80, null],
            ['TALL', 1014, 5, 20, 'PRESENCIAL', 1100, 'PENDIENTE', null, 30, null, null],
        ];

        foreach ($nuevos as [$clave, $accion, $alumnos, $horas, $modalidad, $total, $estado, $envio, $validez, $respuesta, $motivo]) {
            $empresa = $this->empresaId($clave);
            $ind = round($total * 0.10, 2);
            $org = round($total * 0.10, 2);
            $id = $this->insertar('presupuesto', [
                'empresa_id' => $empresa,
                'contacto_id' => DB::table('empresa_contacto')->where('empresa_id', $empresa)->where('principal', true)->value('id'),
                'formacion_id' => $this->idDe('formacion', ['codigo_accion' => $accion]),
                'numero_alumnos' => $alumnos, 'horas_totales' => $horas, 'modalidad' => $modalidad, 'nivel' => 'BASICO',
                'importe_bonificado' => $total, 'coste_directos' => $total - $ind - $org, 'coste_indirectos' => $ind, 'coste_organizacion' => $org,
                'fecha_bonificado' => $this->fecha(30), 'fecha_inicio_prevista' => $this->fecha(20), 'fecha_fin_prevista' => $this->fecha(34),
                'estado_presupuesto' => $estado,
                'fecha_envio' => $envio !== null ? $this->fecha($envio) : null,
                'validez_hasta' => $this->fecha($validez),
                'fecha_respuesta' => $respuesta !== null ? $this->fecha($respuesta) : null,
                'motivo_rechazo' => $motivo,
                'observaciones' => self::MARCA,
            ]);
            DB::table('presupuesto_persona')->insert(['presupuesto_id' => $id, 'persona_id' => $comercial]);
        }
    }

    private function seguimiento(int $comercial): void
    {
        if (DB::table('accion_comercial')->exists()) {
            return;
        }

        $acciones = [
            // [empresa, tipo, hace días, resumen, próxima en días, próxima acción]
            ['TRANS', 'VISITA', 30, 'Presentamos el plan de formación del año. Interesados en carretillas y prevención.', null, null],
            ['TRANS', 'LLAMADA', 7, 'Aceptan el presupuesto de manipulación de alimentos. Falta fijar fechas.', 0, 'Llamar para cerrar fechas del curso'],
            ['SUPER', 'EMAIL', 25, 'Enviado presupuesto de teleformación para 15 personas.', -2, 'Llamar: ¿han visto el presupuesto?'],
            ['DENT', 'LLAMADA', 15, 'Les queda crédito; quieren algo de atención al paciente.', 3, 'Visita para presentar catálogo'],
            ['CONS', 'REUNION', 45, 'Reunión con prevención: formación en altura en primavera.', 5, 'Mandar propuesta de calendario'],
            ['TALL', 'LLAMADA', 10, 'Pendiente que firmen la encomienda para poder empezar.', 1, 'Recordar firma de la encomienda'],
            ['HOTEL', 'VISITA', 40, 'Rechazan este año, lo hacen con otra entidad. Volver a llamar en enero.', 40, 'Llamada de inicio de año'],
        ];

        foreach ($acciones as [$clave, $tipo, $hace, $resumen, $proxima, $accion]) {
            $empresa = $this->empresaId($clave);
            DB::table('accion_comercial')->insert([
                'empresa_id' => $empresa, 'persona_id' => $comercial, 'tipo' => $tipo,
                'contacto_id' => DB::table('empresa_contacto')->where('empresa_id', $empresa)->where('principal', true)->value('id'),
                'fecha' => $this->hoy()->subDays($hace)->setTime(10, 30)->toDateTimeString(),
                'resumen' => $resumen,
                'proxima_fecha' => $proxima !== null ? $this->fecha($proxima) : null,
                'proxima_accion' => $accion,
                'proxima_hecha_at' => $clave === 'TRANS' && $proxima === null ? $this->hoy()->subDays(7)->toDateTimeString() : null,
            ]);
        }
    }

    // RLT de las empresas del primer curso con presupuesto (una favorable, otra sin representación); el resto queda «sin indicar»
    private function rlt(): void
    {
        $curso = DB::table('curso')->whereNotNull('presupuesto_id')->orderBy('id')->first();
        if (! $curso) {
            return;
        }
        $empresas = DB::table('grupo_empresa')->where('curso_id', $curso->id)->pluck('empresa_id')->values();
        foreach ($empresas->take(2) as $i => $empresa) {
            DB::table('empresa_rlt')->updateOrInsert(['curso_id' => $curso->id, 'empresa_id' => $empresa], $i === 0
                ? ['informe_rlt' => 'SI', 'valor_informe' => 'F', 'fecha_dis' => null, 'resuelto_15' => null]
                : ['informe_rlt' => 'NO', 'valor_informe' => null, 'fecha_dis' => null, 'resuelto_15' => null]);
        }
    }
}
