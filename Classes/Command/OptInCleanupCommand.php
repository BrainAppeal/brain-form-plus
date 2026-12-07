<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Command;

use BrainAppeal\FormPlus\DoubleOptIn\OptInRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Removes double opt-in submissions that are no longer needed (data protection).
 */
final class OptInCleanupCommand extends Command
{
    public function __construct(
        private readonly OptInRepository $repository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setHelp('Deletes the submissions whose confirmation link has expired without being used (they contain the submitted form values). Confirmed submissions only keep the email address and the dates as proof of the confirmation; with --confirmed-days they are deleted after this number of days as well.')
            ->addOption('confirmed-days', null, InputOption::VALUE_REQUIRED, 'Also delete confirmed submissions that were confirmed more than this number of days ago')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only report how many records would be deleted');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $confirmedDays = $input->getOption('confirmed-days');
        if ($confirmedDays !== null && (!is_numeric($confirmedDays) || (int)$confirmedDays < 0)) {
            $io->error('--confirmed-days must be a number of days.');
            return Command::INVALID;
        }
        $dryRun = (bool)$input->getOption('dry-run');
        $now = time();
        $result = $this->repository->cleanup(
            $now,
            $confirmedDays === null ? null : $now - (int)$confirmedDays * 86400,
            $dryRun,
        );
        $io->success(sprintf(
            '%s%d expired unconfirmed and %d confirmed double opt-in submissions.',
            $dryRun ? 'Would delete ' : 'Deleted ',
            $result['unconfirmed'],
            $result['confirmed'],
        ));
        return Command::SUCCESS;
    }
}
