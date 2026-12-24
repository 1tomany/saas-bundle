<?php

namespace OneToMany\SaasBundle\Command;

use OneToMany\SaasBundle\Exception\RuntimeException;
use Spatie\Mjml\Exceptions\CouldNotConvertMjml;
use Spatie\Mjml\Mjml;
use Spatie\Mjml\ValidationLevel;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Exception\ExceptionInterface as FilesystemExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;
use Symfony\Contracts\Translation\TranslatorInterface;

use function basename;
use function class_exists;
use function sprintf;

#[AsCommand(
    name: 'twig:render-mjml',
    description: 'Renders MJML email templates',
)]
final readonly class RenderMjmlCommand
{
    /**
     * @throws RuntimeException when the spatie/mjml-php library is not installed
     */
    public function __construct(
        private string $sourceDirectory,
        private string $targetDirectory,
        private Filesystem $filesystem,
        private TranslatorInterface $translator,
    ) {
        if (!class_exists(Mjml::class)) {
            throw new RuntimeException('Rendering the MJML files requires the MJML library from Spatie. Try running "composer require spatie/mjml-php".');
        }
    }

    /**
     * @throws RuntimeException when reading an MJML file fails
     * @throws RuntimeException when rendering an MJML file fails
     * @throws RuntimeException when writing a Twig file fails
     */
    public function __invoke(
        SymfonyStyle $io,
    ): int {
        $io->title('Render MJML');

        $sourceFiles = new Finder()
            ->files()
            ->in($this->sourceDirectory)
            ->depth(0)
            ->name('*.mjml')
            ->sortByName();

        if (!$sourceFiles->hasResults()) {
            $io->warning(sprintf('No MJML files were found in "%s".', $this->sourceDirectory));

            return Command::SUCCESS;
        }

        $mjml = Mjml::new()->minify()->hideComments()->validationLevel(ValidationLevel::Strict);

        foreach ($sourceFiles as $sourceFile) {
            $targetFile = Path::changeExtension(Path::join($this->targetDirectory, $sourceFile->getFilename()), '.html.twig');

            try {
                $htmlTwig = $mjml->toHtml($this->filesystem->readFile($sourceFile->getPathname()));
            } catch (FilesystemExceptionInterface $e) {
                throw new RuntimeException(sprintf('Reading the MJML file "%s" failed.', $sourceFile->getFilename()), previous: $e);
            } catch (CouldNotConvertMjml $e) {
                throw new RuntimeException(sprintf('Rendering the MJML file "%s" failed.', $sourceFile->getFilename()), previous: $e);
            }

            try {
                $this->filesystem->dumpFile($targetFile, $htmlTwig);
            } catch (FilesystemExceptionInterface $e) {
                throw new RuntimeException(sprintf('Writing the Twig file "%s" failed.', basename($targetFile)), previous: $e);
            }

            $io->writeln(sprintf(' <info>*</> Rendered "%s" to "%s".', $sourceFile->getFilename(), basename($targetFile)));
        }

        $successMessage = $this->translator->trans('rendered_mjml_file_count', [
            'count' => $sourceFiles->count(),
        ]);

        $io->newLine();
        $io->success($successMessage);

        return Command::SUCCESS;
    }
}
