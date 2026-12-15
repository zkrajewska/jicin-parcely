<?php

declare(strict_types=1);
/**
 * Loads all GML files from data/raw/ into the SQLite database data/parcels.sqlite.
 *
 * Run from the project folder: php scripts/import.php
 */

require __DIR__ . '/../vendor/autoload.php';

use App\Database;
use App\GmlParcelReader;

// Find all downloaded files.
$files = glob(__DIR__ . '/../data/raw/*.xml');
if ($files === []) {
    exit("No files in data/raw/. Download them first. \n");
}

// Open the database and create the tables.
$database = new Database(__DIR__ . '/../data/parcels.sqlite');
$database->createSchema();
$pdo = $database->connection();

// Prepared statements: the SQL is prepared once, then run many times with different values.
// "INSERT OR REPLACE" = if the row already exists, overwrite it (so the import can be run again).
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

    // A transaction saves everything at once at the end: much faster than one save per row.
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

/**
 * Finds the smallest rectangle around a shape:
 * the lowest and highest longitude and latitude of all its points.
 */
function boundingBox(array $geometry): array
{
    // Put all points of all rings (and all polygons) into one flat list.
    $points = $geometry['type'] === 'Polygon'
        ? array_merge(...$geometry['coordinates'])
        : array_merge(...array_merge(...$geometry['coordinates']));

    $lons = array_column($points, 0); // all longitudes
    $lats = array_column($points, 1); // all latitudes

    return [
        'min_lon' => min($lons),
        'min_lat' => min($lats),
        'max_lon' => max($lons),
        'max_lat' => max($lats),
    ];
}
