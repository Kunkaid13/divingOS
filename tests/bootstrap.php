<?php

declare(strict_types=1);

use DivingOS\Core\Support\Config;

require dirname(__DIR__) . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

Config::load(dirname(__DIR__) . '/config');
