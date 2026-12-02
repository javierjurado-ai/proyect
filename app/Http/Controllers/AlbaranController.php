<?php

namespace App\Http\Controllers;

use App\Models\MovimientoAlmacen;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;

/**
 * Albaranes de entrega, devolución y traspaso.
 *
 * Cada movimiento de almacén SALIDA_CURSO / DEVOLUCION_CURSO / TRASPASO es un albarán:
 * se imprime para firmar en papel y después se sube la copia firmada (PDF o foto).
 * Las copias firmadas se guardan en el disco privado (storage/app/private/albaranes)
 * y solo se ven desde la aplicación.
 */
class AlbaranController extends Controller
{
    private const DISCO = 'local';

    // Albarán listo para imprimir o guardar como PDF desde el navegador
    public function imprimir($id)
    {
        $movimiento = MovimientoAlmacen::with([
            'lineas.articulo',
            'lineas.unidad',
            'persona',
            'almacenOrigen',
            'almacenDestino',
            'curso.formacion',
            'curso.empresa',
            'curso.empresas',
            'peticionLogistica.centro',
            'peticionLogistica.peticionProductos',
            'incidencias.articulo',
            'incidencias.unidad',
            'incidencias.empresa',
        ])->findOrFail($id);

        abort_unless($movimiento->tieneAlbaran(), 404);

        $peticion = $movimiento->peticionLogistica;
        $curso = $movimiento->curso ?? $peticion?->curso;

        // Lugar de entrega: la dirección del pedido o, si no hay, el centro
        $centro = $peticion?->centro;
        $lugarEntrega = $peticion?->direccion_envio
            ?: ($centro ? trim($centro->nombre . ' · ' . collect([$centro->direccion, $centro->codigo_postal, $centro->municipio, $centro->provincia])->filter()->implode(', ')) : null);

        // Líneas agrupadas por artículo, con sus nº de serie
        $lineas = $movimiento->lineas->groupBy('articulo_id')->map(fn ($g) => [
            'articulo' => $g->first()->articulo,
            'cantidad' => $g->sum('cantidad'),
            'series'   => $g->pluck('unidad.numero_serie')->filter()->values(),
        ])->values();

        return view('albaranes.imprimir', [
            'movimiento'   => $movimiento,
            'peticion'     => $peticion,
            'curso'        => $curso,
            'emisor'       => \App\Models\Empresa::propia(),
            'clientes'     => $curso?->empresas?->unique('id')->values() ?? collect(),
            'lugarEntrega' => $lugarEntrega,
            'lineas'       => $lineas,
            'hayRetornable' => $lineas->contains(fn ($l) => $l['articulo']?->retornable?->value === 'SI'),
        ]);
    }

    // Subir (o sustituir) la copia firmada del albarán
    public function subirFirmado(Request $request, $id)
    {
        $movimiento = MovimientoAlmacen::findOrFail($id);
        abort_unless($movimiento->tieneAlbaran(), 404);

        $datos = $request->validate([
            'documento'   => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'firmado_por' => 'required|string|max:100',
            'fecha_firma' => 'required|date|before_or_equal:today',
        ], [
            'documento.required'          => 'Elige el archivo del albarán firmado.',
            'documento.mimes'             => 'El albarán firmado tiene que ser PDF, JPG o PNG.',
            'documento.max'               => 'El archivo no puede pasar de 10 MB.',
            'firmado_por.required'        => 'Indica quién firmó el albarán.',
            'fecha_firma.required'        => 'Indica la fecha de la firma.',
            'fecha_firma.before_or_equal' => 'La fecha de la firma no puede ser futura.',
        ]);

        $archivo = $request->file('documento');
        $ruta = $archivo->storeAs(
            'albaranes/' . $movimiento->fecha->year,
            $movimiento->numero_albaran . '-' . now()->format('YmdHis') . '.' . strtolower($archivo->getClientOriginalExtension()),
            self::DISCO
        );

        // Si se sustituye, se borra la copia anterior
        $anterior = $movimiento->documento_firmado;

        $movimiento->update([
            'documento_firmado' => $ruta,
            'firmado_por'       => $datos['firmado_por'],
            'fecha_firma'       => $datos['fecha_firma'],
        ]);

        if ($anterior && $anterior !== $ruta) {
            Storage::disk(self::DISCO)->delete($anterior);
        }

        return back()->with('exito', 'Albarán ' . $movimiento->numero_albaran . ' firmado guardado.');
    }

   public function verFirmado($id)
{
    $movimiento = MovimientoAlmacen::findOrFail($id);

    /** @var \Illuminate\Filesystem\FilesystemAdapter $disco */
    $disco = Storage::disk(self::DISCO);

    abort_unless($movimiento->documento_firmado && $disco->exists($movimiento->documento_firmado), 404);

    return $disco->response(
        $movimiento->documento_firmado,
        $movimiento->numero_albaran . '-firmado.' . pathinfo($movimiento->documento_firmado, PATHINFO_EXTENSION)
    );
}
}
