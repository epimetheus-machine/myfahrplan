<?php

namespace App\Controller\Admin;

use App\Entity\SpeakerMatchSuggestion;
use App\Entity\SuggestionStatus;
use App\Entity\User;
use App\Repository\ConferencePersonRepository;
use App\Repository\SpeakerMatchSuggestionRepository;
use App\Speaker\SpeakerMerger;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Name matches between speakers wait here for the admin's decision.
 */
#[IsGranted(User::ROLE_ADMIN)]
#[Route('/admin/speakers')]
final class SpeakerController extends AbstractController
{
    public function __construct(
        private readonly SpeakerMerger $merger,
    ) {
    }

    #[Route('', name: 'app_admin_speakers', methods: ['GET'])]
    public function index(SpeakerMatchSuggestionRepository $suggestions, ConferencePersonRepository $persons): Response
    {
        $pending = $suggestions->findPending();

        // The conferences each identity appears in, for context.
        $appearances = [];
        foreach ($pending as $suggestion) {
            foreach ([$suggestion->getSpeakerIdentity(), $suggestion->getConferencePerson()->getSpeakerIdentity()] as $identity) {
                if (null !== $identity && !isset($appearances[$identity->getId()->toRfc4122()])) {
                    $appearances[$identity->getId()->toRfc4122()] = $persons->findBySpeakerIdentity($identity);
                }
            }
        }

        return $this->render('admin/speakers.html.twig', [
            'suggestions' => $pending,
            'appearances' => $appearances,
        ]);
    }

    #[Route('/suggestions/{id}/accept', name: 'app_admin_speaker_accept', requirements: ['id' => '[0-9a-f-]{36}'], methods: ['POST'])]
    #[IsCsrfTokenValid('speaker-suggestion')]
    public function accept(SpeakerMatchSuggestion $suggestion): Response
    {
        if (SuggestionStatus::Pending === $suggestion->getStatus()) {
            $this->merger->accept($suggestion);
            $this->addFlash('success', 'admin.speaker.flash.accepted');
        }

        return $this->redirectToRoute('app_admin_speakers');
    }

    #[Route('/suggestions/{id}/reject', name: 'app_admin_speaker_reject', requirements: ['id' => '[0-9a-f-]{36}'], methods: ['POST'])]
    #[IsCsrfTokenValid('speaker-suggestion')]
    public function reject(SpeakerMatchSuggestion $suggestion): Response
    {
        if (SuggestionStatus::Pending === $suggestion->getStatus()) {
            $this->merger->reject($suggestion);
            $this->addFlash('success', 'admin.speaker.flash.rejected');
        }

        return $this->redirectToRoute('app_admin_speakers');
    }
}
