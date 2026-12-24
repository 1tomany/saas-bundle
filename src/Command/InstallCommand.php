<?php

namespace OneToMany\SaasBundle\Command;

use OneToMany\SaasBundle\Command\Trait\ProcessTrait;
use OneToMany\SaasBundle\Exception\InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Process\Process;

use function basename;
use function ctype_alnum;
use function dirname;
use function explode;
use function filter_var;
use function implode;
use function is_link;
use function is_string;
use function json_decode;
use function parse_url;
use function sprintf;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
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
    description: 'Creates the project files and installs the development tools',
)]
final readonly class InstallCommand
{
    use ProcessTrait;

    /**
     * Maximum length a project name can be so the name of
     * the test database is a valid PostgreSQL identifier.
     *
     * @var positive-int
     */
    private const int MAXIMUM_PROJECT_LENGTH = 58;

    /**
     * Files relative to the resources directory that are
     * copied to the same path in the project directory.
     *
     * @var non-empty-list<non-empty-string>
     */
    private const array PROJECT_FILES = [
        'build.sh',
        'deploy.php',
        'phinx.php',
        'config/packages/onetomany_saas.yaml',
        'migrations/.gitignore',
        'src/EventListener/ExceptionListener.php',
        'templates/error.html.twig',
    ];

    /**
     * @var non-empty-array<non-empty-string, non-empty-string>
     */
    private const array DEVELOPMENT_PACKAGES = [
        'deployer/deployer' => '^8.0.5',
        'symfony/ai-mate' => '^0.15',
        'symfony/ai-monolog-mate-extension' => '^0.15',
        'symfony/ai-symfony-mate-extension' => '^0.15',
    ];

    public function __construct(
        private string $projectDirectory,
        private Filesystem $filesystem,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('The public domain of the application (e.g. extract.dev)')] ?string $domain = null,
        #[Option('The SSH or HTTPS URL of the Git repository')] ?string $repository = null,
        #[Option('The name used for the deploy path and local databases')] ?string $project = null,
        #[Option('Create the project files without installing the development tools')] bool $skipTools = false,
    ): int {
        $io->title('Install SaaS Bundle');

        $project = $this->resolveProject($project);

        $variables = [
            '__PROJECT__' => $project,
        ];

        // Only the deploy.php file uses the domain and repository
        if (!$this->fileExists('deploy.php')) {
            $variables['__DOMAIN__'] = $this->resolveDomain($io, $domain);
            $variables['__REPOSITORY__'] = $this->resolveRepository($io, $repository, $project);
        }

        foreach (self::PROJECT_FILES as $file) {
            if ($this->fileExists($file)) {
                $io->writeln(sprintf(' <comment>*</> Skipped "%s" because it already exists.', $file));

                continue;
            }

            $this->createFile($file, $variables);

            $io->writeln(sprintf(' <info>*</> Created "%s".', $file));
        }

        $io->newLine();

        if (!$skipTools) {
            $this->installPackages($io);
            $this->installMate($io);
        }

        $io->success('The project was installed.');

        return Command::SUCCESS;
    }

    /**
     * @throws InvalidArgumentException when the project name is not valid
     */
    private function resolveProject(?string $project): string
    {
        $project ??= strtolower(basename($this->projectDirectory));

        if (
            strlen($project) > self::MAXIMUM_PROJECT_LENGTH
            || $project !== strtolower($project)
            || !ctype_alnum($project[0] ?? '')
            || !ctype_alnum(str_replace(['-', '_'], '', $project))
        ) {
            throw new InvalidArgumentException(sprintf('The project name "%s" is not valid: it must start with a letter or number, contain only lowercase letters, numbers, hyphens, and underscores, and be %d characters or less.', $project, self::MAXIMUM_PROJECT_LENGTH));
        }

        return $project;
    }

    /**
     * @throws InvalidArgumentException when the domain is not valid
     */
    private function resolveDomain(
        SymfonyStyle $io,
        ?string $domain,
    ): string {
        $domain ??= $this->findDomain() ?? $io->ask('What is the public domain of the application?');

        if (!is_string($domain) || !$this->isDomain($domain)) {
            throw new InvalidArgumentException('A valid public domain is required. Try using the "--domain" option.');
        }

        return $domain;
    }

    /**
     * @throws InvalidArgumentException when the repository is not valid
     */
    private function resolveRepository(
        SymfonyStyle $io,
        ?string $repository,
        string $project,
    ): string {
        $repository ??= $this->findRepository() ?? $io->ask('What is the URL of the Git repository?', sprintf('git@github.com:1tomany/%s.git', $project));

        if (!is_string($repository) || !$this->isRepository($repository)) {
            throw new InvalidArgumentException('A Git repository with an SSH or HTTPS URL that does not contain any credentials is required. Try using the "--repository" option.');
        }

        return $repository;
    }

    private function findDomain(): ?string
    {
        $domain = $_SERVER['APP_DOMAIN'] ?? null;

        if (null === $domain && is_string($_SERVER['DEFAULT_URI'] ?? null)) {
            $domain = parse_url($_SERVER['DEFAULT_URI'], PHP_URL_HOST);
        }

        return is_string($domain) && $this->isDomain($domain) ? $domain : null;
    }

    private function findRepository(): ?string
    {
        $process = new Process(['git', 'config', '--get', 'remote.origin.url'], $this->projectDirectory);
        $process->run();

        return $process->isSuccessful() ? trim($process->getOutput()) : null;
    }

    private function isDomain(string $domain): bool
    {
        return str_contains($domain, '.')
            && false === filter_var($domain, FILTER_VALIDATE_IP)
            && false !== filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME);
    }

    private function isRepository(string $repository): bool
    {
        // Invalid characters are ignored or replaced by parse_url()
        if (!ctype_alnum(str_replace(['-', '.', '/', ':', '@', '_'], '', $repository))) {
            return false;
        }

        // Convert git@github.com:1tomany/extract.git to a URL
        if (str_starts_with($repository, 'git@') && str_contains($repository, ':')) {
            $repository = 'ssh://'.implode('/', explode(':', $repository, 2));
        }

        $urlBits = parse_url($repository);

        if (!isset($urlBits['scheme'], $urlBits['host'], $urlBits['path']) || isset($urlBits['pass'])) {
            return false;
        }

        if ('' === trim($urlBits['path'], '/') || str_contains($urlBits['path'], '@')) {
            return false;
        }

        return match ($urlBits['scheme']) {
            'https' => !isset($urlBits['user']),
            'ssh' => 'git' === ($urlBits['user'] ?? null),
            default => false,
        };
    }

    private function fileExists(string $file): bool
    {
        $path = Path::join($this->projectDirectory, $file);

        return $this->filesystem->exists($path) || is_link($path);
    }

    /**
     * @param array<non-empty-string, string> $variables
     */
    private function createFile(
        string $file,
        array $variables,
    ): void {
        $contents = $this->filesystem->readFile(Path::join(dirname(__DIR__, 2), 'resources', $file));

        $path = Path::join($this->projectDirectory, $file);
        $this->filesystem->dumpFile($path, strtr($contents, $variables));

        if ('build.sh' === $file) {
            $this->filesystem->chmod($path, 0755);
        }
    }

    private function installPackages(SymfonyStyle $io): void
    {
        /**
         * @var array{
         *   require?: array<string, string>,
         *   require-dev?: array<string, string>,
         * } $composer
         */
        $composer = json_decode($this->readComposerFile(), true, flags: JSON_THROW_ON_ERROR);

        $packages = [];

        foreach (self::DEVELOPMENT_PACKAGES as $package => $constraint) {
            if (!isset($composer['require'][$package]) && !isset($composer['require-dev'][$package])) {
                $packages[] = sprintf('%s:%s', $package, $constraint);
            }
        }

        if ([] !== $packages) {
            $this->runProcess($io, ['composer', 'require', '--dev', '--no-interaction', ...$packages]);
        }

        // The packages can be required without being installed
        if (!$this->fileExists('vendor/bin/dep') || !$this->fileExists('vendor/bin/mate')) {
            $this->runProcess($io, ['composer', 'install', '--no-interaction']);
        }
    }

    private function installMate(SymfonyStyle $io): void
    {
        $composer = $this->readComposerFile();

        $this->runProcess($io, [PHP_BINARY, 'vendor/bin/mate', 'init', '--no-interaction']);

        // Mate adds itself to the composer.json file which makes the lock file stale
        if ($composer !== $this->readComposerFile()) {
            $this->runProcess($io, ['composer', 'update', '--lock', '--no-scripts', '--no-interaction']);
        }

        $this->runProcess($io, [PHP_BINARY, 'vendor/bin/mate', 'discover']);
    }

    private function readComposerFile(): string
    {
        return $this->filesystem->readFile(Path::join($this->projectDirectory, 'composer.json'));
    }
}
