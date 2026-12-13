<?php

declare(strict_types= 1);

namespace App\Controller;

use App\Http\JsonResponse;
use App\Repository\ParcelRepository;

final class ParcelController
{
    private const MAX_PARCELS = 5000;

    public function __construct(private ParcelRepository $parcels) 
    {

    }

    public function index(array $query): void
    {
        $bbox = $this->parseBoundingBox($query['bbox'] ?? '');
        if ($bbox === null) {
            JsonResponse::send(['error' => 'Parametr bbox=minLon,minLat,maxLon,maxLat is required.'], 400);
            return;
        }

        $rows = $this->parcels->findInBoundingBox(...$bbox, limit: self::MAX_PARCELS);

        $features = array_map(fn (array $row) => [
            'type'       => 'Feature',
            'id'         => $row['id'],
            'properties' => ['label' => $row['label']],
            'geometry'   => json_decode($row['geometry'], true),
        ], $rows);

        JsonResponse::send(['type' => 'FeatureCollection', 'features' => $features]);
    }

    public function show(int $id): void
    {
        $parcel = $this->parcels->findById($id);
        if ($parcel === null) {
            JsonResponse::send(['error' => 'Parcel not found.'], 404);
            return;
        }

        JsonResponse::send([
            'id'        => $parcel['id'],
            'label'     => $parcel['label'],
            'area_m2'   => $parcel['area_m2'],
            'area_code' => $parcel['area_code'],
            'area_name' => $parcel['area_name'],
            // Official ČÚZK page with owners and more details.
            'cuzk_url'  => 'https://nahlizenidokn.cuzk.gov.cz/ZobrazObjekt.aspx?typ=parcela&id=' . $parcel['id'],
            'geometry'  => json_decode($parcel['geometry'], true),
        ]);
    }

    public function areas(): void
    {
        $features = array_map(fn (array $row) => [
            'type'       => 'Feature',
            'id'         => $row['code'],
            'properties' => ['code' => $row['code'], 'name' => $row['name']],
            'geometry'   => json_decode($row['geometry'], true),
        ], $this->parcels->findAllAreas());

        JsonResponse::send(['type' => 'FeatureCollection', 'features' => $features]);
    }

    private function parseBoundingBox(string $bbox): ?array
    {
        $parts = explode(',', $bbox);
        if (count($parts) !== 4) {
            return null;
        }

        foreach ($parts as $part) {
            if (!is_numeric($part)) {
                return null;
            }
        }

        return array_map('floatval', $parts);
    }
}