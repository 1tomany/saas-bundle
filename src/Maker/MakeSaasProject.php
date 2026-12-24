<?php

namespace OneToMany\SaasBundle\Maker;

use Symfony\Bundle\MakerBundle\ConsoleStyle;
use Symfony\Bundle\MakerBundle\DependencyBuilder;
use Symfony\Bundle\MakerBundle\Exception\RuntimeCommandException;
use Symfony\Bundle\MakerBundle\FileManager;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\InputConfiguration;
use Symfony\Bundle\MakerBundle\Maker\AbstractMaker;
use Symfony\Bundle\MakerBundle\Str;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

use function array_any;
use function array_filter;
use function array_keys;
use function basename;
use function ctype_alnum;
use function dirname;
use function explode;
use function filter_var;
use function implode;
use function in_array;
use function is_link;
use function is_string;
use function json_decode;
use function ltrim;
use function parse_url;
use function sprintf;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;
use function trim;

use const FILTER_FLAG_HOSTNAME;
use const FILTER_VALIDATE_DOMAIN;
use const FILTER_VALIDATE_IP;
use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;
use const PHP_URL_HOST;

final class MakeSaasProject extends AbstractMaker
{
    private string $projectDirectory;

    /**
     * Maximum length a project name can be so the name of
     * the test database is a valid PostgreSQL identifier.
     *
     * @var positive-int
     */
    private const int MAXIMUM_PROJECT_LENGTH = 58;

    /**
     * Templates used to generate each file, keyed by the
     * path of the file relative to the project directory.
     *
     * @var non-empty-array<non-empty-string, non-empty-string>
     */
    private const array TEMPLATES = [
        '.editorconfig' => '.editorconfig.tpl.php',
        '.envrc' => '.envrc.tpl.php',
        '.php-cs-fixer.dist.php' => '.php-cs-fixer.dist.tpl.php',
        '.prettierrc' => '.prettierrc.tpl.php',
        '.symfony-lsp.json' => '.symfony-lsp.json.tpl.php',
        '.symfony.local.yaml' => '.symfony.local.yaml.tpl.php',
        'build.sh' => 'build.sh.tpl.php',
        'deploy.php' => 'deploy.tpl.php',
        'phinx.php' => 'phinx.tpl.php',
        'phpstan.dist.neon' => 'phpstan.dist.neon.tpl.php',
        'phpunit.dist.xml' => 'phpunit.dist.xml.tpl.php',
        'config/packages/onetomany_saas.yaml' => 'config/packages/onetomany_saas.yaml.tpl.php',
        'templates/error.html.twig' => 'twig/error.html.twig.tpl.php',
        'tests/bootstrap.php' => 'tests/bootstrap.tpl.php',
    ];

    /**
     * @var non-empty-array<non-empty-string, non-empty-string>
     */
    private const array DEVELOPMENT_PACKAGES = [
        'deployer/deployer' => '^8.0.5',
        'friendsofphp/php-cs-fixer' => '^3.95',
        'phpstan/phpstan' => '^2.4',
        'symfony/ai-mate' => '^0.15',
        'symfony/ai-monolog-mate-extension' => '^0.15',
        'symfony/ai-symfony-mate-extension' => '^0.15',
    ];

    public function __construct(
        private readonly FileManager $fileManager,
        private readonly Filesystem $filesystem,
    ) {
        $this->projectDirectory = $this->fileManager->getRootDirectory();
    }

    /**
     * @see Symfony\Bundle\MakerBundle\MakerInterface
     */
    public static function getCommandName(): string
    {
        return 'make:saas-project';
    }

    /**
     * @see Symfony\Bundle\MakerBundle\MakerInterface
     */
    public static function getCommandDescription(): string
    {
        return 'Create the files and install the tools for a SaaS project';
    }

    /**
     * @see Symfony\Bundle\MakerBundle\MakerInterface
     */
    #[\Override]
    public function configureCommand(
        Command $command,
        InputConfiguration $inputConfig,
    ): void {
        $command
            ->addArgument('project', InputArgument::OPTIONAL, 'The name used for the deploy path and local databases', strtolower(basename($this->projectDirectory)))
            ->addOption('domain', null, InputOption::VALUE_REQUIRED, 'The public domain of the application (e.g. <fg=yellow>extract.dev</>)')
            ->addOption('repository', null, InputOption::VALUE_REQUIRED, 'The SSH or HTTPS URL of the Git repository')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Overwrite any existing files after asking for confirmation')
            ->addOption('install-tools', null, InputOption::VALUE_NEGATABLE, 'Install Deployer, PHP CS Fixer, PHPStan, PHPUnit, and Symfony Mate', true)
            ->setHelp(<<<'HELP'
                The <info>%command.name%</info> command generates the files to build and deploy a SaaS project:

                <info>php %command.full_name% extract --domain=extract.dev</info>

                Existing files are not overwritten, so the command can also be run for an existing project to generate any missing files.

                Use the <info>--force</info> option to overwrite the existing files. You'll be asked to confirm this first:

                <info>php %command.full_name% extract --force</info>

                Use the <info>--no-install-tools</info> option to only generate the files:

                <info>php %command.full_name% extract --no-install-tools</info>
                HELP)
        ;
    }

    /**
     * @see Symfony\Bundle\MakerBundle\MakerInterface
     */
    #[\Override]
    public function configureDependencies(
        DependencyBuilder $dependencies,
    ): void {
    }

    /**
     * @see Symfony\Bundle\MakerBundle\MakerInterface
     */
    public function generate(
        InputInterface $input,
        ConsoleStyle $io,
        Generator $generator,
    ): void {
        $project = $this->resolveProject($input);

        $className = "{$generator->getRootNamespace()}\\EventListener\\ExceptionListener";
        $classPath = $this->getPathForClass($className);

        $skippedPaths = array_filter([...array_keys(self::TEMPLATES), $classPath], $this->fileExists(...));

        if (true === $input->getOption('force') && [] !== $skippedPaths) {
            if (!$this->confirmOverwrite($io, $skippedPaths)) {
                $io->comment('No files were changed.');

                return;
            }

            $skippedPaths = [];
        }

        $variables = [
            'project' => $project,
        ];

        // Only the deploy.php file uses the domain and repository
        if (!in_array('deploy.php', $skippedPaths, true)) {
            $variables['domain'] = $this->resolveDomain($input, $io);
            $variables['repository'] = $this->resolveRepository($input, $io, $project);
        }

        $templateDir = dirname(__DIR__, 2).'/templates';

        // The generator only overwrites existing files when it's given their contents
        foreach (self::TEMPLATES as $path => $template) {
            if (!in_array($path, $skippedPaths, true)) {
                $generator->dumpFile($path, $this->fileManager->parseTemplate("{$templateDir}/{$template}", $variables));
            }
        }

        if (!in_array($classPath, $skippedPaths, true)) {
            $generator->dumpFile($classPath, $this->fileManager->parseTemplate("{$templateDir}/event_listener/ExceptionListener.tpl.php", [
                'namespace' => Str::getNamespace($className),
                'class_name' => Str::getShortClassName($className),
            ]));
        }

        $generator->writeChanges();

        if (!in_array('build.sh', $skippedPaths, true)) {
            $this->filesystem->chmod(Path::join($this->projectDirectory, 'build.sh'), 0755);
        }

        // Phinx requires the migrations directory to exist
        if (!$this->fileExists('migrations')) {
            $this->filesystem->dumpFile(Path::join($this->projectDirectory, 'migrations/.gitignore'), '');

            $io->comment('<fg=blue>created</>: migrations/');
        }

        foreach ($skippedPaths as $path) {
            $io->comment(sprintf('<fg=yellow>skipped</>: %s', $path));
        }

        if (true === $input->getOption('install-tools')) {
            $this->installPackages($io);
            $this->installPhpUnit($io);
            $this->installMate($io);
        }

        $this->writeSuccessMessage($io);

        $io->text('Next: review the generated files and run <fg=yellow>./build.sh</> to build your project!');
    }

    /**
     * @param non-empty-array<string> $paths
     */
    private function confirmOverwrite(
        ConsoleStyle $io,
        array $paths,
    ): bool {
        $io->warning('This will overwrite the following files. Any changes you have made to them will be lost.');
        $io->listing($paths);

        return $io->confirm('Are you sure you want to overwrite these files?', false);
    }

    /**
     * @throws RuntimeCommandException when the project name is not valid
     */
    private function resolveProject(InputInterface $input): string
    {
        $project = $input->getArgument('project');
        $project = is_string($project) ? $project : '';

        if (
            strlen($project) > self::MAXIMUM_PROJECT_LENGTH
            || $project !== strtolower($project)
            || !ctype_alnum($project[0] ?? '')
            || !ctype_alnum(str_replace(['-', '_'], '', $project))
        ) {
            throw new RuntimeCommandException(sprintf('The project name "%s" is not valid: it must start with a letter or number, contain only lowercase letters, numbers, hyphens, and underscores, and be %d characters or less.', $project, self::MAXIMUM_PROJECT_LENGTH));
        }

        // The build.sh script drops the database named after the project
        if (in_array($project, ['postgres', 'template0', 'template1'], true)) {
            throw new RuntimeCommandException(sprintf('The project name "%s" is reserved by PostgreSQL.', $project));
        }

        return $project;
    }

    /**
     * @throws RuntimeCommandException when the domain is not valid
     */
    private function resolveDomain(
        InputInterface $input,
        ConsoleStyle $io,
    ): string {
        $domain = $input->getOption('domain') ?? $this->findDomain() ?? $io->ask('What is the public domain of the application?');

        if (!is_string($domain) || !$this->isDomain($domain)) {
            throw new RuntimeCommandException('A valid public domain is required. Try using the "--domain" option.');
        }

        return $domain;
    }

    /**
     * @throws RuntimeCommandException when the repository is not valid
     */
    private function resolveRepository(
        InputInterface $input,
        ConsoleStyle $io,
        string $project,
    ): string {
        $repository = $input->getOption('repository') ?? $this->findRepository() ?? $io->ask('What is the URL of the Git repository?', sprintf('git@github.com:1tomany/%s.git', $project));

        if (!is_string($repository) || !$this->isRepository($repository)) {
            throw new RuntimeCommandException('A Git repository with an SSH or HTTPS URL that does not contain any credentials is required. Try using the "--repository" option.');
        }

        return $this->convertToSshUrl($repository);
    }

    private function convertToSshUrl(string $repository): string
    {
        $urlBits = parse_url($repository);

        // An address like git@github.com:1tomany/extract.git does not have a scheme
        if (!isset($urlBits['scheme'], $urlBits['host'], $urlBits['path']) || 'https' !== $urlBits['scheme']) {
            return $repository;
        }

        return sprintf('git@%s:%s', $urlBits['host'], ltrim($urlBits['path'], '/'));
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

    private function getPathForClass(string $class): string
    {
        $path = $this->fileManager->getRelativePathForFutureClass($class);

        if (null === $path) {
            throw new RuntimeCommandException(sprintf('Could not determine where to locate the class "%s". Make sure its namespace is configured in the "autoload" section of your composer.json file.', $class));
        }

        return $path;
    }

    private function installPackages(ConsoleStyle $io): void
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
        if (array_any(array_keys(self::DEVELOPMENT_PACKAGES), fn (string $package): bool => !$this->fileExists("vendor/{$package}"))) {
            $this->runProcess($io, ['composer', 'install', '--no-interaction']);
        }
    }

    private function installPhpUnit(ConsoleStyle $io): void
    {
        // An older version can only be upgraded along with its locked dependencies
        $this->runProcess($io, ['composer', 'require', '--dev', '--no-interaction', '--with-all-dependencies', 'phpunit/phpunit']);
    }

    private function installMate(ConsoleStyle $io): void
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

    /**
     * @param non-empty-list<string> $command
     *
     * @throws ProcessFailedException when the process is not successful
     */
    private function runProcess(
        ConsoleStyle $io,
        array $command,
    ): void {
        $process = new Process($command, $this->projectDirectory, timeout: null);

        $process->mustRun(static function (string $type, string $data) use ($io): void {
            $io->write($data);
        });
    }
}
