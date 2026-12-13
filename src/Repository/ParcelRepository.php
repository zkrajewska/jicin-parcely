<?php

declare(strict_types= 1);

namespace App\Repository;

use PDO;

final class ParcelRepository
{
    public function __construct(private PDO $pdo)
    {

    }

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

    public function findAllAreas(): array
    {
        return $this->pdo->query('SELECT code, name, geometry FROM cadastral_areas')->fetchAll();
    }
}