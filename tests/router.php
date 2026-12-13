<?php
// Local HTTP router for the WordPress integration fixture.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = $_SERVER['DOCUMENT_ROOT'] . $path;
if ($path !== '/' && (is_file($file) || is_dir($file))) {
    return false;
}
require $_SERVER['DOCUMENT_ROOT'] . '/index.php';
