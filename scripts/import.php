<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;
use App\GmlParcelReader;


$files = glob(__DIR__ . '/../data/raw/*.xml');
if ($files === []) {
    exit("No files in data/raw/. Download them first. \n");
}

$database = new Database(__DIR__ . '/../data/parcels.sqlite');
$database->createSchema();
$pdo = $database->connection();

$insertArea = $pdo->prepare('
    INSERT OR REPLACE INTO cadastral_areas (code, name, geometry)
    VALUES (:code, :name, :geometry) 
');

$insertParcel = $pdo->prepare('
    INSERT OR REPLACE INTO parcels (id, area_code, label, area_m2, geometry, min_lon, min_lat, max_lon, max_lat)
    VALUES (:id, :area_code, :label, :area_m2, :geometry, :min_lon, :min_lat, :max_lon, :max_lat)
');

foreach ($files as $file) {
    $count = 0;

    $pdo->beginTransaction();

    foreach ((new GmlParcelReader($file))->read() as $item) {
        if ($item['type'] === 'area') {
            $insertArea->execute([
                'code' => $item['code'],
                'name' => $item['name'],
                'geometry' => json_encode($item['geometry']),
            ]);
            continue;
        }

        $insertParcel->execute([
            'id' => $item['id'],
            'area_code' => $item['area_code'],
            'label' => $item['label'],
            'area_m2' => $item['area_m2'],
            'geometry' => json_encode($item['geometry']),
            ...boundingBox($item['geometry'],)
        ]);
        $count++;
    }
    $pdo->commit();
    echo basename($file) . ": $count parcels\n";
}

function boundingBox(array $geometry): array
{
    $points = $geometry['type'] === 'Polygon'
        ? array_merge(...$geometry['coordinates'])
        : array_merge(...array_merge(...$geometry['coordinates']));

    $lons = array_column($points, 0);
    $lats = array_column($points, 1);

    return [
        'min_lon' => min($lons),
        'min_lat' => min($lats),
        'max_lon' => max($lons),
        'max_lat' => max($lats),
    ];
}
