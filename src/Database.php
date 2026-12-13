<?php

declare(strict_types=1);

namespace App;

use PDO;

final class Database
{
    private PDO $pdo;
    public function __construct(string $dbPath)
    {
        $dir = dirname($dbPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $this->pdo = new PDO('sqlite:' . $dbPath);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    public function connection(): PDO
    {
        return $this->pdo;
    }

    public function createSchema(): void
    {
        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS cadastral_areas (
                code INTEGER PRIMARY KEY,
                name TEXT NOT NULL, 
                geometry TEXT NOT NULL 
            )
        ');

        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS parcels (
                id INTEGER PRIMARY KEY,
                area_code INTEGER NOT NULL, 
                label TEXT NOT NULL, 
                area_m2 INTEGER, 
                geometry TEXT NOT NULL, 
                min_lon REAL NOT NULL, 
                min_lat REAL NOT NULL, 
                max_lon REAL NOT NULL, 
                max_lat REAL NOT NULL 
            )
        ');

        $this->pdo->exec('CREATE INDEX IF NOT EXISTS parcels_box_index ON parcels (min_lon, max_lon, min_lat, max_lat) ');
    }


}