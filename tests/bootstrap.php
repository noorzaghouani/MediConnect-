<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

new Dotenv()->bootEnv(dirname(__DIR__).'/.env');

$_SERVER['TEST_TOKEN'] ??= (string) getmypid();
register_shutdown_function(static function (): void {
    $base = dirname(__DIR__).'/var/test'.$_SERVER['TEST_TOKEN'].'.db';
    if (is_file($base)) {
        unlink($base);
    }
});
