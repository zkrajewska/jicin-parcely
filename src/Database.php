<?php

declare(strict_types=1);

namespace App;

use PDO;

/**
 * Works with the SQLite database file (data/parcels.sqlite).
 * Opens the connection and creates the tables.
 */
final class Database
{
    /** The open connection to the database. */    
    private PDO $pdo;

    /**
     * Runs automatically when we write "new Database(...)".
     * Makes sure the folder exists, then opens the database file
     * (SQLite creates the file itself if it does not exist yet).
     */
    public function __construct(string $dbPath)
    {
         // data/ is in .gitignore, so after "git clone" it may not exist yet.
        $dir = dirname($dbPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $this->pdo = new PDO('sqlite:' . $dbPath);
        // On an SQL error, throw an exception instead of failing silently.
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // Return rows as ['column' => value] arrays.
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    /**
     * Gives the open connection to other code that needs to run SQL.
     */
    public function connection(): PDO
    {
        return $this->pdo;
    }

    /**
     * Creates the tables if they are not there yet.
     * "IF NOT EXISTS" means it is safe to run this many times.
     */
    public function createSchema(): void
    {
        // Cadastral areas (katastrální území): code, name and outline.
        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS cadastral_areas (
                code INTEGER PRIMARY KEY,
                name TEXT NOT NULL, 
                geometry TEXT NOT NULL 
            )
        ');

        // Parcels. min/max lon/lat = the smallest rectangle around the parcel
        // ("bounding box"), so we can quickly find parcels visible on the map.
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

        // An index is like the index at the end of a book:
        // the database finds parcels by coordinates without reading every row.
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS parcels_box_index ON parcels (min_lon, max_lon, min_lat, max_lat) ');
    }


}