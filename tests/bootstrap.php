<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

$_ENV['APP_SECRET'] = $_SERVER['APP_SECRET'] = bin2hex(random_bytes(32));
