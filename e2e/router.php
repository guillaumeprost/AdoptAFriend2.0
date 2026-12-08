<?php

// Router for PHP's built-in server (see playwright.config.ts): serve real files
// from public/, hand everything else (routes, /assets/* from AssetMapper) to Symfony.
$file = __DIR__ . '/../public' . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($_SERVER['REQUEST_URI'] !== '/' && is_file($file)) {
    return false;
}

// The built-in server does not put environment variables in $_SERVER, where Symfony
// looks first: copy them (APP_ENV, DATABASE_URL…) as php-fpm would.
foreach (getenv() as $name => $value) {
    if (!isset($_SERVER[$name])) {
        $_SERVER[$name] = $_ENV[$name] = $value;
    }
}

$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/../public/index.php';
require __DIR__ . '/../public/index.php';
