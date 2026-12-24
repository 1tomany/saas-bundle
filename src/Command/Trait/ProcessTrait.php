<?php

namespace OneToMany\SaasBundle\Command\Trait;

use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

trait ProcessTrait
{
    /**
     * @param non-empty-list<string> $command
     * @param array<string, string> $env
     *
     * @throws ProcessFailedException when the process is not successful
     */
    private function runProcess(
        OutputInterface $output,
        array $command,
        array $env = [],
    ): void {
        $process = new Process($command, $this->projectDirectory, $env, timeout: null);

        $process->mustRun(static function (string $type, string $data) use ($output): void {
            $output->write($data);
        });
    }
}
