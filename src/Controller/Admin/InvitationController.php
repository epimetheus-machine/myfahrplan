<?php

namespace App\Controller\Admin;

use App\Account\InvitationManager;
use App\Account\RegistrationMode;
use App\Entity\Invitation;
use App\Entity\User;
use App\Form\InvitationType;
use App\Form\Model\InvitationData;
use App\Repository\InvitationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_ADMIN)]
#[Route('/admin/invitations')]
final class InvitationController extends AbstractController
{
    public function __construct(
        private readonly ClockInterface $clock,
        #[Autowire(param: 'app.registration_mode')]
        private readonly RegistrationMode $registrationMode,
    ) {
    }

    #[Route('', name: 'app_admin_invitations', methods: ['GET', 'POST'])]
    public function index(Request $request, InvitationRepository $invitations, InvitationManager $invitationManager, #[CurrentUser] User $admin): Response
    {
        $data = new InvitationData();
        $form = $this->createForm(InvitationType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            [, $token] = $invitationManager->create($admin, $data->validForDays, $data->note, $data->groups);
            // The link is shown once; only the hash of the token is stored.
            $request->getSession()->set('admin.new_invitation_url', $this->generateUrl('app_invitation', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL));

            return $this->redirectToRoute('app_admin_invitations');
        }

        $newInvitationUrl = $request->hasSession() ? $request->getSession()->remove('admin.new_invitation_url') : null;

        return $this->render('admin/invitations.html.twig', [
            'form' => $form,
            'invitations' => $invitations->findLatest(),
            'new_invitation_url' => \is_string($newInvitationUrl) ? $newInvitationUrl : null,
            'now' => $this->clock->now(),
            'registration_mode' => $this->registrationMode,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id}/revoke', name: 'app_admin_invitation_revoke', methods: ['POST'])]
    #[IsCsrfTokenValid('revoke-invitation')]
    public function revoke(Invitation $invitation, EntityManagerInterface $entityManager): Response
    {
        $invitation->revoke($this->clock->now());
        $entityManager->flush();
        $this->addFlash('success', 'admin.invitation.flash.revoked');

        return $this->redirectToRoute('app_admin_invitations');
    }
}
