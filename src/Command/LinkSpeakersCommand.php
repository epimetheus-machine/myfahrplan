<?php

namespace App\Command;

use App\Repository\SpeakerMatchSuggestionRepository;
use App\Speaker\SpeakerLinker;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Imports link their persons automatically; this is for persons imported
 * before speaker identities existed.
 */
#[AsCommand('app:speakers:link', 'Link imported persons without a speaker identity')]
final class LinkSpeakersCommand
{
    public function __construct(
        private readonly SpeakerLinker $linker,
        private readonly SpeakerMatchSuggestionRepository $suggestions,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $linked = $this->linker->link();
        $io->success(\sprintf('Linked %d persons. %d name matches wait for a decision under Admin → Speakers.', $linked, $this->suggestions->countPending()));

        return Command::SUCCESS;
    }
}
