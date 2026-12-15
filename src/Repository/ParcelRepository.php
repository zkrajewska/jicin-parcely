<?php

declare(strict_types= 1);

namespace App\Repository;

use PDO;

/**
 * Model: the only place that reads parcels and cadastral areas from the database.
 */
final class ParcelRepository
{
    public function __construct(private PDO $pdo)
    {

    }

    /**
     * Finds parcels whose bounding box touches the given rectangle on the map.
     * Two rectangles overlap when neither is completely left/right/above/below the other.
     */
    public function findInBoundingBox(float $minLon, float $minLat, float $maxLon, float $maxLat, int $limit): array 
    {
        $statement = $this->pdo->prepare('
            SELECT id, label, geometry
            FROM parcels
            WHERE max_lon >= :minLon AND min_lon <= :maxLon 
            AND max_lat >= :minLat AND min_lat <= :maxLat
            LIMIT :limit
        ');
        $statement->bindValue('minLon', $minLon);
        $statement->bindValue('minLat', $minLat);
        $statement->bindValue('maxLon', $maxLon);
        $statement->bindValue('maxLat', $maxLat);
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

     /**
     * Finds one parcel by its ČÚZK ID, together with the name of its cadastral area.
     * Returns null when there is no such parcel.
     */
    public function findById(int $id): ?array
    {
        $statement = $this->pdo->prepare('
            SELECT p.id, p.label, p.area_m2, p.area_code, a.name AS area_name, p.geometry
            FROM parcels p
            JOIN cadastral_areas a ON a.code = p.area_code
            WHERE p.id = :id
        ');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }


    /**
     * Returns all cadastral areas (code, name and outline).
     */
    public function findAllAreas(): array
    {
        return $this->pdo->query('SELECT code, name, geometry FROM cadastral_areas')->fetchAll();
    }
}