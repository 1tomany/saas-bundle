<?php

namespace Deployer;

require 'recipe/symfony.php';
require 'contrib/phinx.php';

set('application', '__PROJECT__');
set('repository', '__REPOSITORY__');
set('writable_mode', 'chown');
set('keep_releases', 10);
set('env', ['NO_COLOR' => '1', 'APP_ENV' => 'prod']);
set('composer_options', '--no-dev --no-interaction --no-progress --no-scripts --optimize-autoloader --prefer-dist');
set('phinx', ['environment' => 'prod', 'configuration' => 'phinx.php']);
set('phinx_path', '{{release_path}}/vendor/bin/phinx');

host('prod')
    ->set('hostname', '__DOMAIN__')
    ->set('remote_user', 'www-data')
    ->set('deploy_path', '/srv/__PROJECT__/www');

set('branch', function (): string {
    $tags = trim(run('git ls-remote --tags --refs --sort=v:refname {{repository}}'));

    $tag = explode('refs/tags/', array_last(explode("\n", $tags)), 2)[1] ?? 'HEAD';
    if (!preg_match('~^[a-zA-Z0-9][a-zA-Z0-9._/+\-]*$~D', $tag)) {
        throw new \RuntimeException('Unsupported Git tag name.');
    }

    return $tag;
});

task('deploy:dump-version', function (): void {
    $values = [
        'APP_VERSION='.get('target'),
        'APP_REVISION='.substr(get('release_revision'), 0, 7),
    ];

    run('echo '.escapeshellarg(implode("\n", $values)).' > {{release_path}}/.env.prod.local');
});

task('assets:install', function (): void {
    within('{{release_path}}', function (): void {
        $commands = run('{{bin/console}} list --raw');
        foreach (['tailwind:build --minify', 'importmap:install', 'asset-map:compile', 'assets:install public'] as $command) {
            if (str_contains("\n".$commands, "\n".explode(' ', $command)[0].' ')) {
                run('{{bin/console}} '.$command.' --no-interaction');
            }
        }
    });
});

task('services:restart', function (): void {
    if (test('[ -x /usr/local/bin/cachetool ] && [ -S /run/php/php8.5-fpm.sock ]')) {
        run('{{bin/php}} /usr/local/bin/cachetool opcache:reset --fcgi=/run/php/php8.5-fpm.sock');
    }

    if (test('[ -f {{release_path}}/config/services/symfony-messenger.service ]')) {
        run('mkdir -p ~/.config/systemd/user');
        run('cp {{release_path}}/config/services/symfony-messenger.service ~/.config/systemd/user/');
        run('systemctl --user daemon-reload');
        run('systemctl --user enable symfony-messenger.service');
        run('systemctl --user restart symfony-messenger.service');
    }
});

after('deploy:vendors', 'deploy:dump-version');
if (is_file(__DIR__.'/config/secrets/prod/prod.encrypt.public.php')) {
    add('shared_files', ['config/secrets/prod/prod.decrypt.private.php']);
    task('deploy:dump-secrets', function (): void {
        run('{{bin/console}} secrets:decrypt-to-local --force --silent');
    });
    before('deploy:dump-env', 'deploy:dump-secrets');
}
after('deploy:dump-version', 'deploy:dump-env');
after('deploy:cache:clear', 'assets:install');
before('deploy:symlink', 'phinx:migrate');
after('deploy:symlink', 'services:restart');
after('deploy:failed', 'deploy:unlock');
