<?php

declare(strict_types=1);

use Chat\Api;
use Chat\Env;
use Chat\Services;

/* In the repository the application is one folder up; in a release it is app/. */
$app = is_dir(__DIR__ . '/app') ? __DIR__ . '/app' : dirname(__DIR__);
require $app . '/vendor/autoload.php';

ini_set('display_errors', '0');
ini_set('log_errors', '1');

/* On the host, settings live beside the public folder, where no URL reaches. */
$file = getenv('CHAT_ENV_FILE') ?: $app . '/.env';
$defaults = [];
if ($app === __DIR__ . '/app') {
    $file = getenv('CHAT_ENV_FILE') ?: dirname(__DIR__) . '/private/chat.env';
    /* A release is always on a public address: cookies are for HTTPS only, even if the file forgets to say so. */
    $defaults = ['NODE_ENV' => 'production'];
}
$services = new Services(Env::load($file, $defaults));
Api::create($services)->run();

/* The answer is sent first; mail and the like happen after the person has it. */
foreach (['fastcgi_finish_request', 'litespeed_finish_request'] as $finish) {
    if (function_exists($finish)) {
        $finish();
        break;
    }
}
$services->runLater();
