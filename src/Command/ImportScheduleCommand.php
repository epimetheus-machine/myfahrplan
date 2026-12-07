<?php

namespace App\Command;

use App\Entity\Conference;
use App\Entity\ImportStatus;
use App\Entity\ImportTrigger;
use App\Repository\ConferenceRepository;
use App\Schedule\ScheduleImporter;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:schedule:import', 'Import the schedule of one or all active conferences')]
final class ImportScheduleCommand
{
    public function __construct(
        private readonly ConferenceRepository $conferences,
        private readonly ScheduleImporter $importer,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Slug of the conference; all active conferences if omitted')] ?string $conference = null,
        #[Option('Import even if the schedule has not changed')] bool $force = false,
    ): int {
        if (null !== $conference) {
            $found = $this->conferences->findOneBySlug($conference);
            if (null === $found) {
                $io->error(\sprintf('There is no conference with the slug "%s".', $conference));

                return Command::FAILURE;
            }
            $selected = [$found];
        } else {
            $selected = array_values(array_filter($this->conferences->findAllOrdered(), static fn (Conference $c): bool => $c->isActive()));
        }

        $failed = 0;
        foreach ($selected as $item) {
            $import = $this->importer->import($item, ImportTrigger::Manual, $force);
            $summary = match ($import->getStatus()) {
                ImportStatus::Failed => 'failed: '.$import->getError(),
                ImportStatus::Unchanged => 'unchanged',
                default => vsprintf('%d new, %d updated, %d cancelled, %d reactivated', array_map($import->getStat(...), ['created', 'updated', 'cancelled', 'reactivated'])),
            };
            $io->writeln(\sprintf('<info>%s</info>: %s', $item->getSlug(), $summary));
            foreach ($import->getWarnings() as $warning) {
                $io->writeln('  <comment>'.$warning.'</comment>');
            }

            if (ImportStatus::Failed === $import->getStatus()) {
                ++$failed;
            }
        }

        if ([] === $selected) {
            $io->note('There are no active conferences.');
        }

        return 0 === $failed ? Command::SUCCESS : Command::FAILURE;
    }
}
