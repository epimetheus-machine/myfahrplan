<?php

namespace App\Controller;

use App\Entity\Conference;
use App\Entity\MarkLevel;
use App\Entity\TalkMark;
use App\Entity\User;
use App\Entity\Visibility;
use App\Repository\GroupMembershipRepository;
use App\Repository\TalkMarkRepository;
use App\Repository\TalkRepository;
use App\Schedule\Import\TalkReferences;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Marks the talks that the user chose in another tool (halfnarp, skedz, …):
 * find them in a pasted link or list, or in a file; review; mark.
 */
#[IsGranted(User::ROLE_USER)]
#[Route('/conferences/{slug}/import', requirements: ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'])]
final class ImportController extends AbstractController
{
    /** Exports of favorites are small; this is plenty. */
    private const int MAX_BYTES = 1024 * 1024;

    public function __construct(
        private readonly TalkRepository $talks,
        private readonly TalkMarkRepository $marks,
        private readonly GroupMembershipRepository $memberships,
    ) {
    }

    #[Route('', name: 'app_import', methods: ['GET'])]
    public function form(#[MapEntity(mapping: ['slug' => 'slug'])] Conference $conference): Response
    {
        return $this->render('import/index.html.twig', ['conference' => $conference, 'source' => '']);
    }

    /**
     * Finds the talks and shows them, each with its mark to set.
     */
    #[Route('', name: 'app_import_find', methods: ['POST'])]
    #[IsCsrfTokenValid('import')]
    public function find(#[MapEntity(mapping: ['slug' => 'slug'])] Conference $conference, Request $request, #[CurrentUser] User $user, TranslatorInterface $translator): Response
    {
        $source = mb_substr($request->getPayload()->getString('source'), 0, self::MAX_BYTES);
        $file = $request->files->get('file');
        if ($file instanceof UploadedFile && $file->isValid()) {
            if ($file->getSize() > self::MAX_BYTES) {
                return $this->render('import/index.html.twig', [
                    'conference' => $conference,
                    'source' => $source,
                    'error' => $translator->trans('import.too_large'),
                ], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
            }
            $content = $file->getContent();
        }

        $references = TalkReferences::fromText($source."\n".($content ?? ''));
        $talks = $this->talks->findByConferenceAndReferences($conference, $references->guids, $references->codes);
        $found = array_map(static fn ($talk): string => $talk->getGuid()->toRfc4122(), $talks);

        return $this->render('import/index.html.twig', [
            'conference' => $conference,
            'source' => $source,
            'searched' => true,
            'talks' => $talks,
            'marks' => $this->marks->findByUserAndConference($user, $conference),
            // Guids that belong to no talk here: perhaps another conference's.
            'unknown_guids' => \count(array_diff($references->guids, $found)),
            'in_group' => $this->memberships->isInGroupFor($user, $conference),
            'levels' => MarkLevel::cases(),
        ], new Response(status: [] === $talks ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * Sets the chosen marks: new ones with the chosen visibility, existing
     * ones keep theirs. Talks left out stay as they are.
     */
    #[Route('/apply', name: 'app_import_apply', methods: ['POST'])]
    #[IsCsrfTokenValid('import')]
    public function apply(#[MapEntity(mapping: ['slug' => 'slug'])] Conference $conference, Request $request, #[CurrentUser] User $user, EntityManagerInterface $entityManager, ClockInterface $clock, TranslatorInterface $translator): Response
    {
        $payload = $request->getPayload();
        /** @var array<string, string> $chosen level by talk guid */
        $chosen = array_filter($payload->all('marks'), \is_string(...));
        $levels = [];
        foreach ($chosen as $guid => $value) {
            $level = MarkLevel::tryFrom($value);
            if (null !== $level && Uuid::isValid((string) $guid)) {
                $levels[(string) $guid] = $level;
            }
        }

        $shared = $payload->getBoolean('shared') && $this->memberships->isInGroupFor($user, $conference);
        $existing = $this->marks->findByUserAndConference($user, $conference);
        $now = $clock->now();
        $changed = 0;
        foreach ($this->talks->findByConferenceAndReferences($conference, array_keys($levels), []) as $talk) {
            $level = $levels[$talk->getGuid()->toRfc4122()];
            // Watch later needs a recording, as in the mark buttons.
            if (MarkLevel::WatchLater === $level && $talk->isNotRecorded()) {
                continue;
            }
            $mark = $existing[$talk->getId()->toRfc4122()] ?? null;
            if (null === $mark) {
                $entityManager->persist(new TalkMark($user, $talk, $level, $now, $shared ? Visibility::Groups : Visibility::Private));
                ++$changed;
            } elseif ($mark->getLevel() !== $level) {
                $mark->setLevel($level, $now);
                ++$changed;
            }
        }
        $entityManager->flush();

        $this->addFlash('success', $translator->trans('import.flash.done', ['count' => $changed]));

        return $this->redirectToRoute('app_schedule', ['slug' => $conference->getSlug(), 'mark' => 'marked']);
    }
}
