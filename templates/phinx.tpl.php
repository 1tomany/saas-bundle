<?= "<?php\n"; ?>

return [
    'paths' => [
        'migrations' => '%%PHINX_CONFIG_DIR%%/migrations',
    ],
    'templates' => [
        'style' => 'up_down',
    ],
    'environments' => [
        'default_environment' => 'test',
        'dev' => [
            'adapter' => 'pgsql',
            'host' => getenv('PHINX_DB_HOST') ?: '127.0.0.1',
            'name' => '<?= $project; ?>',
            'user' => '<?= $project; ?>',
            'pass' => '',
            'port' => '5432',
            'charset' => 'utf8',
        ],
        'test' => [
            'adapter' => 'pgsql',
            'host' => getenv('PHINX_DB_HOST') ?: '127.0.0.1',
            'name' => '<?= $project; ?>_test',
            'user' => '<?= $project; ?>',
            'pass' => '',
            'port' => '5432',
            'charset' => 'utf8',
        ],
    ],
    'version_order' => 'creation',
];
