<?php

declare(strict_types=1);

namespace App;

use DOMElement;
use Generator;
use RuntimeException;
use XMLReader;

/**
 * Reads one INSPIRE Cadastral Parcels file from ČÚZK (GML, EPSG:4258)
 * and turns it into simple PHP arrays.
 */
final class GmlParcelReader
{
    // XML namespaces: the "prefixes" of tags like <cp:label> or <gml:posList>.
    private const NS_CP = 'http://inspire.ec.europa.eu/schemas/cp/4.0';
    private const NS_GML = 'http://www.opengis.net/gml/3.2';
    private const NS_GN = 'http://inspire.ec.europa.eu/schemas/gn/4.0';

    /** The path to the XML file is saved into $this->path. */
    public function __construct(private string $path) {}

    /**
     * Goes through the file and gives back items one by one:
     *   - one cadastral area:  ['type' => 'area', 'code', 'name', 'geometry']
     *   - many parcels:        ['type' => 'parcel', 'id', 'area_code', 'label', 'area_m2', 'geometry']
     *
     * XMLReader reads the file piece by piece (not all at once),
     * so even a very big file needs little memory.
     * "yield" hands over one item and pauses until the caller asks for the next one.
     */
    public function read(): Generator
    {
        $reader = new XMLReader();
        if (! $reader->open($this->path)) {
            throw new RuntimeException("Cannot open {$this->path}");
        }

        while ($reader->read()) {
            // We only care about opening tags from the "cp" namespace.
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->namespaceURI !== self::NS_CP) {
                continue;
            }

            if ($reader->localName === 'CadastralZoning') {
                // expand() turns this one element into a small DOM tree we can search in.
                yield $this->parseArea($reader->expand());
                $reader->next(); // skip to the element after it
            } elseif ($reader->localName === 'CadastralParcel') {
                yield $this->parseParcel($reader->expand());
                $reader->next();
            }
        }
        $reader->close();
    }

    /**
     * Takes the <cp:CadastralZoning> element (the whole k.ú.)
     * and picks out its code, name and outline.
     */
    private function parseArea(DOMElement $element): array
    {
        return [
            'type'  => 'area',
            'code'     => (int) $this->text($element, self::NS_CP, 'nationalCadastalZoningReference'),
            'name'     => $this->text($element, self::NS_GN, 'text'),
            'geometry' => $this->geometry($element),
        ];
    }

    /**
     * Takes one <cp:CadastralParcel> element
     * and picks out its ID, k.ú. code, number, area and shape.
     */
    private function parseParcel(DOMElement $element): array
    {
   
        // "776530-st. 466" -> the part before "-" is the k.ú. code: 776530
        $reference = $this->text($element, self::NS_CP, 'nationalCadastralReference');

        // gml:id="CP.97434154010" -> cut off "CP." -> 97434154010 (ČÚZK parcel ID)
        $id = (int) substr($element->getAttributeNS(self::NS_GML, 'id'), strlen('CP.'));

        return
            [
                'type'      => 'parcel',
                'id'        => $id,
                'area_code' => (int) strtok($reference, '-'),
                'label'     => $this->text($element, self::NS_CP, 'label'),
                'area_m2'   => (int) $this->text($element, self::NS_CP, 'areaValue'),
                'geometry'  => $this->geometry($element),
            ];
    }


    /**
     * Finds all <gml:Polygon> inside the element and builds a GeoJSON geometry
     * (the format web maps understand).
     * A polygon has rings: the first is the outer border, the others are holes.
     * One polygon -> "Polygon", several -> "MultiPolygon".
     */
    private function geometry(DOMElement $element): array
    {
        $polygons = [];
        foreach ($element->getElementsByTagNameNS(self::NS_GML, 'Polygon') as $polygon) {
            if (!$polygon instanceof DOMElement) {
                continue;
            }


            $rings = [];
            foreach ($polygon->getElementsByTagNameNS(self::NS_GML, 'posList') as $posList) {
                $rings[] = $this->ring($posList->textContent);
            }
            $polygons[] = $rings;
        }

        return count($polygons) === 1
            ? ['type' => 'Polygon', 'coordinates' => $polygons[0]]
            : ['type' => 'MultiPolygon', 'coordinates' => $polygons];
    }

    /**
     * Turns the text "lat lon lat lon ..." into a list of points [[lon, lat], ...].
     * GML (EPSG:4258) writes latitude first, GeoJSON wants longitude first,
     * so we swap them.
     */
    private function ring(string $posList): array
    {
        // Split the text by spaces and turn each piece into a number.
        $numbers = array_map('floatval', preg_split('/\s+/', trim($posList)));

        $points = [];
        for ($i = 0; $i < count($numbers); $i += 2) {
            $points[] = [$numbers[$i + 1], $numbers[$i]]; // [lon, lat]
        }

        return $points;
    }


    /**
     * Finds the first tag with this name inside the element and returns its text.
     * Returns "" if there is no such tag.
     */
    private function text(DOMElement $element, string $namespace, string $name): string
    {
        $found = $element->getElementsByTagNameNS($namespace, $name)->item(0);

        return $found !== null ? trim($found->textContent) : '';
    }
}
