<?php

declare(strict_types=1);

use Chat\Api;
use Chat\Env;
use Chat\Services;

require dirname(__DIR__) . '/vendor/autoload.php';

ini_set('display_errors', '0');
ini_set('log_errors', '1');

$env = Env::load(getenv('CHAT_ENV_FILE') ?: dirname(__DIR__) . '/.env');
$services = new Services($env);
Api::create($services)->run();

/* The answer is sent first; mail and the like happen after the person has it. */
foreach (['fastcgi_finish_request', 'litespeed_finish_request'] as $finish) {
    if (function_exists($finish)) {
        $finish();
        break;
    }
}
$services->runLater();
