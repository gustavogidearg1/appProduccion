<?php

namespace App\Support;

use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Lector mínimo de .xlsx (solo lectura, valores ya calculados) con ZipArchive + XMLReader.
 * Evita sumar phpspreadsheet: alcanza para hojas de datos planas como Destinos.
 */
class LectorXlsx
{
    private ZipArchive $zip;
    private array $compartidas = [];

    public function __construct(string $archivo)
    {
        $this->zip = new ZipArchive();
        if ($this->zip->open($archivo) !== true) throw new RuntimeException("No se pudo abrir $archivo como .xlsx");
        $this->cargarCompartidas();
    }

    public function __destruct() { @$this->zip->close(); }

    /** @return string[] */
    public function hojas(): array
    {
        return array_keys($this->rutasHojas());
    }

    /**
     * Recorre las filas de una hoja: yield numeroFila => ['A' => valor, 'B' => valor, ...].
     * Las celdas vacías no aparecen.
     */
    public function filas(string $hoja): \Generator
    {
        $ruta = $this->rutasHojas()[$hoja] ?? throw new RuntimeException("La hoja \"$hoja\" no existe. Hojas: ".implode(', ', $this->hojas()));
        $xml = $this->zip->getFromName($ruta);
        if ($xml === false) throw new RuntimeException("No se encontró $ruta dentro del archivo");
        $r = new XMLReader();
        $r->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
        $fila = null; $num = 0; $celda = null; $tipo = null; $valor = null;
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT) {
                switch ($r->localName) {
                    case 'row':
                        $num = (int) $r->getAttribute('r'); $fila = [];
                        if ($r->isEmptyElement) { yield $num => $fila; $fila = null; }
                        break;
                    case 'c':
                        $celda = preg_replace('/\d+/', '', (string) $r->getAttribute('r'));
                        $tipo = $r->getAttribute('t'); $valor = null;
                        if ($r->isEmptyElement) $celda = null;
                        break;
                    case 'v':
                        if ($celda !== null) $valor = $r->readString();
                        break;
                    case 'is':
                        if ($celda !== null) $valor = $this->textoRico($r->readOuterXml());
                        break;
                }
            } elseif ($r->nodeType === XMLReader::END_ELEMENT) {
                if ($r->localName === 'c' && $celda !== null) {
                    if ($valor !== null && $valor !== '') {
                        $fila[$celda] = match ($tipo) {
                            's' => $this->compartidas[(int) $valor] ?? '',
                            'b' => $valor === '1' ? 'VERDADERO' : 'FALSO',
                            default => $valor,
                        };
                    }
                    $celda = null;
                } elseif ($r->localName === 'row' && $fila !== null) {
                    yield $num => $fila;
                    $fila = null;
                }
            }
        }
        $r->close();
    }

    private function rutasHojas(): array
    {
        $wb = simplexml_load_string($this->zip->getFromName('xl/workbook.xml') ?: throw new RuntimeException('Falta xl/workbook.xml'));
        $rels = simplexml_load_string($this->zip->getFromName('xl/_rels/workbook.xml.rels') ?: '<x/>');
        $destinos = [];
        foreach ($rels->Relationship ?? [] as $rel) {
            $t = ltrim((string) $rel['Target'], '/');
            $destinos[(string) $rel['Id']] = str_starts_with($t, 'xl/') ? $t : 'xl/'.$t;
        }
        $out = [];
        foreach ($wb->sheets->sheet as $s) {
            $id = (string) $s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            if (isset($destinos[$id])) $out[(string) $s['name']] = $destinos[$id];
        }
        return $out;
    }

    private function cargarCompartidas(): void
    {
        $xml = $this->zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) return;
        $r = new XMLReader();
        $r->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'si') $this->compartidas[] = $this->textoRico($r->readOuterXml());
        }
        $r->close();
    }

    /** Une los <t> de un <si>/<is>, ignorando la fonética (<rPh>). */
    private function textoRico(string $xml): string
    {
        $x = simplexml_load_string($xml);
        if ($x === false) return '';
        $texto = '';
        foreach ($x->children() as $hijo) {
            if ($hijo->getName() === 't') $texto .= (string) $hijo;
            elseif ($hijo->getName() === 'r') $texto .= (string) $hijo->t;
        }
        return $texto;
    }
}
