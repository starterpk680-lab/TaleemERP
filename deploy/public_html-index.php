<?php

/*
 * Hostinger front controller → copy to public_html/index.php (once).
 *
 * Hostinger serves public_html as the website root, so the Laravel app lives
 * outside it (by default in your home folder: ~/taleemerp) and only public
 * files are placed in public_html.
 */

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$candidates = [
    __DIR__.'/../../../taleemerp',   // ~/taleemerp  (public_html = ~/domains/<domain>/public_html)
    __DIR__.'/../taleemerp',         // ~/domains/<domain>/taleemerp
];

$app_path = null;
foreach ($candidates as $candidate) {
    if (is_file($candidate.'/vendor/autoload.php')) {
        $app_path = realpath($candidate);
        break;
    }
}

if ($app_path === null) {
    http_response_code(503);
    exit('TaleemERP is not installed yet.');
}

if (file_exists($maintenance = $app_path.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $app_path.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $app_path.'/bootstrap/app.php';

// Serve assets, favicon and build files from public_html.
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
