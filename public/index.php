<?php 

declare(strict_types= 1);

use App\Controller\ParcelController;
use App\Database;
use App\Repository\ParcelRepository;
use App\Router;

require __DIR__ . '/../vendor/autoload.php';

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file(__DIR__ . $path)) {
    return false;
}

$database = new Database(__DIR__ . '/../data/parcels.sqlite');
$controller = new ParcelController(new ParcelRepository($database->connection()));


$router = new Router();
$router->get('#^/$#', fn () => readfile(__DIR__ . '/../views/map.html'));
$router->get('#^/api/parcels$#', fn () => $controller->index($_GET));
$router->get('#^/api/parcels/(\d+)$#', fn (string $id) => $controller->show((int) $id));
$router->get('#^/api/areas$#', fn () => $controller->areas());

$router->dispatch($_SERVER['REQUEST_METHOD'], $path);