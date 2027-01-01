<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

foreach (['../storage/framework/sessions', '../storage/framework/views', '../storage/framework/cache/data', '../storage/logs', '../storage/app/public/uploads', '../bootstrap/cache'] as $dir) {
    $full = __DIR__ . '/' . $dir;
    if (!is_dir($full)) {
        @mkdir($full, 0775, true);
    }
}

$envFile = __DIR__ . '/../.env';
$envExample = __DIR__ . '/../.env.example';
if (!is_file($envFile) && is_file($envExample)) {
    $raw = file_get_contents($envExample);
    $key = 'base64:' . base64_encode(random_bytes(32));
    $raw = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY=' . $key, $raw);
    @file_put_contents($envFile, $raw, LOCK_EX);
}

if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/../vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
