<?php

/*
 * Hostinger front controller for public_html/index.php.
 *
 * Hostinger serves public_html as the website root and the document root
 * cannot be changed, so the Laravel application lives one folder up in
 * ../taleemerp and only public files are placed here. Copy this file to
 * public_html/index.php once (the deploy never overwrites it).
 */

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$app_path = __DIR__.'/../taleemerp';

if (file_exists($maintenance = $app_path.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $app_path.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $app_path.'/bootstrap/app.php';

// Serve assets, favicon and build files from public_html.
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
