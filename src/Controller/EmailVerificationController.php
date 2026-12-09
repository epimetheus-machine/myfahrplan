<?php

namespace App\Controller;

use App\Account\InvalidLinkException;
use App\Account\SignedLinks;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

/**
 * Confirms an e-mail address from the link in the verification e-mail. Works
 * without being logged in, e.g. when the link is opened on a phone.
 */
final class EmailVerificationController extends AbstractController
{
    #[Route('/verify-email/{id}', name: 'app_verify_email', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function verify(
        string $id,
        UserRepository $users,
        SignedLinks $links,
        EntityManagerInterface $entityManager,
        ClockInterface $clock,
        #[MapQueryParameter] int $expires = 0,
        #[MapQueryParameter] string $signature = '',
    ): Response {
        $user = $users->find(Uuid::fromString($id));
        $status = 'invalid';
        if (null !== $user && $user->isEmailVerified()) {
            // Opened again, or by a link checker before the user.
            $status = 'already';
        } elseif (null !== $user) {
            try {
                $links->checkVerification($user, $expires, $signature);
                $user->markEmailVerified($clock->now());
                $entityManager->flush();
                $status = 'done';
            } catch (InvalidLinkException) {
            }
        }

        return $this->render('security/verify_email.html.twig', [
            'status' => $status,
            'email' => $user?->getEmail(),
        ], new Response(status: 'invalid' === $status ? Response::HTTP_NOT_FOUND : Response::HTTP_OK));
    }
}
