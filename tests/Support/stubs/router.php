<?php
// For PHP's built-in server: real files are served as they are, and every other
// address goes to index.php, as the Apache rewrite rule does. (Without this, PHP 7
// treats an address ending in a dot, such as ".../author/O.", as a missing file.)
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($path !== '/' && is_file($_SERVER['DOCUMENT_ROOT'].$path)) {
    return false;
}
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'].'/index.php';
$_SERVER['PATH_INFO']       = $path;
$_SERVER['PHP_SELF']        = '/index.php'.$path;
require $_SERVER['DOCUMENT_ROOT'].'/index.php';
