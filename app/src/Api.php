<?php

declare(strict_types=1);

namespace Chat;

use Chat\Auth\AuthRoutes;
use Chat\Bible\BibleRoutes;
use Chat\Http\Edge;
use Chat\Http\HealthRoutes;
use Chat\Http\Router;
use Chat\Library\LibraryRoutes;
use Chat\Notes\NoteRoutes;
use Chat\Reflections\ReflectionRoutes;
use Chat\Tags\TagRoutes;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ResponseFactory;

final class Api
{
    /** @return App<\Psr\Container\ContainerInterface|null> */
    public static function create(Services $services): App
    {
        $app = AppFactory::create(new ResponseFactory());
        $routes = new Router($app);
        HealthRoutes::register($routes, $services);
        AuthRoutes::register($routes, $services);
        ReflectionRoutes::register($routes, $services);
        TagRoutes::register($routes, $services);
        NoteRoutes::register($routes, $services);
        BibleRoutes::register($routes, $services);
        LibraryRoutes::register($routes, $services);

        $app->addRoutingMiddleware();
        $app->add(new Edge($services->origins(), $services->log(...)));
        return $app;
    }
}
