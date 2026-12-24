<?php

use OneToMany\SaasBundle\Database\PostgresConfiguration;
use Symfony\Component\Dotenv\Dotenv;

require_once __DIR__.'/vendor/autoload.php';

new Dotenv()->bootEnv(__DIR__.'/.env');

$environment = $_SERVER['APP_ENV'];
$url = $_SERVER['DATABASE_URL'] ?? null;
if (null === $url && 'prod' !== $environment) {
    $url = 'postgresql://__PROJECT__@127.0.0.1:5432/__PROJECT__';
}

return [
    'paths' => [
        'migrations' => '%%PHINX_CONFIG_DIR%%/migrations',
    ],
    'templates' => [
        'style' => 'up_down',
    ],
    'environments' => PostgresConfiguration::environments($url ?? throw new RuntimeException('Set DATABASE_URL in production.'), $environment),
    'version_order' => 'creation',
];
