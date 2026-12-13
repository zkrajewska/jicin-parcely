<?php

declare(strict_types=1);

namespace App;

use DOMElement;
use Generator;
use RuntimeException;
use XMLReader;

final class GmlParcelReader
{
    private const NS_CP = 'http://inspire.ec.europa.eu/schemas/cp/4.0';
    private const NS_GML = 'http://www.opengis.net/gml/3.2';
    private const NS_GN = 'http://inspire.ec.europa.eu/schemas/gn/4.0';

    public function __construct(private string $path) {}

    public function read(): Generator
    {
        $reader = new XMLReader();
        if (! $reader->open($this->path)) {
            throw new RuntimeException("Cannot open {$this->path}");
        }

        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->namespaceURI !== self::NS_CP) {
                continue;
            }

            if ($reader->localName === 'CadastralZoning') {
                yield $this->parseArea($reader->expand());
                $reader->next();
            } elseif ($reader->localName === 'CadastralParcel') {
                yield $this->parseParcel($reader->expand());
                $reader->next();
            }
        }
        $reader->close();
    }

    private function parseArea(DOMElement $element): array
    {
        return [
            'type'  => 'area',
            'code'     => (int) $this->text($element, self::NS_CP, 'nationalCadastalZoningReference'),
            'name'     => $this->text($element, self::NS_GN, 'text'),
            'geometry' => $this->geometry($element),
        ];
    }

    private function parseParcel(DOMElement $element): array
    {
   
        $reference = $this->text($element, self::NS_CP, 'nationalCadastralReference');

  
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


    private function text(DOMElement $element, string $namespace, string $name): string
    {
        $found = $element->getElementsByTagNameNS($namespace, $name)->item(0);

        return $found !== null ? trim($found->textContent) : '';
    }
}
