<?= "<?php\n"; ?>

namespace Deployer;

use function array_last;
use function ctype_alnum;
use function escapeshellarg;
use function explode;
use function implode;
use function is_file;
use function json_decode;
use function json_validate;
use function sprintf;
use function str_contains;
use function str_replace;
use function substr;
use function trim;

use const JSON_THROW_ON_ERROR;

require 'recipe/symfony.php';
require 'contrib/phinx.php';

// Application settings
set('application', '<?= $project; ?>');

// Git settings
set('repository', '<?= $repository; ?>');

set('branch', function (): string {
    $tags = run('git ls-remote --tags --refs --sort=v:refname {{repository}}');

    if ('' === $tags = trim($tags)) {
        return 'HEAD';
    }

    $tag = explode('refs/tags/', array_last(explode("\n", $tags)), 2)[1] ?? '';

    // The tag is used in shell commands and written to an .env file
    if (!ctype_alnum(str_replace(['+', '-', '.', '/', '_'], '', $tag))) {
        throw new \RuntimeException(sprintf('The Git tag "%s" is not valid.', $tag));
    }

    return $tag;
});

// Server settings
set('writable_mode', 'chown');

// Environment settings
set('keep_releases', 10);

set('env', [
    'NO_COLOR' => '1',
    'APP_ENV' => 'prod',
]);

// Composer settings
set('composer_options', '--no-dev --no-interaction --no-progress --no-scripts --optimize-autoloader --prefer-dist');

// Symfony settings
set('console_commands', function (): string {
    return run('{{bin/console}} list --raw');
});

// Phinx settings
add('shared_files', ['phinx.php']);

set('phinx', [
    'environment' => 'prod',
    'configuration' => 'phinx.php',
]);

set('phinx_path', '{{release_path}}/vendor/bin/phinx');

// systemd settings
set('systemd_messenger_unit', 'symfony-messenger.service');
set('systemd_messenger_unit_path', '{{release_path}}/config/server/systemd/{{systemd_messenger_unit}}');

// Host settings
host('prod')
    ->set('hostname', '<?= $domain; ?>')
    ->set('remote_user', 'www-data')
    ->set('deploy_path', '/srv/<?= $project; ?>/www');

// Application specific tasks
task('deploy:dump-version', function (): void {
    $localEnvContents = implode("\n", [
        'APP_VERSION="'.get('target').'"',
        'APP_REVISION="'.substr(get('release_revision'), 0, 7).'"',
    ]);

    run('echo '.escapeshellarg($localEnvContents).' > {{release_path}}/.env.prod.local');
});

task('deploy:dump-secrets', function (): void {
    run('{{bin/console}} secrets:decrypt-to-local --force --silent');
});

task('tailwindcss:build', function (): void {
    if (str_contains(get('console_commands'), 'tailwind:build')) {
        run('{{bin/console}} tailwind:build --minify --no-interaction');
    }
});

task('importmap:install', function (): void {
    if (str_contains(get('console_commands'), 'importmap:install')) {
        run('{{bin/console}} importmap:install --no-interaction');
    }
});

task('asset-map:compile', function (): void {
    if (str_contains(get('console_commands'), 'asset-map:compile')) {
        run('{{bin/console}} asset-map:compile --no-interaction');
    }
});

task('public-assets:install', function (): void {
    if (str_contains(get('console_commands'), 'assets:install')) {
        run('{{bin/console}} assets:install public --no-interaction');
    }
});

task('assets:install', [
    'tailwindcss:build',
    'importmap:install',
    'asset-map:compile',
    'public-assets:install',
]);

task('opcache:reset', function (): void {
    if (test('[ -x /usr/local/bin/cachetool ] && [ -S /run/php/php8.5-fpm.sock ]')) {
        run('{{bin/php}} /usr/local/bin/cachetool opcache:reset --fcgi=/run/php/php8.5-fpm.sock');
    }
});

task('systemd:uninstall', function (): void {
    if (!test('[ -f {{systemd_messenger_unit_path}} ]')) {
        return;
    }

    $output = run('systemctl --user --type=service --all --no-pager --output=json list-units');

    if (json_validate($output)) {
        $unitsToDisable = [];

        /**
         * @var list<
         *   array{
         *     active: 'active'|'inactive',
         *     unit: non-empty-string,
         *     description: non-empty-string,
         *   }
         * > $systemdUnits
         */
        $systemdUnits = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

        foreach ($systemdUnits as $systemdUnit) {
            if (str_contains($systemdUnit['description'], 'Symfony')) {
                $unitsToDisable[] = escapeshellarg($systemdUnit['unit']);
            }
        }

        // Disables user systemd units
        if ([] !== $unitsToDisable) {
            run('systemctl --user disable --now '.implode(' ', $unitsToDisable));
        }

        // Removes the unit files and any lingering "*.wants" symlinks
        run('find "${HOME}/.config/systemd/user/" \( -type f -o -type l \) -name "*messenger*.service" -print -delete');

        // Reload systemd so changes take effect
        run('systemctl --user daemon-reload');
    }
});

task('systemd:restart', function (): void {
    if (test('[ -f {{systemd_messenger_unit_path}} ]')) {
        run('mkdir -p ${HOME}/.config/systemd/user/');
        run('cp {{systemd_messenger_unit_path}} ${HOME}/.config/systemd/user/');
        run('systemctl --user daemon-reload');
        run('systemctl --user enable {{systemd_messenger_unit}}');
        run('systemctl --user restart {{systemd_messenger_unit}}');
    }
});

task('services:restart', [
    'opcache:reset',
    'systemd:restart',
]);

// Deployment hooks
after('deploy:vendors', 'deploy:dump-version');
after('deploy:dump-version', 'deploy:dump-env');
after('deploy:cache:clear', 'assets:install');
before('phinx:migrate', 'systemd:uninstall');
before('deploy:symlink', 'phinx:migrate');
after('deploy:symlink', 'services:restart');

// Secrets are only decrypted if the project has a production vault
if (is_file(__DIR__.'/config/secrets/prod/prod.encrypt.public.php')) {
    add('shared_files', ['config/secrets/prod/prod.decrypt.private.php']);
    before('deploy:dump-env', 'deploy:dump-secrets');
}

// Failure hooks
after('deploy:failed', 'deploy:unlock');
