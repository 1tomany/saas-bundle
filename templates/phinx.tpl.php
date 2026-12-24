<?= "<?php\n"; ?>

use OneToMany\SaasBundle\Helper\PhinxHelper;
use Symfony\Component\Dotenv\Dotenv;

require_once __DIR__.'/vendor/autoload.php';

new Dotenv()->bootEnv(__DIR__.'/.env');

return [
    'paths' => [
        'migrations' => '%%PHINX_CONFIG_DIR%%/migrations',
    ],
    'templates' => [
        'style' => 'up_down',
    ],
    'environments' => PhinxHelper::createEnvironments(...[
        'project' => '<?= $project; ?>',
        'environment' => $_SERVER['APP_ENV'],
        'databaseUrl' => $_SERVER['DATABASE_URL'] ?? null,
    ]),
    'version_order' => 'creation',
];
