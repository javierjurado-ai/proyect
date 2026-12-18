<?php

namespace App\Support;

use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Lee la primera hoja de un .xlsx o un .csv sin librerías externas.
 * Devuelve [numeroDeFila => ['cabecera_normalizada' => 'valor', ...]] saltando filas vacías.
 * La fila 1 son las cabeceras.
 */
class LectorHojaCalculo
{
    public function leer(string $ruta, string $extension): array
    {
        $tabla = strtolower($extension) === 'xlsx' ? $this->leerXlsx($ruta) : $this->leerCsv($ruta);

        if ($tabla === []) {
            return [];
        }

        // Sin array_shift: renumeraría las filas y los errores dirían una fila que no es
        $primera = array_key_first($tabla);
        $cabeceras = array_map(fn($c) => self::normalizarCabecera((string) $c), $tabla[$primera]);
        unset($tabla[$primera]);
        $filas = [];

        foreach ($tabla as $numero => $celdas) {
            $fila = [];
            foreach ($cabeceras as $i => $cabecera) {
                if ($cabecera !== '') {
                    $fila[$cabecera] = trim((string) ($celdas[$i] ?? ''));
                }
            }
            if (implode('', $fila) !== '') {
                $filas[$numero] = $fila;
            }
        }

        return $filas;
    }

    // "Primer apellido" → "primer_apellido", "Nº Seg. Social" → "n_seg_social"
    public static function normalizarCabecera(string $texto): string
    {
        $texto = Str::lower(Str::ascii(trim($texto)));
        $texto = preg_replace('/[^a-z0-9]+/', '_', $texto);

        return trim($texto, '_');
    }

    /* ---------------------------- XLSX ---------------------------- */

    // [numeroFila => [indiceColumna => valor]]
    private function leerXlsx(string $ruta): array
    {
        $zip = new ZipArchive();
        if ($zip->open($ruta) !== true) {
            throw new RuntimeException('El archivo no es un Excel (.xlsx) válido.');
        }

        try {
            $compartidas = $this->textosCompartidos($zip);
            $xmlHoja = $zip->getFromName($this->rutaPrimeraHoja($zip));
            if ($xmlHoja === false) {
                throw new RuntimeException('No se encuentra ninguna hoja en el Excel.');
            }

            $hoja = new SimpleXMLElement($xmlHoja, LIBXML_NONET);
            $tabla = [];
            $siguienteFila = 1;

            foreach ($hoja->sheetData->row as $row) {
                $numero = isset($row['r']) ? (int) $row['r'] : $siguienteFila;
                $siguienteFila = $numero + 1;
                $celdas = [];
                $siguienteCol = 0;

                foreach ($row->c as $c) {
                    $col = isset($c['r']) ? $this->indiceColumna((string) $c['r']) : $siguienteCol;
                    $siguienteCol = $col + 1;
                    $celdas[$col] = $this->valorCelda($c, $compartidas);
                }
                $tabla[$numero] = $celdas;
            }

            ksort($tabla);

            return $tabla;
        } finally {
            $zip->close();
        }
    }

    private function textosCompartidos(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $textos = [];
        foreach ((new SimpleXMLElement($xml, LIBXML_NONET))->si as $si) {
            $textos[] = $this->textoDe($si);
        }

        return $textos;
    }

    // Texto de un <si> o <is>: puede venir directo (<t>) o en trozos con formato (<r><t>)
    private function textoDe(SimpleXMLElement $nodo): string
    {
        if (isset($nodo->t)) {
            return (string) $nodo->t;
        }
        $texto = '';
        foreach ($nodo->r as $r) {
            $texto .= (string) $r->t;
        }

        return $texto;
    }

    private function rutaPrimeraHoja(ZipArchive $zip): string
    {
        $libro = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($libro !== false && $rels !== false) {
            $libro = new SimpleXMLElement($libro, LIBXML_NONET);
            $hoja = $libro->sheets->sheet[0] ?? null;
            $idRel = $hoja ? (string) ($hoja->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? '') : '';

            foreach ((new SimpleXMLElement($rels, LIBXML_NONET))->Relationship as $rel) {
                if ((string) $rel['Id'] === $idRel) {
                    $destino = ltrim((string) $rel['Target'], '/');

                    return str_starts_with($destino, 'xl/') ? $destino : 'xl/' . $destino;
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function valorCelda(SimpleXMLElement $c, array $compartidas): string
    {
        $tipo = (string) ($c['t'] ?? 'n');

        if ($tipo === 'inlineStr') {
            return isset($c->is) ? $this->textoDe($c->is) : '';
        }

        $valor = (string) ($c->v ?? '');

        return match ($tipo) {
            's'     => $compartidas[(int) $valor] ?? '',
            'b'     => $valor === '1' ? 'SI' : 'NO',
            'n'     => $this->numeroComoTexto($valor),
            default => $valor,
        };
    }

    // Excel guarda los teléfonos y NSS como número: "600123456" y no "6.00123456E8"
    private function numeroComoTexto(string $valor): string
    {
        if ($valor === '' || ! is_numeric($valor)) {
            return $valor;
        }
        $numero = (float) $valor;
        if (floor($numero) == $numero && abs($numero) < 1e15) {
            return number_format($numero, 0, '', '');
        }

        return $valor;
    }

    // "AB12" → 27
    private function indiceColumna(string $referencia): int
    {
        $letras = preg_replace('/[^A-Z]/', '', strtoupper($referencia));
        $indice = 0;
        foreach (str_split($letras) as $letra) {
            $indice = $indice * 26 + (ord($letra) - 64);
        }

        return $indice - 1;
    }

    /* ----------------------------- CSV ----------------------------- */

    private function leerCsv(string $ruta): array
    {
        $contenido = file_get_contents($ruta);
        if ($contenido === false) {
            throw new RuntimeException('No se ha podido leer el archivo.');
        }

        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido); // BOM
        if (! mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252'); // CSV guardado por Excel en Windows
        }

        $primeraLinea = strtok($contenido, "\n") ?: '';
        $separador = substr_count($primeraLinea, ';') >= substr_count($primeraLinea, ',') ? ';' : ',';

        $flujo = fopen('php://memory', 'r+');
        fwrite($flujo, $contenido);
        rewind($flujo);

        $tabla = [];
        $numero = 0;
        while (($celdas = fgetcsv($flujo, 0, $separador, '"', '')) !== false) {
            $tabla[++$numero] = $celdas;
        }
        fclose($flujo);

        return $tabla;
    }
}
