<?php

declare(strict_types=1);

namespace Chat;

use Chat\Auth\AuthRoutes;
use Chat\Http\Edge;
use Chat\Http\HealthRoutes;
use Chat\Http\Router;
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

        $app->addRoutingMiddleware();
        $app->add(new Edge($services->origins(), $services->log(...)));
        return $app;
    }
}
