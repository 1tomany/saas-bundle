<?php

namespace OneToMany\SaasBundle\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

use function basename;
use function dirname;
use function filter_var;
use function is_link;
use function is_string;
use function json_decode;
use function parse_url;
use function preg_match;
use function str_contains;
use function strtolower;
use function strtr;
use function trim;

use const FILTER_FLAG_HOSTNAME;
use const FILTER_VALIDATE_DOMAIN;
use const FILTER_VALIDATE_IP;
use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;
use const PHP_URL_HOST;

#[AsCommand(
    name: 'saas:install',
    description: 'Set up the project scripts, error page and development tools',
)]
final readonly class InstallCommand
{
    private const array DEV_PACKAGES = [
        'deployer/deployer' => '^8.0.5',
        'symfony/ai-mate' => '^0.15',
        'symfony/ai-monolog-mate-extension' => '^0.15',
        'symfony/ai-symfony-mate-extension' => '^0.15',
    ];

    public function __construct(
        private string $projectDirectory,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Public hostname, e.g. extract.dev')] ?string $domain = null,
        #[Option('Git SSH or HTTPS URL, defaults to origin')] ?string $repository = null,
        #[Option('Project slug used for the deploy path and local database defaults')] ?string $project = null,
        #[Option('Only create missing project files')] bool $skipTools = false,
    ): int {
        $files = new Filesystem();
        $root = $this->projectDirectory;
        $source = dirname(__DIR__, 2).'/resources';
        $project ??= strtolower(basename($root));

        if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,57}$/D', $project)) {
            throw new \InvalidArgumentException('Pass --project with a short lowercase name using letters, digits, underscores or hyphens.');
        }

        $values = ['__PROJECT__' => $project];
        if (!$files->exists($root.'/deploy.php')) {
            $domain ??= $this->getDomain() ?? $io->ask('Public domain');
            if (!is_string($domain) || !$this->isValidDomain($domain)) {
                throw new \InvalidArgumentException('Provide a public hostname with --domain, e.g. --domain=extract.dev.');
            }

            $repository ??= $this->getOrigin() ?? $io->ask('Git repository', 'git@github.com:1tomany/'.$project.'.git');
            if (!is_string($repository) || !preg_match('~^(?:git@[\w.-]+:|https://[\w.-]+/|ssh://git@[\w.-]+(?::[0-9]+)?/)[\w./-]+$~D', $repository)) {
                throw new \InvalidArgumentException('Provide a credential-free Git SSH or HTTPS URL with --repository.');
            }

            $values['__DOMAIN__'] = $domain;
            $values['__REPOSITORY__'] = $repository;
        }

        foreach ([
            'build.sh',
            'deploy.php',
            'phinx.php',
            'config/packages/onetomany_saas.yaml',
            'templates/error.html.twig',
            'migrations/.gitignore',
        ] as $path) {
            $target = $root.'/'.$path;
            if ($files->exists($target) || is_link($target)) {
                $io->writeln('Keeping '.$path);
                continue;
            }

            $contents = 'migrations/.gitignore' === $path ? '' : $files->readFile($source.'/'.basename($path));
            $files->dumpFile($target, strtr($contents, $values));
            if ('build.sh' === $path) {
                $files->chmod($target, 0755);
            }
            $io->writeln('Created '.$path);
        }

        if (!$skipTools) {
            $this->installTools($io, $files);
        }

        $io->success('Project setup complete.');

        return Command::SUCCESS;
    }

    private function getDomain(): ?string
    {
        $uri = $_SERVER['DEFAULT_URI'] ?? null;
        $domain = $_SERVER['APP_DOMAIN'] ?? (is_string($uri) ? parse_url($uri, PHP_URL_HOST) : null);

        return is_string($domain) && $this->isValidDomain($domain) ? $domain : null;
    }

    private function isValidDomain(string $domain): bool
    {
        return str_contains($domain, '.') && !filter_var($domain, FILTER_VALIDATE_IP)
            && false !== filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME);
    }

    private function getOrigin(): ?string
    {
        $git = new Process(['git', 'config', '--get', 'remote.origin.url'], $this->projectDirectory);
        $git->run();

        return $git->isSuccessful() ? trim($git->getOutput()) : null;
    }

    private function installTools(SymfonyStyle $io, Filesystem $files): void
    {
        $manifest = $this->projectDirectory.'/composer.json';
        /** @var array{require?: array<string,string>, require-dev?: array<string,string>} $composer */
        $composer = json_decode($files->readFile($manifest), true, flags: JSON_THROW_ON_ERROR);
        $missing = [];
        foreach (self::DEV_PACKAGES as $package => $constraint) {
            if (!isset($composer['require-dev'][$package]) && !isset($composer['require'][$package])) {
                $missing[] = $package.':'.$constraint;
            }
        }

        if ($missing) {
            $this->run($io, ['composer', 'require', '--dev', '--no-interaction', ...$missing]);
        }

        if (!$files->exists([$this->projectDirectory.'/vendor/bin/mate', $this->projectDirectory.'/vendor/bin/dep'])) {
            $this->run($io, ['composer', 'install', '--no-interaction']);
        }

        $before = $files->readFile($manifest);
        $this->run($io, [PHP_BINARY, 'vendor/bin/mate', 'init', '--no-interaction']);
        if ($before !== $files->readFile($manifest)) {
            // Mate adds extra.ai-mate and autoload-dev. Refresh the lock hash and autoloader.
            $this->run($io, ['composer', 'update', '--lock', '--no-scripts', '--no-interaction']);
        }
        $this->run($io, [PHP_BINARY, 'vendor/bin/mate', 'discover']);
    }

    /**
     * @param list<string> $command
     */
    private function run(SymfonyStyle $io, array $command): void
    {
        new Process($command, $this->projectDirectory, timeout: null)
            ->mustRun(static fn (string $type, string $output) => $io->write($output));
    }
}
