<?php

namespace App\Controller;

use App\Entity\SpeakerFavorite;
use App\Entity\SpeakerIdentity;
use App\Entity\User;
use App\Repository\SpeakerFavoriteRepository;
use App\Repository\SpeakerIdentityRepository;
use App\Repository\TalkRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_USER)]
#[Route('/speakers')]
final class SpeakerController extends AbstractController
{
    public function __construct(
        private readonly SpeakerFavoriteRepository $favorites,
    ) {
    }

    /**
     * The user's favorite speakers, and a search over all speakers.
     */
    #[Route('', name: 'app_speakers', methods: ['GET'])]
    public function index(Request $request, #[CurrentUser] User $user, SpeakerIdentityRepository $identities): Response
    {
        $query = mb_substr(trim($request->query->getString('q')), 0, 100);

        return $this->render('speaker/index.html.twig', [
            'query' => $query,
            'results' => '' === $query ? [] : $identities->search($query),
            'favorites' => $this->favorites->findIdentitiesByUser($user),
            'favorite_ids' => $this->favorites->findIdentityIdsByUser($user),
        ]);
    }

    #[Route('/{id}', name: 'app_speaker', requirements: ['id' => '[0-9a-f-]{36}'], methods: ['GET'])]
    public function show(SpeakerIdentity $identity, #[CurrentUser] User $user, TalkRepository $talks): Response
    {
        $byConference = [];
        foreach ($talks->findBySpeakerIdentity($identity) as $talk) {
            $byConference[$talk->getConference()->getId()->toRfc4122()][] = $talk;
        }

        return $this->render('speaker/show.html.twig', [
            'speaker' => $identity,
            'is_favorite' => null !== $this->favorites->findOneByUserAndIdentity($user, $identity),
            'conferences' => array_map(static fn (array $conferenceTalks): array => ['conference' => $conferenceTalks[0]->getConference(), 'talks' => $conferenceTalks], array_values($byConference)),
        ]);
    }

    #[Route('/{id}/favorite', name: 'app_speaker_favorite', requirements: ['id' => '[0-9a-f-]{36}'], methods: ['POST'])]
    #[IsCsrfTokenValid('speaker')]
    public function favorite(SpeakerIdentity $identity, Request $request, #[CurrentUser] User $user, EntityManagerInterface $entityManager, ClockInterface $clock): Response
    {
        $favorite = $this->favorites->findOneByUserAndIdentity($user, $identity);
        $wanted = $request->getPayload()->getBoolean('favorite');

        if ($wanted && null === $favorite) {
            $entityManager->persist(new SpeakerFavorite($user, $identity, $clock->now()));
            $entityManager->flush();
        } elseif (!$wanted && null !== $favorite) {
            $entityManager->remove($favorite);
            $entityManager->flush();
        }

        if ($request->headers->has('HX-Request')) {
            return $this->render('speaker/_favorite.html.twig', [
                'speaker' => $identity,
                'is_favorite' => $wanted,
                'return_to' => $this->returnPath($request),
            ]);
        }

        return $this->redirect($this->returnPath($request) ?? $this->generateUrl('app_speaker', ['id' => $identity->getId()]));
    }

    /**
     * The page to return to after a form without JavaScript; only local paths.
     */
    private function returnPath(Request $request): ?string
    {
        $path = $request->getPayload()->getString('return_to');

        return 1 === preg_match('#^/(?![/\\\\])[^\s]*$#', $path) ? $path : null;
    }
}
