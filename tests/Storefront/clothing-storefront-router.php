<?php

$test = require __DIR__.'/environment.php';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/storage/(Products|DescriptionImages)/([a-z0-9-]+\.png)$#D', $path, $match)) {
    $file = $test['directory'].'/public/'.$match[1].'/'.$match[2];
    if (is_file($file)) {
        header('Content-Type: image/png');
        readfile($file);

        return;
    }
}
require __DIR__.'/router.php';
