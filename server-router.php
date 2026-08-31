<?php

/* Tiny router for `php -S` demo servers: serve real files straight from
   public/, hand everything else to Laravel. */

$public = __DIR__.'/public';
$path = realpath($public.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

if ($path !== false && str_starts_with($path, realpath($public)) && is_file($path)) {
    return false; // let the built-in server stream the asset
}

require $public.'/index.php';
