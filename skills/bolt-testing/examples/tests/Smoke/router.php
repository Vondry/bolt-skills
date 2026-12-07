<?php

declare(strict_types=1);

/*
 * Router for PHP's built-in server, started by ProductionServer (bolt-testing):
 *   php -d variables_order=EGPCS -S 127.0.0.1:PORT -t public tests/Smoke/router.php
 * Serves existing files from public/ and sends everything else to Bolt's front controller.
 */

$root = is_string($_SERVER['DOCUMENT_ROOT'] ?? null) ? $_SERVER['DOCUMENT_ROOT'] : __DIR__ . '/../../public';
$uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
$path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));
if ($path !== '/' && is_file($root . $path)) {
    return false;
}

// The built-in server keeps its environment out of $_SERVER (variables_order GPCS), so Symfony's
// Dotenv would overwrite the production values the server is started with (APP_ENV=prod, the copied
// databases, a mailer that sends nothing) with those of .env.local. As on the CLI, the environment wins.
foreach (getenv() as $name => $value) {
    $_SERVER[$name] ??= $value;
}

$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';

require $root . '/index.php';
